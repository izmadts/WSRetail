<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureLicensed;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\LandingPage;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 2: product page sections, pack offers, reviews, coupons, prepaid discount, upsell, landing pages. */
class SalesBoostTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureLicensed::class);
        config(['cache.default' => 'array']);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function product(array $attributes = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'hair-care'], ['name' => 'Hair Care']);

        return Product::create(array_merge([
            'code' => 'HW-OIL', 'name' => 'Herbal Hair Oil', 'slug' => 'herbal-hair-oil', 'category_id' => $category->id,
            'unit' => 'pcs', 'purchase_price' => 300, 'sale_price' => 1500, 'wholesale_price' => 1500,
            'current_stock' => 50, 'is_active' => true, 'is_retail' => true,
        ], $attributes));
    }

    private function customer(string $phone = '03001234567'): Customer
    {
        $customer = Customer::firstOrCreate(['phone' => $phone], ['name' => 'Ali Khan', 'city' => 'Multan', 'is_active' => true]);
        Sanctum::actingAs($customer);

        return $customer;
    }

    private function order(array $items, array $extra = [], string $phone = '03001234567')
    {
        $this->customer($phone);

        return $this->postJson('/api/v1/customer/orders', array_merge([
            'sale_date' => now()->toDateString(),
            'payment_term' => 'cash',
            'payment_method' => 'Cash on Delivery',
            'shipping_address' => ['name' => 'Ali Khan', 'phone' => $phone, 'city' => 'Multan', 'address_1' => 'House 1'],
            'items' => $items,
        ], $extra));
    }

    public function test_product_form_saves_page_sections_and_pack_offers(): void
    {
        \App\Models\Unit::create(['name' => 'pcs', 'label' => 'Pieces', 'is_active' => true]);
        $product = $this->product();
        $this->actingAs($this->admin())->put(route('admin.products.update', $product), [
            'code' => $product->code, 'name' => $product->name, 'category_id' => $product->category_id,
            'unit' => 'pcs', 'purchase_price' => 300, 'sale_price' => 1500, 'is_retail' => 1, 'is_active' => 1,
            'benefits' => "Less hair fall\n\nStronger roots",
            'ingredients' => 'Amla, Bhringraj',
            'urdu_description' => 'قدرتی تیل',
            'faqs' => [['q' => 'How long?', 'a' => '30 days'], ['q' => '', 'a' => '']],
            'pack_offers' => [['qty' => 3, 'price' => 3900, 'label' => '3-month course'], ['qty' => '', 'price' => '']],
        ])->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame([['q' => 'How long?', 'a' => '30 days']], $product->faqs);
        $this->assertSame([['qty' => 3, 'price' => 3900, 'label' => '3-month course']], $product->pack_offers);

        $item = collect($this->getJson('/api/v1/customer/public/products')->assertOk()->json('data'))->firstWhere('id', $product->id);
        $this->assertSame(['Less hair fall', 'Stronger roots'], $item['benefits']);
        $this->assertSame('قدرتی تیل', $item['urdu_description']);
        $this->assertSame(3, $item['pack_offers'][0]['qty']);
        $this->assertSame(['average' => null, 'count' => 0], $item['rating']);
    }

    public function test_pack_offer_prices_the_order(): void
    {
        $product = $this->product(['pack_offers' => [['qty' => 3, 'price' => 3900, 'label' => null], ['qty' => 2, 'price' => 3200, 'label' => null]]]);

        // 2 units: no pack is cheaper per unit than 1600? 3200/2 = 1600 > 1500, so ignored.
        $this->order([['product_id' => $product->id, 'quantity' => 2]])->assertCreated();
        $this->assertEquals(3000, Sale::latest('id')->first()->sub_total);

        $this->order([['product_id' => $product->id, 'quantity' => 4]])->assertCreated();
        $sale = Sale::latest('id')->first();
        $this->assertEquals(5200, $sale->sub_total); // 4 x 1300
        $this->assertEquals(1300, $sale->items->first()->unit_price);
    }

    public function test_coupon_and_prepaid_discounts(): void
    {
        $product = $this->product();
        Coupon::create(['code' => 'HERB10', 'type' => 'percent', 'value' => 10, 'max_discount' => 250, 'is_active' => true, 'once_per_customer' => true]);
        $bank = PaymentMethod::create(['code' => 'bank', 'name' => 'Bank Transfer', 'is_enabled' => true]);
        Setting::set('offers_prepaid_percent', '5');
        Setting::set('offers_prepaid_methods', json_encode([$bank->id]));
        Setting::set('shipping_flat_rate', '200');

        // Quote (public): 2 x 1500 = 3000, coupon capped at 250, prepaid 5% of 2750 = 138 (rounded).
        $quote = $this->postJson('/api/v1/customer/public/checkout/quote', [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'coupon_code' => ' herb10 ', 'payment_method' => 'Bank Transfer',
        ])->assertOk()->json('data');
        $this->assertEquals(3000, $quote['sub_total']);
        $this->assertEquals(388, $quote['discount']);
        $this->assertEquals(200, $quote['shipping']);
        $this->assertEquals(2812, $quote['total']);
        $this->assertNull($quote['coupon_error']);
        $this->getJson('/api/v1/customer/public/payment-methods')->assertOk()->assertJsonPath('data.0.name', 'Bank Transfer');

        $bad = $this->postJson('/api/v1/customer/public/checkout/quote', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]], 'coupon_code' => 'NOPE',
        ])->assertOk()->json('data');
        $this->assertSame('This coupon code is not valid.', $bad['coupon_error']);
        $this->assertEquals(0, $bad['discount']);

        $this->order([['product_id' => $product->id, 'quantity' => 2]], ['coupon_code' => 'herb10', 'payment_method' => 'Bank Transfer'])->assertCreated();
        $sale = Sale::latest('id')->first();
        $this->assertSame('HERB10', $sale->coupon_code);
        $this->assertEquals(388, $sale->discount);
        $this->assertEquals(2812, $sale->total_amount);
        $this->assertSame('coupon HERB10, prepaid 5%', $sale->discountSourceLabel());

        // Once per phone: the same number can't use it again...
        $this->order([['product_id' => $product->id, 'quantity' => 1]], ['coupon_code' => 'HERB10'])
            ->assertStatus(422)->assertJsonPath('message', 'You have already used this coupon code.');
        // ...until that order is cancelled.
        $sale->update(['status' => 'cancelled']);
        $this->order([['product_id' => $product->id, 'quantity' => 1]], ['coupon_code' => 'HERB10'])->assertCreated();
    }

    public function test_coupon_limits_and_free_shipping(): void
    {
        $product = $this->product();
        Setting::set('shipping_flat_rate', '200');
        Coupon::create(['code' => 'FREESHIP', 'type' => 'fixed', 'value' => 0, 'free_shipping' => true, 'min_subtotal' => 2000, 'usage_limit' => 1, 'is_active' => true]);
        Coupon::create(['code' => 'OLD', 'type' => 'fixed', 'value' => 100, 'ends_on' => now()->subDay(), 'is_active' => true]);

        $this->order([['product_id' => $product->id, 'quantity' => 1]], ['coupon_code' => 'FREESHIP'])
            ->assertStatus(422)->assertJsonPath('message', 'This coupon needs an order of at least Rs. 2,000.');
        $this->order([['product_id' => $product->id, 'quantity' => 1]], ['coupon_code' => 'OLD'])
            ->assertStatus(422)->assertJsonPath('message', 'This coupon code has expired.');

        $this->order([['product_id' => $product->id, 'quantity' => 2]], ['coupon_code' => 'FREESHIP'])->assertCreated();
        $this->assertEquals(0, Sale::latest('id')->first()->shipping_cost);

        $this->order([['product_id' => $product->id, 'quantity' => 2]], ['coupon_code' => 'FREESHIP'], '03111111111')
            ->assertStatus(422)->assertJsonPath('message', 'This coupon code has been fully used.');
    }

    public function test_checkout_upsell_uses_special_price_for_one_unit(): void
    {
        $main = $this->product();
        $soap = $this->product(['code' => 'HW-SOAP', 'name' => 'Neem Soap', 'slug' => 'neem-soap', 'sale_price' => 500]);
        Setting::set('offers_upsell_enabled', '1');
        Setting::set('offers_upsell_product_id', (string) $soap->id);
        Setting::set('offers_upsell_price', '299');

        $sales = $this->getJson('/api/v1/customer/appearance')->assertOk()->json('data.sales');
        $this->assertEquals(299, $sales['upsell']['price']);
        $this->assertEquals(500, $sales['upsell']['regular_price']);

        $this->order([
            ['product_id' => $main->id, 'quantity' => 1],
            ['product_id' => $soap->id, 'quantity' => 3, 'upsell' => true],
        ])->assertCreated();
        $sale = Sale::latest('id')->first();
        $this->assertEquals(1799, $sale->sub_total);
        $this->assertEquals(1, $sale->items->firstWhere('product_id', $soap->id)->quantity);

        // Repeating the upsell line doesn't buy more units at the offer
        // price: only the first gets 299, the second is priced normally.
        $this->order([
            ['product_id' => $soap->id, 'quantity' => 1, 'upsell' => true],
            ['product_id' => $soap->id, 'quantity' => 1, 'upsell' => true],
        ])->assertCreated();
        $this->assertEquals(799, Sale::latest('id')->first()->sub_total);

        // Turned off: the flag is ignored and the normal price applies.
        Setting::set('offers_upsell_enabled', '0');
        $this->order([['product_id' => $soap->id, 'quantity' => 1, 'upsell' => true]])->assertCreated();
        $this->assertEquals(500, Sale::latest('id')->first()->sub_total);
    }

    public function test_reviews_flow(): void
    {
        $product = $this->product();
        Setting::set('reviews_buyers_only', '1');

        $this->customer();
        $this->postJson("/api/v1/customer/products/{$product->id}/reviews", ['rating' => 5, 'body' => 'Great'])
            ->assertStatus(422)->assertJsonPath('message', 'Only customers who have ordered this product can review it.');

        $this->order([['product_id' => $product->id, 'quantity' => 1]])->assertCreated();
        $this->postJson("/api/v1/customer/products/{$product->id}/reviews", ['rating' => 5, 'body' => 'Great'])
            ->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->postJson("/api/v1/customer/products/{$product->id}/reviews", ['rating' => 4])->assertStatus(422);

        $review = ProductReview::first();
        $this->assertTrue($review->is_verified_buyer);
        $this->assertSame('Multan', $review->city);

        // Hidden until published.
        $this->getJson("/api/v1/customer/public/products/{$product->id}/reviews")->assertOk()->assertJsonPath('data.summary.count', 0);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.settings.ecommerce.reviews'))->assertOk()->assertSee('Great');
        $this->actingAs($admin)->put(route('admin.settings.ecommerce.reviews.update', $review), ['status' => 'approved'])->assertRedirect();
        $this->actingAs($admin)->post(route('admin.settings.ecommerce.reviews.store'), [
            'product_id' => $product->id, 'name' => 'Sara', 'rating' => 4, 'body' => 'Sent on WhatsApp',
        ])->assertRedirect();

        $data = $this->getJson("/api/v1/customer/public/products/{$product->id}/reviews")->assertOk()->json('data');
        $this->assertSame(2, $data['summary']['count']);
        $this->assertEquals(4.5, $data['summary']['average']);

        $item = collect($this->getJson('/api/v1/customer/public/products')->json('data'))->firstWhere('id', $product->id);
        $this->assertEquals(['average' => 4.5, 'count' => 2], $item['rating']);
    }

    public function test_admin_offers_page_and_coupon_crud(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.settings.ecommerce.offers'))->assertOk()->assertSee('Coupon Codes');

        $this->actingAs($admin)->post(route('admin.settings.ecommerce.offers.coupons.store'), [
            'code' => 'eid 20', 'type' => 'percent', 'value' => 20, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $coupon = Coupon::where('code', 'EID20')->firstOrFail();
        $this->assertTrue($coupon->is_active);

        $this->actingAs($admin)->post(route('admin.settings.ecommerce.offers.coupons.store'), [
            'code' => 'EID20', 'type' => 'percent', 'value' => 150,
        ])->assertSessionHasErrors(['code', 'value']);

        $this->actingAs($admin)->put(route('admin.settings.ecommerce.offers.coupons.update', $coupon), [
            'code' => 'EID20', 'type' => 'fixed', 'value' => 300,
        ])->assertSessionHasNoErrors();
        $this->assertFalse($coupon->fresh()->is_active);
        $this->actingAs($admin)->get(route('admin.settings.ecommerce.offers'))->assertSee('EID20');

        $soap = $this->product();
        $this->actingAs($admin)->post(route('admin.settings.ecommerce.offers.settings'), [
            'offers_prepaid_percent' => 5, 'offers_upsell_enabled' => 1, 'offers_upsell_product_id' => $soap->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame('5', Setting::get('offers_prepaid_percent'));
        $this->assertSame((string) $soap->id, Setting::get('offers_upsell_product_id'));

        $this->actingAs($admin)->delete(route('admin.settings.ecommerce.offers.coupons.destroy', $coupon))->assertRedirect();
        $this->assertSame(0, Coupon::count());
    }

    public function test_landing_page_admin_and_api(): void
    {
        $product = $this->product(['faqs' => [['q' => 'Safe?', 'a' => 'Yes']]]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.settings.ecommerce.landing-pages.create'))->assertOk();
        $this->actingAs($admin)->post(route('admin.settings.ecommerce.landing-pages.store'), [
            'title' => 'Hair Oil Winter', 'product_id' => $product->id, 'headline' => 'Stop hair fall',
            'benefits' => "Natural\nNo chemicals", 'is_active' => 1, 'show_faqs' => 1,
        ])->assertRedirect(route('admin.settings.ecommerce.landing-pages'));

        $page = LandingPage::first();
        $this->assertSame('hair-oil-winter', $page->slug);
        $this->actingAs($admin)->get(route('admin.settings.ecommerce.landing-pages'))->assertOk()->assertSee('/lp/hair-oil-winter');

        $data = $this->getJson('/api/v1/customer/public/landing-pages/hair-oil-winter')->assertOk()->json('data');
        $this->assertSame('Stop hair fall', $data['headline']);
        $this->assertSame(['Natural', 'No chemicals'], $data['benefits']);
        $this->assertSame('Order now', $data['cta_text']);
        $this->assertSame($product->id, $data['product']['id']);
        $this->assertSame('Safe?', $data['product']['faqs'][0]['q']);

        $page->update(['is_active' => false]);
        $this->getJson('/api/v1/customer/public/landing-pages/hair-oil-winter')->assertNotFound();
    }

    public function test_product_forms_and_sale_page_render(): void
    {
        $admin = $this->admin();
        $product = $this->product(['faqs' => [['q' => 'Dose?', 'a' => 'Twice daily']], 'pack_offers' => [['qty' => 3, 'price' => 3900, 'label' => 'Course']]]);
        $this->actingAs($admin)->get(route('admin.products.create'))->assertOk()->assertSee('Online Store Page');
        $this->actingAs($admin)->get(route('admin.products.edit', $product))->assertOk()->assertSee('Twice daily', false);

        Coupon::create(['code' => 'HERB10', 'type' => 'fixed', 'value' => 100, 'is_active' => true]);
        $this->order([['product_id' => $product->id, 'quantity' => 1]], ['coupon_code' => 'HERB10'])->assertCreated();
        $this->actingAs($admin)->get(route('admin.sales.show', Sale::first()))->assertOk()->assertSee('Discount (coupon HERB10)');
    }
}
