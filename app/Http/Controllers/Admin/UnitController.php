<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UnitController extends Controller
{
    public function index()
    {
        $units = Unit::withCount('products')->orderBy('label')->get();
        return view('admin.settings.units.index', compact('units'));
    }

    public function create()
    {
        return view('admin.settings.units.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:50|unique:units,name',
            'label' => 'required|string|max:100',
            'is_active' => 'boolean',
        ]);
        $validated['is_active'] = $request->boolean('is_active', true);

        Unit::create($validated);

        return redirect()->route('admin.settings.units.index')
            ->with('success', 'Unit created successfully!');
    }

    public function edit(Unit $unit)
    {
        $unit->loadCount('products');
        return view('admin.settings.units.edit', compact('unit'));
    }

    public function update(Request $request, Unit $unit)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('units', 'name')->ignore($unit->id)],
            'label' => 'required|string|max:100',
            'is_active' => 'boolean',
        ]);
        $validated['is_active'] = $request->boolean('is_active');

        // products.unit stores the name, so a rename must carry its products along.
        DB::transaction(function () use ($unit, $validated) {
            if ($validated['name'] !== $unit->name) {
                Product::where('unit', $unit->name)->update(['unit' => $validated['name']]);
            }
            $unit->update($validated);
        });

        return redirect()->route('admin.settings.units.index')
            ->with('success', 'Unit updated successfully!');
    }

    public function destroy(Unit $unit)
    {
        $count = $unit->products()->count();
        if ($count > 0) {
            return back()->with('error', "Cannot delete \"{$unit->label}\": {$count} product(s) use it. Mark it inactive instead.");
        }

        $unit->delete();

        return redirect()->route('admin.settings.units.index')
            ->with('success', 'Unit deleted successfully!');
    }
}
