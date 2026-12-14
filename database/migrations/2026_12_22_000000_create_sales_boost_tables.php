<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Storefront sales features (Settings > Ecommerce > Reviews / Offers /
 * Landing Pages): product page sections, pack offers, reviews, coupons
 * and ad landing pages.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Product page sections - each one is hidden on the storefront
            // while blank.
            $table->text('benefits')->nullable()->after('short_description');
            $table->text('ingredients')->nullable()->after('benefits');
            $table->text('how_to_use')->nullable()->after('ingredients');
            $table->text('precautions')->nullable()->after('how_to_use');
            $table->text('urdu_description')->nullable()->after('precautions');
            $table->json('faqs')->nullable()->after('urdu_description');
            // [{qty, price, label}] - "3 bottles (3-month course) Rs 3900".
            $table->json('pack_offers')->nullable()->after('faqs');
        });

        Schema::table('sales', function (Blueprint $table) {
            // How the order's discount was made up (coupon, prepaid).
            $table->json('discount_details')->nullable()->after('coupon_code');
            $table->index('coupon_code');
        });

        Schema::create('product_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100);
            $table->string('city', 100)->nullable();
            $table->unsignedTinyInteger('rating');
            $table->text('body')->nullable();
            $table->string('status', 20)->default('pending')->index();
            // The reviewer has a non-cancelled order containing the product.
            $table->boolean('is_verified_buyer')->default(false);
            // customer = written on the storefront; admin = typed in by the
            // store from a message the customer sent.
            $table->string('source', 20)->default('customer');
            $table->text('admin_reply')->nullable();
            $table->timestamps();
            $table->index(['product_id', 'status']);
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('description')->nullable();
            $table->string('type', 20)->default('percent'); // percent | fixed
            $table->decimal('value', 12, 2)->default(0);
            $table->decimal('min_subtotal', 12, 2)->nullable();
            $table->decimal('max_discount', 12, 2)->nullable();
            $table->boolean('free_shipping')->default(false);
            $table->unsignedInteger('usage_limit')->nullable();
            $table->boolean('once_per_customer')->default(false);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('landing_pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('title');
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('headline');
            $table->string('subheadline', 500)->nullable();
            $table->string('hero_image')->nullable();
            $table->string('offer_text')->nullable();
            $table->text('benefits')->nullable();
            $table->text('body')->nullable();
            $table->string('cta_text', 60)->nullable();
            $table->boolean('show_reviews')->default(true);
            $table->boolean('show_faqs')->default(true);
            $table->boolean('show_whatsapp')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_pages');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('product_reviews');

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['coupon_code']);
            $table->dropColumn('discount_details');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['benefits', 'ingredients', 'how_to_use', 'precautions', 'urdu_description', 'faqs', 'pack_offers']);
        });
    }
};
