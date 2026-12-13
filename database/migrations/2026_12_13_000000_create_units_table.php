<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Product units become admin-managed (Settings > Units) instead of a list
 * hardcoded in the product forms. products.unit keeps storing the unit's
 * short `name` (e.g. "kg"), so existing products need no data change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();   // value stored in products.unit
            $table->string('label', 100);            // shown in dropdowns
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // The list the product forms had hardcoded until now.
        $defaults = [
            'kg' => 'Kilogram (kg)',
            'gram' => 'Gram (g)',
            'liter' => 'Liter (L)',
            'ml' => 'Milliliter (ml)',
            'piece' => 'Piece (pc)',
            'box' => 'Box',
            'packet' => 'Packet',
            'bundle' => 'Bundle',
        ];

        // Plus any unit already on a product (e.g. from an import), so every
        // existing product's unit is in the list.
        $inUse = DB::table('products')->whereNotNull('unit')->where('unit', '!=', '')
            ->distinct()->pluck('unit');
        foreach ($inUse as $unit) {
            $exists = collect(array_keys($defaults))->contains(fn ($k) => strcasecmp($k, $unit) === 0);
            if (!$exists) {
                $defaults[$unit] = ucfirst($unit);
            }
        }

        $now = now();
        DB::table('units')->insert(collect($defaults)->map(fn ($label, $name) => [
            'name' => $name, 'label' => $label, 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ])->values()->all());
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
