<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per courier booking of a sale. A sale can be booked again
     * after a shipment is voided, so this is its own table rather than
     * columns on sales, and "courier" leaves room for TCS/PostEx/etc.
     */
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->string('courier', 30);
            $table->string('tracking_number', 50)->nullable()->index();
            $table->string('slip_url', 1000)->nullable();
            $table->string('status', 150)->nullable();
            $table->boolean('is_final')->default(false);
            $table->unsignedInteger('weight_grams');
            $table->unsignedSmallInteger('pieces')->default(1);
            $table->decimal('cod_amount', 15, 2)->default(0);
            $table->string('destination_city_id', 20)->nullable();
            $table->string('destination_city', 100)->nullable();
            $table->foreignId('booked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_tracked_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();

            $table->index(['courier', 'is_final', 'voided_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
