<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureLicensed;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\MetaConversionsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Settings > Ecommerce > Marketing as the storefront sees it: public tag
 * IDs in /appearance, the compare-at price in the catalog, and the
 * server-side Meta Purchase event sent when a storefront order is placed.
 */
class StorefrontMarketingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureLicensed::class);
    }

    private function product(array $attributes = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'hair-care'], ['name' => 'Hair Care']);

        return Product::create(array_merge([
            'code' => 'HW-OIL',
            'name' => 'Herbal Hair Oil',
            'slug' => 'herbal-hair-oil',
            'category_id' => $category->id,
            'unit' => 'pcs',
            'purchase_price' => 300,
            'sale_price' => 1499,
            'wholesale_price' => 1499,
            'current_stock' => 10,
            'is_active' => true,
            'is_retail' => true,
        ], $attributes));
    }

    private function configureMeta(): void
    {
        Setting::set('marketing_meta_pixel_id', '123456789012345');
        Setting::set('marketing_meta_capi_token', Crypt::encryptString('secret-token'));
        Setting::set('marketing_meta_test_event_code', 'TEST123');
    }

    private function placeOrder(array $extra = [])
    {
        $customer = Customer::create(['name' => 'Ali Khan', 'phone' => '0300-1234567', 'city' => 'Lahore', 'is_active' => true]);
        Sanctum::actingAs($customer);
        $product = $this->product();

        return $this->postJson('/api/v1/customer/orders', array_merge([
            'sale_date' => now()->toDateString(),
            'payment_term' => 'cash',
            'payment_method' => 'Cash on Delivery',
            'shipping_address' => ['name' => 'Ali Khan', 'phone' => '0300-1234567', 'city' => 'Lahore', 'address_1' => 'House 1'],
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ], $extra));
    }

    public function test_appearance_exposes_public_marketing_ids_but_never_the_capi_token(): void
    {
        $this->configureMeta();
        Setting::set('marketing_ga4_measurement_id', 'G-ABC1234');
        Setting::set('marketing_whatsapp_number', '923001234567');
        Setting::set('marketing_whatsapp_order_enabled', '1');

        $response = $this->getJson('/api/v1/customer/appearance')->assertOk();

        $response->assertJsonPath('data.marketing.meta_pixel_id', '123456789012345')
            ->assertJsonPath('data.marketing.ga4_measurement_id', 'G-ABC1234')
            ->assertJsonPath('data.marketing.whatsapp_number', '923001234567')
            ->assertJsonPath('data.marketing.whatsapp_order_enabled', true)
            ->assertJsonPath('data.marketing.currency', 'PKR');
        $this->assertStringNotContainsString('secret-token', $response->getContent());
        $this->assertStringNotContainsString('capi', $response->getContent());
    }

    public function test_marketing_is_off_by_default(): void
    {
        $this->getJson('/api/v1/customer/appearance')
            ->assertOk()
            ->assertJsonPath('data.marketing.meta_pixel_id', '')
            ->assertJsonPath('data.marketing.whatsapp_order_enabled', false);
    }

    public function test_catalog_sends_compare_at_price_only_when_above_the_sale_price(): void
    {
        $this->product(['compare_at_price' => 2000]);
        $this->product(['code' => 'HW-2', 'name' => 'Ubtan', 'slug' => 'ubtan', 'compare_at_price' => 1000]);

        $data = collect($this->getJson('/api/v1/customer/public/products')->assertOk()->json('data'))->keyBy('code');

        $this->assertEquals(2000, $data['HW-OIL']['compare_at_price']);
        $this->assertNull($data['HW-2']['compare_at_price']);
    }

    public function test_storefront_order_sends_a_deduplicated_purchase_to_meta(): void
    {
        $this->configureMeta();
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);

        $this->placeOrder([
            'tracking' => [
                'event_id' => 'evt-12345678',
                'event_source_url' => 'https://herbwish.com/checkout',
                'fbp' => 'fb.1.1700000000000.123456',
                'fbc' => 'not-a-valid-cookie',
            ],
        ])->assertCreated();

        Http::assertSent(function ($request) {
            $event = $request['data'][0];

            return str_starts_with($request->url(), 'https://graph.facebook.com/')
                && str_contains($request->url(), '/123456789012345/events')
                && $request['access_token'] === 'secret-token'
                && $request['test_event_code'] === 'TEST123'
                && $event['event_name'] === 'Purchase'
                && $event['event_id'] === 'evt-12345678'
                && $event['action_source'] === 'website'
                && $event['event_source_url'] === 'https://herbwish.com/checkout'
                && $event['custom_data']['currency'] === 'PKR'
                && (float) $event['custom_data']['value'] === 2998.0
                && $event['custom_data']['num_items'] === 2
                // 0300-1234567 hashed in international form, never in plain text
                && $event['user_data']['ph'] === [hash('sha256', '923001234567')]
                && $event['user_data']['fn'] === [hash('sha256', 'ali')]
                && $event['user_data']['fbp'] === 'fb.1.1700000000000.123456'
                && !isset($event['user_data']['fbc']);
        });
    }

    public function test_no_meta_call_without_a_token(): void
    {
        Setting::set('marketing_meta_pixel_id', '123456789012345');
        Http::fake();

        $this->placeOrder(['tracking' => ['event_id' => 'evt-12345678']])->assertCreated();

        Http::assertNothingSent();
    }

    public function test_a_meta_outage_does_not_affect_the_order(): void
    {
        $this->configureMeta();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid token']], 400)]);

        $this->placeOrder()->assertCreated();

        $this->assertDatabaseCount('sales', 1);
    }

    public function test_phone_normalisation(): void
    {
        $meta = new MetaConversionsService();

        $this->assertSame('923001234567', $meta->normalizePhone('0300-1234567'));
        $this->assertSame('923001234567', $meta->normalizePhone('+92 300 1234567'));
        $this->assertSame('923001234567', $meta->normalizePhone('00923001234567'));
        $this->assertSame('923001234567', $meta->normalizePhone('3001234567'));
        $this->assertNull($meta->normalizePhone(''));
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_marketing_tab_saves_settings_and_keeps_the_token_secret(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.settings.ecommerce.marketing'))->assertOk()->assertSee('Conversions API Access Token');

        $this->actingAs($admin)->post(route('admin.settings.ecommerce.marketing.update'), [
            'marketing_meta_pixel_id' => ' 123456789012345 ',
            'marketing_meta_capi_token' => 'secret-token',
            'marketing_ga4_measurement_id' => 'g-abc1234',
            'marketing_google_ads_id' => 'aw-1234567',
            'marketing_whatsapp_number' => '+92 300-1234567',
            'marketing_whatsapp_order_enabled' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('123456789012345', Setting::get('marketing_meta_pixel_id'));
        $this->assertSame('G-ABC1234', Setting::get('marketing_ga4_measurement_id'));
        $this->assertSame('AW-1234567', Setting::get('marketing_google_ads_id'));
        $this->assertSame('923001234567', Setting::get('marketing_whatsapp_number'));
        $this->assertSame('1', Setting::get('marketing_whatsapp_order_enabled'));
        $this->assertNotSame('secret-token', Setting::get('marketing_meta_capi_token'));
        $this->assertSame('secret-token', Crypt::decryptString(Setting::get('marketing_meta_capi_token')));

        // The token is never shown back, and a blank field keeps it.
        $this->actingAs($admin)->get(route('admin.settings.ecommerce.marketing'))->assertOk()->assertDontSee('secret-token');
        $this->actingAs($admin)->post(route('admin.settings.ecommerce.marketing.update'), [
            'marketing_meta_pixel_id' => '123456789012345',
        ])->assertSessionHasNoErrors();
        $this->assertSame('secret-token', Crypt::decryptString(Setting::get('marketing_meta_capi_token')));
        $this->assertSame('0', Setting::get('marketing_whatsapp_order_enabled'));

        $this->actingAs($admin)->post(route('admin.settings.ecommerce.marketing.update'), [
            'remove_meta_capi_token' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('', Setting::get('marketing_meta_capi_token'));
    }

    public function test_admin_marketing_tab_rejects_malformed_ids(): void
    {
        $this->actingAs($this->admin())->post(route('admin.settings.ecommerce.marketing.update'), [
            'marketing_meta_pixel_id' => 'abc',
            'marketing_ga4_measurement_id' => 'UA-12345',
            'marketing_whatsapp_number' => '123',
        ])->assertSessionHasErrors(['marketing_meta_pixel_id', 'marketing_ga4_measurement_id', 'marketing_whatsapp_number']);
    }

    public function test_admin_product_forms_show_compare_at_price(): void
    {
        $admin = $this->admin();
        $product = $this->product();

        $this->actingAs($admin)->get(route('admin.products.create'))->assertOk()->assertSee('Compare-at Price');
        $this->actingAs($admin)->get(route('admin.products.edit', $product))->assertOk()->assertSee('Compare-at Price');
    }

    public function test_storefront_options_default_on_and_can_be_changed(): void
    {
        $this->getJson('/api/v1/customer/appearance')->assertOk()
            ->assertJsonPath('data.storefront_options.buy_now_enabled', true)
            ->assertJsonPath('data.storefront_options.city_suggestions_enabled', true)
            ->assertJsonPath('data.storefront_options.checkout_notes', [
                'Pay cash when your parcel arrives',
                'We call or WhatsApp you to confirm before dispatch',
            ]);

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.settings.ecommerce.store'))->assertOk()->assertSee('Storefront Options');
        $this->get(route('admin.settings.ecommerce.marketing'))->assertOk()->assertDontSee('Storefront Options');

        $this->actingAs($admin)->post(route('admin.settings.ecommerce.store.update'), [
            'storefront_buy_now_enabled' => '0',
            'storefront_city_suggestions_enabled' => '0',
            'storefront_checkout_notes' => "  Free delivery over Rs 2,000 \r\n\r\nEasy 7-day returns",
        ])->assertSessionHasNoErrors();

        $this->getJson('/api/v1/customer/appearance')
            ->assertJsonPath('data.storefront_options.buy_now_enabled', false)
            ->assertJsonPath('data.storefront_options.city_suggestions_enabled', false)
            ->assertJsonPath('data.storefront_options.checkout_notes', ['Free delivery over Rs 2,000', 'Easy 7-day returns']);

        // Empty notes hide them (not a fallback to the defaults); fields left
        // out of a request are not touched.
        $this->post(route('admin.settings.ecommerce.store.update'), ['storefront_checkout_notes' => ''])->assertSessionHasNoErrors();
        $this->getJson('/api/v1/customer/appearance')
            ->assertJsonPath('data.storefront_options.checkout_notes', [])
            ->assertJsonPath('data.storefront_options.buy_now_enabled', false);

        $this->post(route('admin.settings.ecommerce.store.update'), [
            'storefront_checkout_notes' => implode("\n", array_fill(0, 6, 'line')),
        ])->assertSessionHasErrors('storefront_checkout_notes');
    }
}
