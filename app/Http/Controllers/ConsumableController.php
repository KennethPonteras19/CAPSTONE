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
        ]);

        Consumable::create([
            'name' => $validated['name'],

            'category' => $validated['category'] ?? null,

            'unit' => $validated['unit'],

            'stock' => $validated['stock'],

            'minimum_stock' => $validated['minimum_stock'],

            'price' => $validated['price'],

            'is_active' => true,
        ]);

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
        ]);

        DB::transaction(function () use ($id, $validated) {
            $consumable = Consumable::lockForUpdate()->findOrFail($id);
            $consumable->update($validated + ['category' => null]);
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
}
