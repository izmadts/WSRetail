<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // The "was" price a storefront shows struck through next to
            // sale_price (e.g. Rs 2,000 -> Rs 1,499). Display only: orders
            // are always priced from sale_price. Null = no discount shown.
            $table->decimal('compare_at_price', 15, 2)->nullable()->after('sale_price');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('compare_at_price');
        });
    }
};
