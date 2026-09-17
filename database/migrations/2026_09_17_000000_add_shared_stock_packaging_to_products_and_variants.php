<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Bulk-repack mode: this product is bought/stocked only in its
            // own base unit (e.g. kg of loose coriander powder), and its
            // variants are packaging sizes (100g, 200g...) sold as portions
            // of that one shared stock pool rather than independently
            // stocked items. Off by default - existing has_variants
            // products (clothing Size/Color, phone Storage/Color) keep
            // today's independent per-variant stock untouched.
            $table->boolean('use_shared_stock')->default(false)->after('has_variants');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            // How many of the parent product's base unit one of this
            // variant equals (e.g. a 100g packet of a product whose base
            // unit is kg -> 0.1). Only meaningful when the parent product
            // has use_shared_stock = true; null otherwise.
            $table->decimal('conversion_factor', 10, 4)->nullable()->after('label');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn('conversion_factor');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('use_shared_stock');
        });
    }
};
