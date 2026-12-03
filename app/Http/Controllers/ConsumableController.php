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

            'unit_entries' => 'required|array|min:1|max:20',
            'unit_entries.*.unit' => 'required|string|alpha_dash|max:50|distinct',
            'unit_entries.*.stock' => 'required|numeric|min:0',
            'unit_entries.*.minimum_stock' => 'required|numeric|min:0',
            'unit_entries.*.price' => 'required|numeric|min:0',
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
        $calculation = $this->normalizeCalculationSettings($validated);
        $consumable = Consumable::create([
            'name' => $validated['name'],

            'category' => $validated['category'] ?? null,

            'unit' => $unitSettings['base']['unit'],

            'stock' => $unitSettings['base']['stock'],

            'minimum_stock' => $unitSettings['base']['minimum_stock'],

            'price' => $unitSettings['base']['price'],

            'calculation_type' => $validated['calculation_type'] ?? 'manual',
            'calculation_divisor' => ($validated['calculation_type'] ?? 'manual') === 'wood_board_feet' ? 12 : (($validated['calculation_type'] ?? 'manual') === 'dimensions' ? $validated['calculation_divisor'] : null),
            'calculation_output_unit' => match ($validated['calculation_type'] ?? 'manual') {
                'wood_board_feet' => 'board feet', 'volume' => 'cubic meters', 'roofing_sheets' => 'sheets',
                'area' => 'square meters', 'dimensions' => $validated['calculation_output_unit'], default => null,
            },
            'calculation_fields' => $calculation['fields'],
            'calculation_defaults' => $calculation['defaults'],

            'is_active' => true,
            'is_customizable' => $calculation['fields'] !== [],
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
            'unit_entries.*.stock' => 'required|numeric|min:0',
            'unit_entries.*.minimum_stock' => 'required|numeric|min:0',
            'unit_entries.*.price' => 'required|numeric|min:0',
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
            $type = $validated['calculation_type'] ?? 'manual';
            $unitSettings = $this->normalizeUnitEntries($validated['unit_entries']);
            $calculation = $this->normalizeCalculationSettings($validated);
            $consumable->update(array_merge($validated, [
                'unit' => $unitSettings['base']['unit'],
                'stock' => $unitSettings['base']['stock'],
                'minimum_stock' => $unitSettings['base']['minimum_stock'],
                'price' => $unitSettings['base']['price'],
                'calculation_type' => $type,
                'calculation_divisor' => $type === 'wood_board_feet' ? 12 : ($type === 'dimensions' ? ($validated['calculation_divisor'] ?? null) : null),
                'calculation_output_unit' => match ($type) {
                    'wood_board_feet' => 'board feet', 'volume' => 'cubic meters', 'roofing_sheets' => 'sheets',
                    'area' => 'square meters', 'dimensions' => $validated['calculation_output_unit'] ?? null, default => null,
                },
                'calculation_fields' => $calculation['fields'],
                'calculation_defaults' => $calculation['defaults'],
                'is_customizable' => $calculation['fields'] !== [],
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
        $baseStock = (float) $base['stock'];
        $additional = collect(array_slice($entries, 1))->map(function (array $entry) use ($baseStock): array {
            $stock = (float) $entry['stock'];
            return [
                'code' => strtolower(trim((string) $entry['unit'])),
                'label' => trim((string) $entry['unit']),
                'price' => (float) $entry['price'],
                'stock_multiplier' => $stock > 0 && $baseStock > 0 ? $baseStock / $stock : 1,
                'is_bulk' => (bool) ($entry['is_bulk'] ?? false),
            ];
        })->all();

        return [
            'base' => [
                'unit' => strtolower(trim((string) $base['unit'])),
                'stock' => $baseStock,
                'minimum_stock' => (float) $base['minimum_stock'],
                'price' => (float) $base['price'],
            ],
            'additional' => $additional,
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
                'is_active' => true,
                'sort_order' => 0,
            ]);
        }
        $consumable->sellingUnits()->delete();
        $consumable->sellingUnits()->createMany($normalized->all());
    }
}
