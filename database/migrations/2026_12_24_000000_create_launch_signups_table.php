<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Visitors who leave a number on the storefront's "coming soon" page. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('launch_signups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->nullable();
            $table->string('phone', 30)->unique();
            $table->string('city', 100)->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('launch_signups');
    }
};
