<?php

namespace App\Http\Controllers;

use App\Models\Consumable;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConsumableController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | STORE / ADD CONSUMABLE
    |--------------------------------------------------------------------------
    */

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',

            'category' => 'nullable|string|max:255',

            'unit' => 'required|string|max:50',

            'stock' => 'required|numeric|min:0',

            'minimum_stock' => 'required|numeric|min:0',

            'price' => 'required|numeric|min:0',

            'calculation_type' => 'sometimes|in:manual,dimensions,wood_board_feet,volume,roofing_sheets,area',
            'calculation_divisor' => 'nullable|numeric|gt:0|required_if:calculation_type,dimensions',
            'calculation_output_unit' => 'nullable|string|max:50|required_if:calculation_type,dimensions',
            'is_customizable' => 'nullable|boolean',

            'truck_load_price' => 'nullable|numeric|decimal:0,2|min:0|max:99999999.99|required_with:truck_load_quantity',

            'truck_load_quantity' => 'nullable|numeric|decimal:0,3|min:0.001|max:1000000|required_with:truck_load_price',

            'selling_units' => 'nullable|array|max:20',
            'selling_units.*.code' => 'required_with:selling_units|string|alpha_dash|max:50|distinct',
            'selling_units.*.label' => 'required_with:selling_units|string|max:100',
            'selling_units.*.price' => 'required_with:selling_units|numeric|min:0',
            'selling_units.*.stock_multiplier' => 'required_with:selling_units|numeric|gt:0',
        ]);

        $consumable = Consumable::create([
            'name' => $validated['name'],

            'category' => $validated['category'] ?? null,

            'unit' => $validated['unit'],

            'stock' => $validated['stock'],

            'minimum_stock' => $validated['minimum_stock'],

            'price' => $validated['price'],

            'calculation_type' => $validated['calculation_type'] ?? 'manual',
            'calculation_divisor' => ($validated['calculation_type'] ?? 'manual') === 'wood_board_feet' ? 12 : (($validated['calculation_type'] ?? 'manual') === 'dimensions' ? $validated['calculation_divisor'] : null),
            'calculation_output_unit' => match ($validated['calculation_type'] ?? 'manual') {
                'wood_board_feet' => 'board feet', 'volume' => 'cubic meters', 'roofing_sheets' => 'sheets',
                'area' => 'square meters', 'dimensions' => $validated['calculation_output_unit'], default => null,
            },

            'truck_load_price' => $validated['truck_load_price'] ?? null,

            'truck_load_quantity' => $validated['truck_load_quantity'] ?? null,

            'is_active' => true,
            'is_customizable' => (bool) ($validated['is_customizable'] ?? false),
        ]);
        $this->syncSellingUnits($consumable, $validated['selling_units'] ?? null);

        return redirect()
            ->route('inventory.management')
            ->with(
                'success',
                'Consumable added successfully.'
            );
    }


    /*
    |--------------------------------------------------------------------------
    | UPDATE / EDIT CONSUMABLE
    |--------------------------------------------------------------------------
    */

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',

            'category' => 'nullable|string|max:255',

            'unit' => 'required|string|max:50',

            'stock' => 'required|numeric|min:0',

            'minimum_stock' => 'required|numeric|min:0',

            'price' => 'required|numeric|min:0',

            'calculation_type' => 'sometimes|in:manual,dimensions,wood_board_feet,volume,roofing_sheets,area',
            'calculation_divisor' => 'nullable|numeric|gt:0|required_if:calculation_type,dimensions',
            'calculation_output_unit' => 'nullable|string|max:50|required_if:calculation_type,dimensions',
            'is_customizable' => 'nullable|boolean',

            'truck_load_price' => 'nullable|numeric|decimal:0,2|min:0|max:99999999.99|required_with:truck_load_quantity',

            'truck_load_quantity' => 'nullable|numeric|decimal:0,3|min:0.001|max:1000000|required_with:truck_load_price',

            'selling_units' => 'nullable|array|max:20',
            'selling_units.*.code' => 'required_with:selling_units|string|alpha_dash|max:50|distinct',
            'selling_units.*.label' => 'required_with:selling_units|string|max:100',
            'selling_units.*.price' => 'required_with:selling_units|numeric|min:0',
            'selling_units.*.stock_multiplier' => 'required_with:selling_units|numeric|gt:0',
        ]);

        DB::transaction(function () use ($id, $validated) {
            $consumable = Consumable::lockForUpdate()->findOrFail($id);
            $type = $validated['calculation_type'] ?? 'manual';
            $consumable->update($validated + [
                'calculation_type' => $type,
                'calculation_divisor' => $type === 'wood_board_feet' ? 12 : ($type === 'dimensions' ? ($validated['calculation_divisor'] ?? null) : null),
                'calculation_output_unit' => match ($type) {
                    'wood_board_feet' => 'board feet', 'volume' => 'cubic meters', 'roofing_sheets' => 'sheets',
                    'area' => 'square meters', 'dimensions' => $validated['calculation_output_unit'] ?? null, default => null,
                },
                'is_customizable' => (bool) ($validated['is_customizable'] ?? false),
                'category' => $validated['category'] ?? null,
                'truck_load_price' => null,
                'truck_load_quantity' => null,
            ]);
            $this->syncSellingUnits($consumable, $validated['selling_units'] ?? null);
        });

        return redirect()
            ->route('inventory.management')
            ->with(
                'success',
                'Consumable updated successfully.'
            );
    }


    /*
    |--------------------------------------------------------------------------
    | ACTIVATE / DEACTIVATE
    |--------------------------------------------------------------------------
    */

    public function toggleStatus($id)
    {
        $consumable = Consumable::findOrFail($id);

        $consumable->update([
            'is_active' => !$consumable->is_active,
        ]);

        $message = $consumable->is_active
            ? 'Consumable activated successfully.'
            : 'Consumable deactivated successfully.';

        return redirect()
            ->route('inventory.management')
            ->with(
                'success',
                $message
            );
    }


    /*
    |--------------------------------------------------------------------------
    | DELETE
    |--------------------------------------------------------------------------
    */

    public function destroy($id)
    {
        DB::transaction(function () use ($id) {
            $consumable = Consumable::lockForUpdate()->findOrFail($id);
            if (OrderItem::onOpenOrders()->where('consumable_id', $consumable->id)->exists()) {
                throw ValidationException::withMessages(['delete' => 'This consumable is on an open order and cannot be deleted.']);
            }
            $consumable->delete();
        });

        return redirect()
            ->route('inventory.management')
            ->with(
                'success',
                'Consumable deleted successfully.'
            );
    }

    private function syncSellingUnits(Consumable $consumable, ?array $units): void
    {
        $units = $units ?? [[
            'code' => $consumable->unit,
            'label' => $consumable->unit,
            'price' => $consumable->price,
            'stock_multiplier' => 1,
        ]];
        if ($units && count($units) === 1 && $consumable->truck_load_price !== null && $consumable->truck_load_quantity !== null) {
            $units[] = [
                'code' => 'truckload',
                'label' => 'Truckload',
                'price' => $consumable->truck_load_price,
                'stock_multiplier' => $consumable->truck_load_quantity,
            ];
        }
        $baseCode = strtolower((string) $consumable->unit);
        $normalized = collect($units)->map(function (array $unit, int $index) use ($baseCode, $consumable): array {
            $code = strtolower(trim((string) $unit['code']));
            return [
                'code' => $code,
                'label' => trim((string) $unit['label']),
                'price' => $code === $baseCode ? (float) $consumable->price : (float) $unit['price'],
                'stock_multiplier' => $code === $baseCode ? 1 : (float) $unit['stock_multiplier'],
                'is_active' => true,
                'sort_order' => $index,
            ];
        })->values();
        if (! $normalized->contains('code', $baseCode)) {
            $normalized->prepend([
                'code' => $baseCode,
                'label' => $baseCode,
                'price' => (float) $consumable->price,
                'stock_multiplier' => 1,
                'is_active' => true,
                'sort_order' => 0,
            ]);
        }
        $consumable->sellingUnits()->delete();
        $consumable->sellingUnits()->createMany($normalized->all());
    }
}
