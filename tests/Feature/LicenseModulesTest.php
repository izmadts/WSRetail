<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureLicensed;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Integration;
use App\Models\LandingPage;
use App\Models\License;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\Couriers\LeopardsClient;
use App\Services\LicenseService;
use App\Services\MetaConversionsService;
use App\Support\Modules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Paid modules unlocked per license by the license server (App\Support\Modules). */
class LicenseModulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureLicensed::class);
        config(['cache.default' => 'array']);
        Modules::flush();
    }

    protected function tearDown(): void
    {
        Modules::flush();
        parent::tearDown();
    }

    private function license(?array $modules, ?string $plan = null): void
    {
        License::current()->update(['modules' => $modules, 'plan' => $plan]);
        Modules::flush();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function product(array $attributes = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'hair-care'], ['name' => 'Hair Care']);

        return Product::create(array_merge([
            'code' => 'P-OIL', 'name' => 'Hair Oil', 'slug' => 'hair-oil', 'category_id' => $category->id,
            'unit' => 'pcs', 'purchase_price' => 300, 'sale_price' => 1500, 'wholesale_price' => 1500,
            'current_stock' => 50, 'is_active' => true, 'is_retail' => true,
        ], $attributes));
    }

    private function order(array $items, array $extra = [])
    {
        Sanctum::actingAs(Customer::firstOrCreate(['phone' => '03001234567'], ['name' => 'Ali Khan', 'city' => 'Multan', 'is_active' => true]));

        return $this->postJson('/api/v1/customer/orders', array_merge([
            'sale_date' => now()->toDateString(),
            'payment_term' => 'cash',
            'payment_method' => 'Cash on Delivery',
            'shipping_address' => ['name' => 'Ali Khan', 'phone' => '03001234567', 'city' => 'Multan', 'address_1' => 'House 1'],
            'items' => $items,
        ], $extra));
    }

    public function test_no_module_list_means_every_module_is_on(): void
    {
        $this->license(null);

        foreach (array_keys(Modules::CATALOG) as $key) {
            $this->assertTrue(Modules::enabled($key), $key);
        }
        $this->actingAs($this->admin())->get(route('admin.settings.ecommerce.marketing'))->assertOk();
        $this->get(route('admin.sales.order-desk'))->assertOk();
    }

    public function test_admin_pages_of_unlicensed_modules_show_an_upgrade_notice(): void
    {
        $this->license(['marketing'], 'Growth');
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.settings.ecommerce.marketing'))->assertOk();

        $this->get(route('admin.sales.order-desk'))->assertForbidden()
            ->assertSee('Online Order Desk')->assertSee('not included in your WSRetail license');
        $this->get(route('admin.settings.ecommerce.offers'))->assertForbidden()->assertSee('Offers &amp; coupons', false);
        $this->get(route('admin.settings.ecommerce.landing-pages'))->assertForbidden();

        // A form post is refused before anything is saved.
        $this->from(route('admin.settings.ecommerce.reviews'))
            ->post(route('admin.settings.ecommerce.reviews.settings'), ['reviews_enabled' => 0])
            ->assertRedirect(route('admin.settings.ecommerce.reviews'))
            ->assertSessionHas('error');
        $this->assertNull(Setting::where('key', 'reviews_enabled')->first());

        // The sidebar hides the desk, the shipping tab explains the courier lock.
        $this->get(route('admin.settings.ecommerce.marketing'))->assertDontSee(route('admin.sales.order-desk'));
        $this->get(route('admin.settings.ecommerce.shipping'))->assertOk()
            ->assertSee('Courier integration')->assertDontSee('Save & Test Connection', false);

        License::current()->update(['license_key' => 'WSR-TEST', 'activation_token' => 'token', 'remote_status' => 'active']);
        $this->get(route('admin.license.index'))->assertOk()->assertSee('Growth plan');
    }

    public function test_storefront_api_drops_unlicensed_features(): void
    {
        Setting::set('marketing_meta_pixel_id', '123456789012345');
        Setting::set('marketing_whatsapp_number', '923001234567');
        $product = $this->product([
            'compare_at_price' => 2000,
            'pack_offers' => [['qty' => 3, 'price' => 3900, 'label' => 'Course']],
        ]);
        LandingPage::create(['slug' => 'winter', 'title' => 'Winter', 'product_id' => $product->id, 'headline' => 'Hi', 'is_active' => true]);

        // Licensed: everything shows.
        $this->license(null);
        $this->getJson('/api/v1/customer/appearance')->assertJsonPath('data.marketing.meta_pixel_id', '123456789012345');
        $item = collect($this->getJson('/api/v1/customer/public/products')->json('data'))->firstWhere('id', $product->id);
        $this->assertEquals(2000, $item['compare_at_price']);
        $this->assertCount(1, $item['pack_offers']);
        $this->getJson('/api/v1/customer/public/landing-pages/winter')->assertOk();

        // Basic plan: none of it.
        $this->license([]);
        $this->getJson('/api/v1/customer/appearance')
            ->assertJsonPath('data.marketing.meta_pixel_id', '')
            ->assertJsonPath('data.marketing.whatsapp_number', '')
            ->assertJsonPath('data.sales.reviews_enabled', false)
            ->assertJsonPath('data.sales.coupons_enabled', false);
        $item = collect($this->getJson('/api/v1/customer/public/products')->json('data'))->firstWhere('id', $product->id);
        $this->assertNull($item['compare_at_price']);
        $this->assertSame([], $item['pack_offers']);
        $this->getJson('/api/v1/customer/public/landing-pages/winter')->assertNotFound();
    }

    public function test_checkout_ignores_unlicensed_offers(): void
    {
        $product = $this->product(['pack_offers' => [['qty' => 3, 'price' => 3900, 'label' => 'Course']]]);
        Coupon::create(['code' => 'SAVE10', 'type' => 'percent', 'value' => 10, 'is_active' => true]);

        $this->license(['offers']);
        $this->order([['product_id' => $product->id, 'quantity' => 3]], ['coupon_code' => 'SAVE10'])->assertCreated();
        $this->assertEquals(3900, \App\Models\Sale::latest('id')->first()->sub_total);

        // Without the module: normal price, and the coupon is not accepted.
        $this->license([]);
        $this->order([['product_id' => $product->id, 'quantity' => 3]], ['coupon_code' => 'SAVE10'])
            ->assertStatus(422)->assertJsonPath('message', 'This coupon code is not valid.');
        $this->order([['product_id' => $product->id, 'quantity' => 3]])->assertCreated();
        $this->assertEquals(4500, \App\Models\Sale::latest('id')->first()->sub_total);
    }

    public function test_courier_and_meta_clients_stand_down_without_their_modules(): void
    {
        Integration::create(['platform' => 'leopards', 'status' => 'connected', 'credentials' => ['api_key' => 'KEY12345', 'api_password' => 'x']]);
        Setting::set('marketing_meta_pixel_id', '123456789012345');
        Setting::set('marketing_meta_capi_token', Crypt::encryptString('secret-token'));

        $this->license(null);
        $this->assertNotNull(LeopardsClient::connected());
        $this->assertTrue(app(MetaConversionsService::class)->isConfigured());

        $this->license(['reviews']);
        $this->assertNull(LeopardsClient::connected());
        $this->assertFalse(app(MetaConversionsService::class)->isConfigured());
    }

    public function test_check_in_stores_the_modules_from_the_license_server(): void
    {
        config(['services.license_server.url' => 'https://lic.test']);
        License::current()->update(['license_key' => 'WSR-TEST', 'activation_token' => str_repeat('a', 64), 'domain' => 'shop.test']);

        Http::fake(['lic.test/api/v1/validate' => Http::sequence()
            ->push(['success' => true, 'data' => ['status' => 'active', 'expires_at' => null, 'modules' => ['marketing', 'courier'], 'plan' => 'Custom']])
            ->push(['success' => true, 'data' => ['status' => 'active', 'expires_at' => null, 'modules' => null, 'plan' => 'Full']])
            // An older license server that doesn't know about modules.
            ->push(['success' => true, 'data' => ['status' => 'active', 'expires_at' => null]])
            ->push(['success' => false, 'message' => 'This license is suspended.', 'data' => ['status' => 'suspended']], 403),
        ]);

        app(LicenseService::class)->validate();
        $this->assertSame(['marketing', 'courier'], License::current()->modules);
        $this->assertSame('Custom', License::current()->plan);
        $this->assertTrue(Modules::enabled('courier'));
        $this->assertFalse(Modules::enabled('order_desk'));

        app(LicenseService::class)->validate();
        $this->assertNull(License::current()->modules);
        $this->assertTrue(Modules::enabled('order_desk'));

        app(LicenseService::class)->validate();
        $this->assertNull(License::current()->modules);

        // A failed check-in doesn't touch the module list.
        License::current()->update(['modules' => ['reviews']]);
        app(LicenseService::class)->validate();
        $this->assertSame(['reviews'], License::current()->fresh()->modules);
    }
}
