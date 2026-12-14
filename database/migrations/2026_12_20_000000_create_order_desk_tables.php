<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Online Order Desk: call/WhatsApp confirmation of storefront orders,
     * fake-order protection (phone history + blocklist) and repeat-order
     * reminders for products sold as a course.
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            // Normalised phone (92XXXXXXXXXX) used to link a customer's
            // orders, history and blocklist regardless of how it was typed.
            $table->string('contact_phone', 20)->nullable()->after('shipping_address')->index();
            $table->string('confirmation_status', 20)->nullable()->after('contact_phone')->index();
            $table->unsignedTinyInteger('confirmation_attempts')->default(0)->after('confirmation_status');
            $table->timestamp('follow_up_at')->nullable()->after('confirmation_attempts');
        });

        Schema::create('order_contact_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('outcome', 20);
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('blocked_phones', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->unique();
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            // How many days one unit lasts (e.g. a 30-day course); drives
            // repeat-order reminders. Null = no reminders for this product.
            $table->unsignedSmallInteger('course_days')->nullable()->after('compare_at_price');
        });

        Schema::create('reorder_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->date('due_on')->index();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->unique(['sale_id', 'product_id']);
        });

        // Backfill contact_phone for existing orders.
        DB::table('sales')
            ->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')
            ->select('sales.id', 'sales.shipping_address', 'customers.phone')
            ->orderBy('sales.id')
            ->chunk(500, function ($rows) {
                foreach ($rows as $row) {
                    $address = json_decode((string) $row->shipping_address, true) ?: [];
                    $phone = Phone::normalize($address['phone'] ?? null) ?? Phone::normalize($row->phone);
                    if ($phone) {
                        DB::table('sales')->where('id', $row->id)->update(['contact_phone' => $phone]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('reorder_reminders');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('course_days'));
        Schema::dropIfExists('blocked_phones');
        Schema::dropIfExists('order_contact_logs');
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['contact_phone']);
            $table->dropIndex(['confirmation_status']);
            $table->dropColumn(['contact_phone', 'confirmation_status', 'confirmation_attempts', 'follow_up_at']);
        });
    }
};
