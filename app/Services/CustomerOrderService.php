<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerCart;
use App\Models\Consumable;
use App\Models\Order;
use App\Models\Product;
use App\Support\OrderNumber;
use App\Support\ProductClassification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerOrderService
{
    private const SIZE_NUMBER = '\d+(?:\.\d+|(?:[ -]\d+)?\/\d+)?';

    private const SIZE_UNIT = <<<'REGEX'
        mm|cm|cc|m|in(?:ch(?:es)?)?|ft|feet|kg|g|lb(?:s)?|ml|l(?:it(?:er|re)s?)?|gal(?:lons?)?|oz|awg|ga|sq\.?\s?mm|pcs?|pieces?|packs?|["″′']
        REGEX;

    public function cart(Customer $customer): CustomerCart
    {
        return CustomerCart::firstOrCreate(['customer_id' => $customer->id], [
            'items' => [], 'version' => 1, 'checkout_key' => (string) Str::uuid(),
        ]);
    }

    public function product(Product $product): array
    {
        $imagePath = $product->image_path;
        $photo = config('product_images.customer_cutouts', [])[$imagePath] ?? null;
        if ($imagePath === 'images/products/catalog-reference/thhn-wire.jpg') {
            $brand = Str::lower(trim($product->brand ?? ''));
            $photo = config('product_images.customer_thhn_photos', [])[$brand] ?? null;
        }
        $imageUrl = $photo && is_file(public_path($photo)) ? asset($photo) : $product->image_url;

        return ['id' => $product->id, 'item_type' => 'product', 'name' => $product->name,
            'category' => $product->category_group ?? $product->category,
            'subcategory' => $product->category_group ? $product->category : null,
            'price' => (float) $product->price, 'stock' => $product->availableStock(),
            'price_pending' => $product->isPricePending(),
            'unit' => $product->stock_unit ?: 'piece', 'image_url' => $imageUrl];
    }

    public function consumable(Consumable $consumable): array
    {
        $units = $this->sellingUnits($consumable);

        return [
            'id' => (int) $consumable->id, 'item_type' => 'consumable',
            'name' => $consumable->name, 'category' => $consumable->category ?: 'Consumables',
            'price' => (float) $consumable->price, 'stock' => $consumable->availableStock(),
            'unit' => Consumable::unitLabel($consumable->unit ?: 'pcs'),
            'is_customizable' => (bool) $consumable->is_customizable,
            'calculation_type' => $consumable->calculation_type ?: 'manual',
            'calculation_output_unit' => $consumable->calculation_output_unit,
            'calculation_fields' => $consumable->calculation_fields ?: [],
            'calculation_defaults' => $consumable->calculation_defaults ?: [],
            'selling_units' => $units,
            'image_url' => null,
        ];
    }

    public function catalog(Collection $products, ?Collection $consumables = null): array
    {
        $items = [];
        $namedOptions = [];
        $sharedFamilies = [];
        foreach ($products->concat($consumables ?? []) as $stockItem) {
            $item = $stockItem instanceof Product ? $this->product($stockItem) : $this->consumable($stockItem);
            $item['category'] = $this->catalogCategory($item['category']);
            $item['brand'] = $stockItem->brand ?? null;
            $variant = $stockItem instanceof Product && filled($stockItem->size)
                ? ['family' => ProductClassification::baseName($item['name'], $stockItem->size), 'label' => $stockItem->size]
                : $this->variantDetails($item['name']);

            $family = $variant['family'] ?? $item['name'];
            $label = $variant['label'] ?? null;
            $namedOption = null;
            if ($stockItem instanceof Product && $label !== null
                && preg_match('/^(?<family>.+?)\s+\((?<option>[^()]+)\)$/u', $family, $matches)) {
                $base = trim($matches['family']);
                $option = trim($matches['option']);
                $key = $this->catalogFamilyKey($item, $base);
                // Flat categories need a shared size to establish that differently named options belong together.
                $sizeKey = $item['subcategory'] ? '' : preg_replace('/\s+/u', '', str_replace('×', 'x', $this->catalogKey($label)));
                $optionKey = $this->catalogKey($option);
                $firstOption = $namedOptions[$key][$sizeKey] ??= $optionKey;
                if ($firstOption !== $optionKey) {
                    $sharedFamilies[$key] = true;
                }
                $namedOption = ['key' => $key, 'family' => $base, 'label' => $option.' · '.$label];
            }
            $items[] = [$item, $family, $label, $namedOption];
        }

        $families = [];
        foreach ($items as [$item, $family, $label, $namedOption]) {
            if ($namedOption && isset($sharedFamilies[$namedOption['key']])) {
                $family = $namedOption['family'];
                $label = $namedOption['label'];
            }

            $key = $this->catalogFamilyKey($item, $family);
            $families[$key] ??= [
                'name' => $family,
                'category' => $item['category'],
                'variants' => [],
            ];
            $families[$key]['variants'][] = $item + ['variant_label' => $label];
        }

        $entries = [];
        foreach ($families as $family) {
            if (count($family['variants']) > 1) {
                $labels = array_count_values(array_filter(array_column($family['variants'], 'variant_label')));
                foreach ($family['variants'] as &$item) {
                    $label = $item['variant_label'];
                    if ($label === null || $labels[$label] > 1) {
                        $item['variant_label'] = $item['name'];
                    }
                }
                unset($item);
                usort($family['variants'], function (array $left, array $right): int {
                    $leftLabel = $left['variant_label'];
                    $rightLabel = $right['variant_label'];

                    return ($this->variantSize($leftLabel) <=> $this->variantSize($rightLabel))
                        ?: strnatcasecmp($leftLabel, $rightLabel);
                });
                $entries[] = $family;
                continue;
            }

            $item = $family['variants'][0];
            $entries[] = [
                'name' => $item['name'],
                'category' => $item['category'],
                'variants' => [array_diff_key($item, ['variant_label' => true])],
            ];
        }

        usort(
            $entries,
            fn (array $left, array $right): int => strnatcasecmp(
                $left['name'],
                $right['name']
            )
        );

        return $entries;
    }

    public function categories(): Collection
    {
        return Product::distinct()->get(['category', 'category_group'])
            ->map(fn (Product $product) => $product->category_group ?? $product->category)
            ->concat(Consumable::where('is_active', true)->distinct()->pluck('category'))
            ->map(fn ($category) => $this->catalogCategory($category))
            ->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    private function catalogCategory(?string $category): string
    {
        $key = $this->catalogKey($category ?? '');

        return match ($key) {
            'building materials', 'construction materials' => 'Construction Materials',
            'pipe', 'pipes', 'plumbing' => 'Plumbing',
            '', 'other', 'others', 'uncategorized' => 'Others',
            default => Str::title($key),
        };
    }

    private function catalogKey(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
    }

    private function catalogFamilyKey(array $item, string $family): string
    {
        return json_encode([
            $item['item_type'],
            $this->catalogKey($item['category']),
            $this->catalogKey($item['subcategory'] ?? ''),
            $this->catalogKey($item['brand'] ?? ''),
            $this->catalogKey($family),
        ]);
    }

    private function variantDetails(string $name): ?array
    {
        $number = self::SIZE_NUMBER;
        $unit = self::SIZE_UNIT;
        $dimension = "$number(?:\s*(?:$unit))?";
        $measure = "(?:$dimension\s*[x×]\s*)+$dimension|$number\s*(?:$unit)";
        $secondarySize = '(?:\s+\((?:'.$measure.')\))?';
        $packaging = '(?:\s+(?:jar|pouch|can|bottle|bag|roll|pack|sachet|tube|box))?';
        $separator = '[\s\-–—,:_]+';
        $patterns = [
            '/^(?<family>GI C-Purlin 1\/4 (?:Substandard|Standard))\s+(?:\((?<note>[^()]+)\)\s+)?(?<label>'.$measure.')$/iu',
            '/^(?<family>.+?)[\s\-–—,:_]*(?<label>#\s*'.$number.$secondarySize.')$/iu',
            '/^(?<family>.+?)'.$separator.'(?<label>(?:'.$measure.')'.$secondarySize.$packaging.')$/iu',
            '/^(?<family>.+?)'.$separator.'\((?<label>'.$measure.')\)$/iu',
            '/^(?<label>'.$measure.')'.$separator.'(?<family>.+)$/iu',
            '/^(?<family>.+?)'.$separator.'(?<label>extra small|small|medium|large|big|extra large|tall can)$/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, trim($name), $matches)) {
                $label = preg_replace('/^#\s+/u', '#', $matches['label']);
                $label = preg_replace('/^(\d+(?:\.\d+)?)\s*mm$/iu', '$1mm', $label);
                if (! empty($matches['note'])) {
                    $label .= ' ('.$matches['note'].')';
                }

                return [
                    'family' => trim($matches['family']),
                    'label' => $label,
                ];
            }
        }

        return null;
    }

    private function variantSize(string $label): float
    {
        $namedSizes = ['extra small' => 1, 'small' => 2, 'medium' => 3, 'large' => 4, 'big' => 4, 'extra large' => 5];
        $normalizedLabel = strtolower($label);
        if (isset($namedSizes[$normalizedLabel])) {
            return $namedSizes[$normalizedLabel];
        }
        if (preg_match('/^#(\d+)/', $label, $gauge)) {
            return (float) $gauge[1];
        }
        if (! preg_match('/^(?<number>'.self::SIZE_NUMBER.')\s*(?<unit>'.self::SIZE_UNIT.')?/iu', $label, $size)) {
            return INF;
        }

        $value = (float) $size['number'];
        if (str_contains($size['number'], '/')) {
            [$numerator, $denominator] = explode('/', $size['number']);
            $parts = preg_split('/[ -]/', $numerator);
            if ((int) $denominator === 0) {
                return INF;
            }
            $whole = count($parts) === 2 ? (float) $parts[0] : 0;
            $value = $whole + (float) end($parts) / (int) $denominator;
        }

        return $value * match (strtolower($size['unit'] ?? '')) {
            'cm' => 10,
            'm', 'kg', 'l', 'liter', 'liters', 'litre', 'litres' => 1000,
            '"', '″', 'in', 'inch', 'inches' => 25.4,
            '′', "'", 'ft', 'feet' => 304.8,
            default => 1,
        };
    }

    public function snapshot(CustomerCart $cart): array
    {
        $references = collect($cart->items)->map(fn (array $item) => $this->reference($item));
        $products = Product::whereIn('id', $references->where('type', 'product')->pluck('id'))->get()->keyBy('id');
        $consumables = Consumable::whereIn('id', $references->where('type', 'consumable')->pluck('id'))->get()->keyBy('id');
        $items = array_map(function ($item) use ($cart, $products, $consumables) {
            ['type' => $type, 'id' => $id] = $this->reference($item);
            $stockItem = $type === 'product' ? $products->get($id) : $consumables->get($id);
            $summary = $stockItem
                ? ($type === 'product' ? $this->product($stockItem) : $this->consumable($stockItem))
                : ['id' => $id, 'item_type' => $type, 'name' => 'Unavailable item', 'category' => 'Others',
                    'price' => 0, 'stock' => 0, 'unit' => $type === 'consumable' ? 'pcs' : 'piece',
                    'image_url' => null];
            $saleUnit = $item['sale_unit'] ?? 'unit';
            $otherUsage = collect($cart->items)
                ->filter(function (array $other) use ($item, $type, $id): bool {
                    $reference = $this->reference($other);
                    return $reference['type'] === $type && $reference['id'] === $id
                        && $this->cartKey($other) !== $this->cartKey($item);
                })
                ->sum(fn (array $other): float => $this->stockUsage($other, $stockItem));
            $remainingStock = max(0, $summary['stock'] - $otherUsage);
            $customQuantity = $stockItem ? $this->customQuantity($stockItem, $saleUnit, $item['custom_measurements'] ?? null) : null;
            $price = $stockItem ? $this->linePrice($stockItem, $saleUnit, $customQuantity) : 0;
            $unit = $this->saleUnitLabel($stockItem, $saleUnit);

            return array_merge($summary, [
                'price' => $price,
                'unit' => $unit,
                'stock' => $summary['stock'] === null ? null : $this->saleQuantity($stockItem, $saleUnit, $remainingStock, $customQuantity),
                'sale_unit' => $saleUnit,
                'is_bulk' => (bool) ($this->saleUnitDefinition($stockItem, $saleUnit)['is_bulk'] ?? false),
                'quantity' => (float) $item['quantity'],
                'custom_measurements' => $item['custom_measurements'] ?? null,
            ]);
        }, $cart->items);

        return ['items' => $items, 'version' => $cart->version, 'checkout_key' => $cart->checkout_key];
    }

    public function updateCart(Customer $customer, array $data): array
    {
        return DB::transaction(function () use ($customer, $data) {
            Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $cart = $this->cart($customer);
            abort_if($cart->version !== (int) $data['version'], 409, 'Your cart changed in another window. Reload this page.');
            $references = collect($data['items'])->map(fn (array $item) => $this->reference($item));
            $products = Product::whereIn('id', $references->where('type', 'product')->pluck('id'))->get()->keyBy('id');
            $consumables = Consumable::whereIn('id', $references->where('type', 'consumable')->pluck('id'))
                ->where('is_active', true)->get()->keyBy('id');
            $previous = collect($cart->items)->keyBy(fn (array $item) => $this->cartKey($item));
            $items = [];
            $seen = [];
            $stockUsage = [];
            $previousStockUsage = [];
            $stockItems = [];

            foreach ($cart->items as $previousItem) {
                $reference = $this->reference($previousItem);
                $stockItem = $reference['type'] === 'product'
                    ? $products->get($reference['id'])
                    : $consumables->get($reference['id']);
                $key = $reference['type'].':'.$reference['id'];
                $previousStockUsage[$key] = ($previousStockUsage[$key] ?? 0)
                    + $this->stockUsage($previousItem, $stockItem, true);
            }

            foreach ($data['items'] as $item) {
                ['type' => $type, 'id' => $id] = $this->reference($item);
                $saleUnit = $item['sale_unit'] ?? 'unit';
                $key = $this->cartKey(array_merge($item, ['item_type' => $type, 'item_id' => $id, 'sale_unit' => $saleUnit]));
                if (isset($seen[$key])) $this->fail('Each item can appear only once in the cart.');
                $seen[$key] = true;
                $stockItem = $type === 'product' ? $products->get($id) : $consumables->get($id);
                $quantity = round((float) $item['quantity'], 3);
                $customQuantity = $this->customQuantity($stockItem, $saleUnit, $item['custom_measurements'] ?? null);
                $unitDefinition = $this->saleUnitDefinition($stockItem, $saleUnit);
                if (! $unitDefinition || ($type !== 'consumable' && $saleUnit !== 'unit')) {
                    $this->fail('The selected sale unit is invalid.');
                }
                $wholeUnits = $type === 'product' || ($unitDefinition['is_bulk'] ?? false);
                if ($wholeUnits && $quantity !== (float) (int) $quantity) {
                    $this->fail(($unitDefinition['is_bulk'] ?? false) ? 'Enter a whole number of bulk packs.' : 'Products are sold in whole units.');
                }
                $referenceKey = $type.':'.$id;
                $previousItem = $previous->get($key);
                $increasing = $quantity > (float) ($previousItem['quantity'] ?? 0);
                $unitAvailable = $saleUnit !== 'unit' && $type === 'consumable' && $unitDefinition !== null;
                if ($unitAvailable && $increasing && ! $unitDefinition) {
                    $this->fail('The selected selling unit is no longer available. Reload the catalog and review your cart.');
                }
                // Always allow removing/reducing stale lines. Otherwise two
                // unavailable products could prevent either one being removed.
                if ($increasing && ! $stockItem) {
                    $this->fail('An item is unavailable or has insufficient stock. Reload and review your cart.');
                }
                $cartItem = [
                    'item_type' => $type, 'item_id' => $id, 'quantity' => $quantity, 'sale_unit' => $saleUnit,
                    'sale_unit_multiplier' => $unitDefinition['stock_multiplier'] ?? 1,
                    'custom_measurements' => $customQuantity !== null ? ($item['custom_measurements'] ?? null) : null,
                    'calculated_quantity' => $customQuantity,
                ];
                $items[] = $cartItem;
                $stockItems[$referenceKey] = $stockItem;
                $stockUsage[$referenceKey] = ($stockUsage[$referenceKey] ?? 0)
                    + $this->stockUsage($cartItem, $stockItem, true);
            }
            foreach ($stockUsage as $key => $usage) {
                $stockItem = $stockItems[$key];
                if (! $stockItem) {
                    continue;
                }
                if ($usage > $stockItem->availableStock() + 0.0005
                    && $usage > ($previousStockUsage[$key] ?? 0) + 0.0005) {
                    $this->fail('An item is unavailable or has insufficient stock. Reload and review your cart.');
                }
            }
            $cart->update(['items' => $items, 'version' => $cart->version + 1, 'checkout_key' => (string) Str::uuid()]);

            return $this->snapshot($cart);
        }, 3);
    }

    public function importGuestCart(Customer $customer, string $draftId, array $selections): bool
    {
        return DB::transaction(function () use ($customer, $draftId, $selections) {
            Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $imports = DB::table('customer_cart_imports');
            $identity = ['customer_id' => $customer->id, 'draft_id' => $draftId];
            $import = (clone $imports)->where($identity)->first();
            if ($import) {
                return (bool) $import->adjusted;
            }

            $cart = $this->cart($customer);
            $items = collect($cart->items)->keyBy(fn (array $item) => $this->cartKey($item));
            $ids = collect($selections)->groupBy('item_type');
            $products = Product::whereIn('id', $ids->get('product', collect())->pluck('item_id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $consumables = Consumable::whereIn('id', $ids->get('consumable', collect())->pluck('item_id'))
                ->where('is_active', true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $inventory = ['product' => $products, 'consumable' => $consumables];
            $inCart = [];
            foreach ($items as $item) {
                ['type' => $type, 'id' => $id] = $this->reference($item);
                $stockItem = $inventory[$type]->get($id);
                if (! $stockItem) {
                    continue;
                }
                $key = $type.':'.$id;
                $inCart[$key] = ($inCart[$key] ?? 0) + $this->stockUsage($item, $stockItem);
            }

            $adjusted = false;
            $changed = false;
            foreach ($selections as $selection) {
                ['type' => $type, 'id' => $id] = $this->reference($selection);
                $stockItem = $inventory[$type]->get($id);
                $saleUnit = $selection['sale_unit'] ?? 'unit';
                $itemKey = $this->cartKey($selection);
                $unitDefinition = $this->saleUnitDefinition($stockItem, $saleUnit);
                if (! $stockItem || ($saleUnit !== 'unit' && ! $unitDefinition)
                    || (! $items->has($itemKey) && $items->count() >= 100)) {
                    $adjusted = true;
                    continue;
                }
                try {
                    $customQuantity = $this->customQuantity($stockItem, $saleUnit, $selection['custom_measurements'] ?? null);
                } catch (ValidationException) {
                    $adjusted = true;
                    continue;
                }

                $key = $type.':'.$id;
                $priorStock = $inCart[$key] ?? 0;
                $stock = $stockItem->availableStock();
                $current = $items->get($itemKey, []);
                $currentQuantity = (float) ($current['quantity'] ?? 0);
                $currentStock = $current ? $this->stockUsage($current, $stockItem) : 0;
                $available = $stock === null ? 1000000
                    : $this->saleQuantity($stockItem, $saleUnit, max(0, $stock - $priorStock) + $currentStock, $customQuantity);
                $requested = (float) $selection['quantity'];
                $added = min($requested, max(0, round(min($available, 1000000) - $currentQuantity, 3)));
                if ($type === 'product' || ($unitDefinition['is_bulk'] ?? false)) {
                    $added = floor($added);
                }
                $adjusted = $adjusted || $added < $requested;
                if ($added <= 0) {
                    continue;
                }

                $updated = array_replace($selection, ['quantity' => round($currentQuantity + $added, 3)]);
                $inCart[$key] = $priorStock - $currentStock + $this->stockUsage($updated, $stockItem);
                $items->put($itemKey, $updated);
                $changed = true;
            }

            if ($changed) {
                $this->updateCart($customer, ['version' => $cart->version, 'items' => $items->values()->all()]);
            }
            $imports->insert($identity + ['adjusted' => $adjusted]);

            return $adjusted;
        }, 3);
    }

    public function checkout(Customer $customer, array $data, StaffOrderService $workflow): Order
    {
        $workflow->expireStockReservations();

        return DB::transaction(function () use ($customer, $data, $workflow) {
            Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if ($existing = Order::where('request_key', $data['request_key'])->first()) {
                abort_unless($existing->customer_id === $customer->id && $existing->isPlacedOnline(), 403);

                return $existing;
            }
            $cart = $this->cart($customer);
            abort_if($cart->checkout_key !== $data['request_key'] || $cart->version !== (int) $data['version'],
                409, 'Your cart changed. Reload checkout and review your order.');
            if (! count($cart->items)) {
                $this->fail('Your cart is empty.');
            }
            $expected = collect($data['items'])->keyBy(fn (array $item) => $this->cartKey($item));
            if ($expected->count() !== count($cart->items)) {
                $this->fail('Your cart changed. Reload checkout and review your order.');
            }
            $references = collect($cart->items)->map(fn (array $item) => $this->reference($item));
            $products = Product::whereIn('id', $references->where('type', 'product')->pluck('id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $consumables = Consumable::whereIn('id', $references->where('type', 'consumable')->pluck('id'))
                ->where('is_active', true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $lines = [];
            $subtotal = 0;
            $stockNeeded = [];
            foreach ($cart->items as $item) {
                ['type' => $type, 'id' => $id] = $this->reference($item);
                $stockItem = $type === 'product' ? $products->get($id) : $consumables->get($id);
                $saleUnit = $item['sale_unit'] ?? 'unit';
                $expectedItem = $expected->get($this->cartKey($item));
                if (! $stockItem || ! $expectedItem) {
                    $this->fail('An item is unavailable or has insufficient stock. Return to your cart and review it.');
                }
                $unitDefinition = $this->saleUnitDefinition($stockItem, $saleUnit);
                if ($saleUnit !== 'unit'
                    && (! $unitDefinition
                        || abs((float) ($item['sale_unit_multiplier'] ?? 0) - (float) $unitDefinition['stock_multiplier']) > 0.0005)) {
                    $this->fail('Selling unit details changed. Return to your cart, update it, and review the current order.');
                }
                $customQuantity = $this->customQuantity($stockItem, $saleUnit, $item['custom_measurements'] ?? null);
                $price = StaffOrderService::cents($this->linePrice($stockItem, $saleUnit, $customQuantity));
                if (round((float) $expectedItem['quantity'], 3) !== round((float) $item['quantity'], 3)
                    || ($expectedItem['sale_unit'] ?? 'unit') !== $saleUnit
                    || StaffOrderService::cents($expectedItem['expected_price']) !== $price) {
                    $this->fail('Product prices or quantities changed. Reload checkout to review the current total.');
                }
                if ($price < 0) {
                    $this->fail('A product price is invalid. Please contact the store.');
                }
                if ($type === 'product'
                    && (float) $item['quantity'] !== (float) (int) $item['quantity']) {
                    $this->fail('Products are sold in whole units.');
                }
                $stockQuantity = $this->stockUsage($item, $stockItem);
                $referenceKey = $type.':'.$id;
                $stockNeeded[$referenceKey] = ($stockNeeded[$referenceKey] ?? 0) + $stockQuantity;
                $total = (int) round($price * (float) $item['quantity']);
                $subtotal += $total;
                $lines[] = [
                    'product_id' => $type === 'product' ? $stockItem->id : null,
                    'consumable_id' => $type === 'consumable' ? $stockItem->id : null,
                    'name' => $stockItem->name,
                    'unit' => $this->saleUnitLabel($stockItem, $saleUnit),
                    'quantity' => (float) $item['quantity'], 'stock_quantity' => $stockQuantity,
                    'unit_price' => $price / 100, 'total_amount' => $total / 100,
                    'customization' => $customQuantity !== null ? [
                        'measurements' => array_replace($unitDefinition['calculation_defaults'], $item['custom_measurements'] ?? []),
                        'calculated_quantity' => $customQuantity,
                        'output_unit' => ($unitDefinition['calculation_type'] ?? null) === 'board_feet'
                            ? 'board feet' : $stockItem->calculation_output_unit,
                    ] : null,
                ];
            }
            foreach ($stockNeeded as $key => $quantity) {
                [$type, $id] = explode(':', $key, 2);
                $stockItem = $type === 'product' ? $products->get((int) $id) : $consumables->get((int) $id);
                if ($quantity > $stockItem->availableStock() + 0.0005) {
                    $this->fail('An item is unavailable or has insufficient stock. Return to your cart and review it.');
                }
            }
            if ($subtotal > 9999999999) {
                $this->fail('Order total exceeds the supported amount.');
            }
            $delivery = $data['fulfillment'] === 'delivery';
            $schedule = $data['date'].' '.($delivery ? '00:00' : $data['time']).':00';
            $placedAt = now();
            $deadline = ! $delivery && $data['payment_method'] === 'Online' && $subtotal > 0
                ? $placedAt->copy()->addMinutes(config('customer.payment_reference_minutes'))
                : null;
            $order = Order::create([
                'number' => OrderNumber::next($placedAt),
                'request_key' => $data['request_key'], 'staff_name' => 'Customer order',
                'customer_id' => $customer->id, 'customer_name' => $data['name'], 'phone' => $data['phone'],
                'address' => $delivery ? $data['address'] : null,
                'delivery_landmark' => $delivery ? ($data['delivery_landmark'] ?? null) : null,
                'type' => $delivery ? 'Delivery' : 'Pickup', 'delivery_details_pending' => $delivery,
                'status' => 'Pending', 'payment_method' => $data['payment_method'], 'payment_status' => $subtotal > 0 ? 'Unpaid' : 'Paid',
                'subtotal' => $subtotal / 100, 'delivery_fee' => 0,
                'total_amount' => $subtotal / 100, 'paid_amount' => 0,
                'placed_at' => $placedAt, 'scheduled_at' => $schedule, 'stock_reserved' => true,
                'payment_reference_due_at' => $deadline,
                'notes' => $delivery ? null : 'Customer scheduled pickup for '.$data['date'].' at '.$data['time'].'.',
            ]);
            $order->items()->createMany($lines);
            foreach ($lines as $line) {
                $stockItem = $line['consumable_id']
                    ? $consumables->get($line['consumable_id'])
                    : $products->get($line['product_id']);
                $workflow->reserveStock($stockItem, $line['stock_quantity']);
            }
            $workflow->syncSales($order);
            $cart->update(['items' => [], 'version' => $cart->version + 1, 'checkout_key' => (string) Str::uuid()]);
            Log::info("Customer ({$customer->username}) placed order {$order->display_number}");

            return $order;
        }, 3);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['order' => $message]);
    }

    private function salePrice(Product|Consumable $stockItem, string $saleUnit): float
    {
        return (float) ($this->saleUnitDefinition($stockItem, $saleUnit)['price'] ?? $stockItem->price);
    }

    private function linePrice(Product|Consumable $stockItem, string $saleUnit, ?float $customQuantity): float
    {
        return ($customQuantity ?? 1) * $this->salePrice($stockItem, $saleUnit);
    }

    private function sellingUnits(Consumable $consumable): array
    {
        $baseUnit = [
            'code' => 'unit', 'label' => Consumable::unitLabel($consumable->unit ?: 'unit'),
            'price' => (float) $consumable->price, 'stock_multiplier' => 1, 'is_bulk' => false,
            'calculation_type' => $consumable->unit === 'board_feet' ? 'board_feet' : ($consumable->is_customizable ? ($consumable->calculation_type ?: 'manual') : 'manual'),
            'calculation_fields' => $consumable->unit === 'board_feet'
                ? array_values(array_intersect(['length'], $consumable->calculation_fields ?: [])) : ($consumable->calculation_fields ?: []),
            'calculation_defaults' => $consumable->calculation_defaults ?: [],
        ];

        return $consumable->sellingUnits->map(function ($unit) use ($consumable, $baseUnit): array {
            $isBase = strcasecmp($unit->code, $consumable->unit ?? '') === 0 && (float) $unit->stock_multiplier === 1.0;
            $calculation = $isBase && $unit->calculation_type === null ? $baseUnit : [
                'calculation_type' => $unit->calculation_type ?: 'manual',
                'calculation_fields' => $unit->calculation_fields ?: [],
                'calculation_defaults' => $unit->calculation_defaults ?: [],
            ];
            if ($isBase && $consumable->unit === 'board_feet') {
                $calculation['calculation_type'] = 'board_feet';
                $calculation['calculation_fields'] = array_values(array_intersect(['length'], $calculation['calculation_fields']));
            } elseif ($calculation['calculation_type'] === 'board_feet') {
                $calculation['calculation_type'] = 'manual';
                $calculation['calculation_fields'] = [];
            }

            return [
                'code' => $isBase ? 'unit' : $unit->code,
                'label' => Consumable::unitLabel($unit->label),
                'price' => (float) $unit->price,
                'stock_multiplier' => (float) $unit->stock_multiplier,
                'is_bulk' => (bool) $unit->is_bulk,
            ] + $calculation;
        })->values()->all() ?: [$baseUnit];
    }

    private function saleUnitDefinition(Product|Consumable|null $stockItem, string $saleUnit): ?array
    {
        if ($stockItem instanceof Consumable) {
            return collect($this->sellingUnits($stockItem))->firstWhere('code', $saleUnit)
                ?: ($saleUnit === 'unit'
                    ? ['code' => 'unit', 'label' => Consumable::unitLabel($stockItem->unit ?: 'unit'), 'price' => (float) $stockItem->price, 'stock_multiplier' => 1, 'calculation_type' => 'manual']
                    : null);
        }

        return $saleUnit === 'unit'
            ? ['code' => 'unit', 'label' => $stockItem?->stock_unit ?: 'piece', 'price' => (float) ($stockItem?->price ?? 0), 'stock_multiplier' => 1]
            : null;
    }

    private function customQuantity(Product|Consumable|null $stockItem, string $saleUnit, mixed $measurements): ?float
    {
        $unitDefinition = $this->saleUnitDefinition($stockItem, $saleUnit);
        $type = $unitDefinition['calculation_type'] ?? 'manual';
        $fieldDefaults = $this->calculationDefaults($type);
        if (! $stockItem instanceof Consumable || $fieldDefaults === []) {
            if ($measurements !== null) {
                $this->fail('This item has fixed store pricing and cannot be customized.');
            }
            return null;
        }
        $defaults = array_replace($fieldDefaults, $unitDefinition['calculation_defaults'] ?? []);
        $editable = $unitDefinition['calculation_fields'] ?: ($type === 'board_feet' ? [] : array_keys($fieldDefaults));
        $measurements ??= [];
        if (! is_array($measurements) || array_diff(array_keys($measurements), $editable)) {
            $this->fail('Only measurements enabled by the store may be changed.');
        }
        $number = function (string $key) use ($measurements, $defaults, $editable): float {
            $value = array_key_exists($key, $measurements)
                ? $measurements[$key]
                : (! in_array($key, $editable, true) ? ($defaults[$key] ?? null) : null);
            if (! is_numeric($value) || (float) $value <= 0 || (float) $value > 1000000) {
                $this->fail('All measurements must be positive and within the allowed range.');
            }
            return (float) $value;
        };
        $quantity = match ($type) {
            'board_feet' => $number('length') * $number('width') * $number('depth') / 12,
            'wood_board_feet' => $number('length') * $number('width') * $number('thickness') / 12,
            'volume' => $number('length') * $number('width') * $number('depth'),
            'area' => $number('length') * $number('width'),
            'roofing_sheets' => ceil(($number('roof_length') * $number('slope_length') * (1 + min(100, $number('waste_percentage')) / 100)) / $number('sheet_coverage')),
        };
        $quantity = round($quantity, 3);
        if (! is_finite($quantity) || $quantity <= 0 || $quantity > 100000000) {
            $this->fail('The requested measurements produce an invalid quantity.');
        }
        return $quantity;
    }

    private function calculationDefaults(string $type): array
    {
        return match ($type) {
            'board_feet', 'volume' => ['length' => 1, 'width' => 1, 'depth' => 1],
            'wood_board_feet' => ['length' => 10, 'width' => 2, 'thickness' => 1],
            'area' => ['length' => 1, 'width' => 1],
            'roofing_sheets' => ['roof_length' => 5, 'slope_length' => 4, 'sheet_coverage' => 1.8, 'waste_percentage' => 10],
            default => [],
        };
    }

    private function saleUnitLabel(Product|Consumable|null $stockItem, string $saleUnit): string
    {
        return $this->saleUnitDefinition($stockItem, $saleUnit)['label']
            ?? ($stockItem instanceof Consumable ? Consumable::unitLabel($stockItem->unit ?: 'pcs') : ($stockItem?->stock_unit ?: 'piece'));
    }

    private function saleQuantity(Product|Consumable|null $stockItem, string $saleUnit, float $stock, ?float $customQuantity = null): int|float
    {
        if (! $stockItem) {
            return 0;
        }
        $unit = $this->saleUnitDefinition($stockItem, $saleUnit);
        $multiplier = ($customQuantity ?? 1) * (float) ($unit['stock_multiplier'] ?? 1);
        $available = $multiplier > 0 ? ($stock + 0.0000001) / $multiplier : 0;
        return $stockItem instanceof Product || ($unit['is_bulk'] ?? false) || ($customQuantity === null && $multiplier > 1)
            ? (int) floor($available) : floor($available * 1000) / 1000;
    }

    private function stockUsage(array $item, Product|Consumable|null $stockItem, bool $useSavedUnitMultiplier = false): float
    {
        if ($stockItem instanceof Consumable && $stockItem->stock === null) {
            return 0;
        }
        $quantity = (float) ($item['quantity'] ?? 0);
        $saleUnit = $item['sale_unit'] ?? 'unit';
        $customQuantity = $this->customQuantity($stockItem, $saleUnit, $item['custom_measurements'] ?? null);
        if ($customQuantity !== null) {
            $multiplier = $useSavedUnitMultiplier
                ? (float) ($item['sale_unit_multiplier'] ?? 1)
                : (float) ($this->saleUnitDefinition($stockItem, $saleUnit)['stock_multiplier'] ?? 1);
            return round($quantity * $customQuantity * $multiplier, 3);
        }
        $multiplier = $useSavedUnitMultiplier
            ? (float) ($item['sale_unit_multiplier'] ?? 1)
            : (float) ($this->saleUnitDefinition($stockItem, $saleUnit)['stock_multiplier'] ?? 1);
        return round($quantity * $multiplier, 3);
    }

    private function cartKey(array $item): string
    {
        ['type' => $type, 'id' => $id] = $this->reference($item);

        $customKey = isset($item['custom_measurements']) ? json_encode($item['custom_measurements']) : '';
        return $type.':'.$id.':'.($item['sale_unit'] ?? 'unit').':'.$customKey;
    }

    private function reference(array $item): array
    {
        $type = $item['item_type'] ?? 'product';
        $id = (int) ($item['item_id'] ?? $item['product_id'] ?? 0);

        if (! in_array($type, ['product', 'consumable'], true) || $id < 1) {
            $this->fail('A selected item is invalid. Reload the page and try again.');
        }

        return ['type' => $type, 'id' => $id];
    }
}
