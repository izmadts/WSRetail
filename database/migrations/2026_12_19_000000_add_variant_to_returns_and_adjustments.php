<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales returns, purchase returns and stock adjustments only knew the
 * product, so a variant (size/colour) line moved the PARENT product's
 * stock instead of the variant's. This adds the variant to each.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['sales_return_items', 'purchase_return_items', 'stock_adjustments'] as $table) {
            if (!Schema::hasColumn($table, 'product_variant_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->foreignId('product_variant_id')->nullable()->after('product_id')
                        ->constrained('product_variants')->nullOnDelete();
                });
            }
        }

        // Existing rows are deliberately NOT backfilled: those returns put
        // their stock back on the parent product, so deleting one later must
        // take it from the parent again. Leaving the column null keeps that.
    }

    public function down(): void
    {
        foreach (['sales_return_items', 'purchase_return_items', 'stock_adjustments'] as $table) {
            if (Schema::hasColumn($table, 'product_variant_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropConstrainedForeignId('product_variant_id');
                });
            }
        }
    }
};
