<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Local cache of the paid modules the license server says this install
     * has (see App\Support\Modules). Null = every module, which is also
     * what an install gets until its next check-in after this update and
     * when the license server is too old to send the list - so updating
     * never switches off a feature a store is already using.
     */
    public function up(): void
    {
        Schema::table('license', function (Blueprint $table) {
            $table->json('modules')->nullable()->after('remote_status');
            $table->string('plan', 100)->nullable()->after('modules');
        });
    }

    public function down(): void
    {
        Schema::table('license', function (Blueprint $table) {
            $table->dropColumn(['modules', 'plan']);
        });
    }
};
