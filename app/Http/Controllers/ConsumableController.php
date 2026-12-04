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
        // Product Management submits a single consumable unit as flat fields.
        if (! $request->has('unit_entries') && $request->filled('unit')) {
            $bulk = $request->validate([
                'truck_load_price' => 'nullable|required_with:truck_load_quantity|numeric|min:0',
                'truck_load_quantity' => 'nullable|required_with:truck_load_price|numeric|gt:0',
            ]);
            $entries = [$request->only('unit', 'price', 'stock', 'minimum_stock')];
            if (isset($bulk['truck_load_price'], $bulk['truck_load_quantity'])) {
                $entries[] = ['unit' => 'truckload', 'price' => $bulk['truck_load_price'],
                    'stock_multiplier' => $bulk['truck_load_quantity'], 'is_bulk' => true];
            }
            $request->merge(['unit_entries' => $entries]);
        }
        $validated = $request->validate([
            'name' => 'required|string|max:255',

            'category' => 'nullable|string|max:255',

            'unit_entries' => 'required|array|min:1|max:20',
            'unit_entries.*.unit' => 'required|string|alpha_dash|max:50|distinct',
            'unit_entries.*.stock' => 'nullable|numeric|min:0',
            'unit_entries.*.minimum_stock' => 'nullable|numeric|min:0',
            'unit_entries.*.price' => 'required|numeric|min:0',
            'unit_entries.*.stock_multiplier' => 'nullable|numeric|gt:0',
            'unit_entries.*.calculation_type' => 'nullable|in:manual,board_feet',
            'unit_entries.*.editable_fields' => 'nullable|array|max:3',
            'unit_entries.*.editable_fields.*' => 'string|in:length,width,depth',
            'unit_entries.*.calculation_defaults' => 'nullable|array|max:3',
            'unit_entries.*.calculation_defaults.*' => 'numeric|gt:0|max:1000000',
            'unit_entries.*.is_bulk' => 'nullable|boolean',

            'unit' => 'nullable|string|max:50',

            'stock' => 'nullable|numeric|min:0',

            'minimum_stock' => 'nullable|numeric|min:0',

            'price' => 'nullable|numeric|min:0',

            'calculation_type' => 'sometimes|in:manual,dimensions,wood_board_feet,volume,roofing_sheets,area',
            'calculation_divisor' => 'nullable|numeric|gt:0|required_if:calculation_type,dimensions',
            'calculation_output_unit' => 'nullable|string|max:50|required_if:calculation_type,dimensions',
            'editable_fields' => 'nullable|array|max:10',
            'editable_fields.*' => 'string|max:50',
            'calculation_defaults' => 'nullable|array|max:10',
            'calculation_defaults.*' => 'numeric|gt:0|max:1000000',
            'is_customizable' => 'nullable|boolean',

            'selling_units' => 'nullable|array|max:20',
            'selling_units.*.code' => 'required_with:selling_units|string|alpha_dash|max:50|distinct',
            'selling_units.*.label' => 'required_with:selling_units|string|max:100',
            'selling_units.*.price' => 'required_with:selling_units|numeric|min:0',
            'selling_units.*.stock_multiplier' => 'required_with:selling_units|numeric|gt:0',
            'selling_units.*.is_bulk' => 'nullable|boolean',
        ]);

        $unitSettings = $this->normalizeUnitEntries($validated['unit_entries']);
        $calculation = $unitSettings['base']['calculation'];
        $consumable = Consumable::create([
            'name' => $validated['name'],

            'category' => $validated['category'] ?? null,

            'unit' => $unitSettings['base']['unit'],

            'stock' => $unitSettings['base']['stock'],

            'minimum_stock' => $unitSettings['base']['minimum_stock'],

            'price' => $unitSettings['base']['price'],

            'calculation_type' => $calculation['calculation_type'],
            'calculation_divisor' => $calculation['calculation_type'] === 'board_feet' ? 12 : null,
            'calculation_output_unit' => $calculation['calculation_type'] === 'board_feet' ? 'board feet' : null,
            'calculation_fields' => $calculation['calculation_fields'],
            'calculation_defaults' => $calculation['calculation_defaults'],

            'is_active' => true,
            'is_customizable' => $calculation['calculation_fields'] !== [],
        ]);
        $this->syncSellingUnits($consumable, $unitSettings['additional']);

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

            'unit_entries' => 'required|array|min:1|max:20',
            'unit_entries.*.unit' => 'required|string|alpha_dash|max:50|distinct',
            'unit_entries.*.stock' => 'nullable|numeric|min:0',
            'unit_entries.*.minimum_stock' => 'nullable|numeric|min:0',
            'unit_entries.*.price' => 'required|numeric|min:0',
            'unit_entries.*.stock_multiplier' => 'nullable|numeric|gt:0',
            'unit_entries.*.calculation_type' => 'nullable|in:manual,board_feet',
            'unit_entries.*.editable_fields' => 'nullable|array|max:3',
            'unit_entries.*.editable_fields.*' => 'string|in:length,width,depth',
            'unit_entries.*.calculation_defaults' => 'nullable|array|max:3',
            'unit_entries.*.calculation_defaults.*' => 'numeric|gt:0|max:1000000',
            'unit_entries.*.is_bulk' => 'nullable|boolean',

            'unit' => 'nullable|string|max:50',

            'stock' => 'nullable|numeric|min:0',

            'minimum_stock' => 'nullable|numeric|min:0',

            'price' => 'nullable|numeric|min:0',

            'calculation_type' => 'sometimes|in:manual,dimensions,wood_board_feet,volume,roofing_sheets,area',
            'calculation_divisor' => 'nullable|numeric|gt:0|required_if:calculation_type,dimensions',
            'calculation_output_unit' => 'nullable|string|max:50|required_if:calculation_type,dimensions',
            'editable_fields' => 'nullable|array|max:10',
            'editable_fields.*' => 'string|max:50',
            'calculation_defaults' => 'nullable|array|max:10',
            'calculation_defaults.*' => 'numeric|gt:0|max:1000000',
            'is_customizable' => 'nullable|boolean',

            'selling_units' => 'nullable|array|max:20',
            'selling_units.*.code' => 'required_with:selling_units|string|alpha_dash|max:50|distinct',
            'selling_units.*.label' => 'required_with:selling_units|string|max:100',
            'selling_units.*.price' => 'required_with:selling_units|numeric|min:0',
            'selling_units.*.stock_multiplier' => 'required_with:selling_units|numeric|gt:0',
            'selling_units.*.is_bulk' => 'nullable|boolean',
        ]);

        DB::transaction(function () use ($id, $validated) {
            $consumable = Consumable::lockForUpdate()->findOrFail($id);
            $unitSettings = $this->normalizeUnitEntries($validated['unit_entries']);
            $calculation = $unitSettings['base']['calculation'];
            $consumable->update(array_merge($validated, [
                'unit' => $unitSettings['base']['unit'],
                'stock' => $unitSettings['base']['stock'],
                'minimum_stock' => $unitSettings['base']['minimum_stock'],
                'price' => $unitSettings['base']['price'],
                'calculation_type' => $calculation['calculation_type'],
                'calculation_divisor' => $calculation['calculation_type'] === 'board_feet' ? 12 : null,
                'calculation_output_unit' => $calculation['calculation_type'] === 'board_feet' ? 'board feet' : null,
                'calculation_fields' => $calculation['calculation_fields'],
                'calculation_defaults' => $calculation['calculation_defaults'],
                'is_customizable' => $calculation['calculation_fields'] !== [],
                'category' => $validated['category'] ?? null,
            ]));
            $this->syncSellingUnits($consumable, $unitSettings['additional']);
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

    private function normalizeUnitEntries(array $entries): array
    {
        $base = $entries[0];
        $baseStock = isset($base['stock']) ? (float) $base['stock'] : null;
        $base['calculation'] = $this->normalizeUnitCalculation($base);
        $additional = collect(array_slice($entries, 1))->map(function (array $entry) use ($baseStock): array {
            $stock = (float) ($entry['stock'] ?? 0);
            $stockMultiplier = (float) ($entry['stock_multiplier'] ?? 0);
            return [
                'code' => strtolower(trim((string) $entry['unit'])),
                'label' => trim((string) $entry['unit']),
                'price' => (float) $entry['price'],
                'stock_multiplier' => $stockMultiplier > 0 ? $stockMultiplier : ($stock > 0 && $baseStock > 0 ? $baseStock / $stock : 1),
                'is_bulk' => (bool) ($entry['is_bulk'] ?? false),
                ...$this->normalizeUnitCalculation($entry),
            ];
        })->all();

        return [
            'base' => [
                'unit' => strtolower(trim((string) $base['unit'])),
                'stock' => $baseStock,
                'minimum_stock' => (float) ($base['minimum_stock'] ?? 0),
                'price' => (float) $base['price'],
                'calculation' => $base['calculation'],
            ],
            'additional' => $additional,
        ];
    }

    private function normalizeUnitCalculation(array $entry): array
    {
        $type = $entry['calculation_type'] ?? 'manual';
        if ($type !== 'board_feet') {
            return [
                'calculation_type' => 'manual',
                'calculation_fields' => [],
                'calculation_defaults' => [],
            ];
        }

        $submitted = $entry['calculation_defaults'] ?? [];
        return [
            'calculation_type' => 'board_feet',
            'calculation_fields' => array_values(array_intersect(
                ['length', 'width', 'depth'],
                array_values($entry['editable_fields'] ?? [])
            )),
            'calculation_defaults' => [
                'length' => (float) ($submitted['length'] ?? 1),
                'width' => (float) ($submitted['width'] ?? 1),
                'depth' => (float) ($submitted['depth'] ?? 1),
            ],
        ];
    }

    private function normalizeCalculationSettings(array $validated): array
    {
        $type = $validated['calculation_type'] ?? 'manual';
        $definitions = [
            'wood_board_feet' => [
                'length' => 10, 'width' => 2, 'thickness' => 1,
            ],
            'volume' => [
                'length' => 1, 'width' => 1, 'depth' => 1,
            ],
            'area' => [
                'length' => 1, 'width' => 1,
            ],
            'roofing_sheets' => [
                'roof_length' => 5, 'slope_length' => 4, 'sheet_coverage' => 1.8, 'waste_percentage' => 10,
            ],
        ];
        $defaults = $definitions[$type] ?? [];
        $submittedDefaults = $validated['calculation_defaults'] ?? [];
        foreach ($defaults as $key => $default) {
            $defaults[$key] = (float) ($submittedDefaults[$key] ?? $default);
        }

        $fields = array_values(array_intersect(
            array_keys($defaults),
            array_values($validated['editable_fields'] ?? [])
        ));
        if ($type !== 'manual' && $fields === []) {
            throw ValidationException::withMessages([
                'editable_fields' => 'Select at least one measurement that customers can edit.',
            ]);
        }

        return ['fields' => $fields, 'defaults' => $defaults];
    }

    private function syncSellingUnits(Consumable $consumable, ?array $units): void
    {
        $units = $units ?? [[
            'code' => $consumable->unit,
            'label' => $consumable->unit,
            'price' => $consumable->price,
            'stock_multiplier' => 1,
        ]];
        $baseCode = strtolower((string) $consumable->unit);
        $normalized = collect($units)->map(function (array $unit, int $index) use ($baseCode, $consumable): array {
            $code = strtolower(trim((string) $unit['code']));
            return [
                'code' => $code,
                'label' => trim((string) $unit['label']),
                'price' => $code === $baseCode ? (float) $consumable->price : (float) $unit['price'],
                'stock_multiplier' => $code === $baseCode ? 1 : (float) $unit['stock_multiplier'],
                'is_bulk' => (bool) ($unit['is_bulk'] ?? false),
                'calculation_type' => $unit['calculation_type'] ?? 'manual',
                'calculation_fields' => $unit['calculation_fields'] ?? [],
                'calculation_defaults' => $unit['calculation_defaults'] ?? [],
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
                'is_bulk' => false,
                'calculation_type' => $consumable->calculation_type ?: 'manual',
                'calculation_fields' => $consumable->calculation_fields ?: [],
                'calculation_defaults' => $consumable->calculation_defaults ?: [],
                'is_active' => true,
                'sort_order' => 0,
            ]);
        }
        $consumable->sellingUnits()->delete();
        $consumable->sellingUnits()->createMany($normalized->all());
    }
}
