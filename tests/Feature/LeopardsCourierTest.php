<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureLicensed;
use App\Models\Customer;
use App\Models\Integration;
use App\Models\Sale;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Leopards Courier: connect, book from an order, track, void. */
class LeopardsCourierTest extends TestCase
{
    use RefreshDatabase;

    private const CITIES = ['status' => 1, 'error' => 0, 'city_list' => [
        ['id' => 789, 'name' => 'Lahore'],
        ['id' => 475, 'name' => 'Multan'],
    ]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureLicensed::class);
        // A not-yet-installed checkout falls back to the file cache (see
        // AppServiceProvider); keep the cached city list out of other tests.
        config(['cache.default' => 'array']);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function connect(bool $test = false): void
    {
        Integration::updateOrCreate(['platform' => 'leopards'], [
            'status' => 'connected',
            'credentials' => ['api_key' => 'KEY12345', 'api_password' => 'secret-pass', 'test_mode' => $test, 'origin_city' => 'self', 'default_weight_grams' => 400],
        ]);
    }

    private function sale(string $status = 'confirmed', ?Customer $customer = null): Sale
    {
        $customer ??= Customer::create(['name' => 'Ali Khan', 'phone' => '03001234567', 'is_active' => true]);

        return Sale::create([
            'customer_id' => $customer->id,
            'sale_date' => now()->toDateString(),
            'status' => $status,
            'sub_total' => 2500,
            'shipping_cost' => 200,
            'shipping_address' => ['name' => 'Ali Khan', 'address_1' => 'House 1, Street 2', 'city' => 'lahore', 'phone' => '03001234567'],
        ]);
    }

    public function test_connect_checks_credentials_and_stores_them_encrypted(): void
    {
        Http::fake(['merchantapi.leopardscourier.com/api/getAllCities/*' => Http::response(self::CITIES)]);

        $this->actingAs($this->admin())->post(route('admin.settings.ecommerce.shipping.leopards.connect'), [
            'api_key' => 'KEY12345', 'api_password' => 'secret-pass', 'origin_city' => 'self', 'shipper_name' => 'HerbWish',
        ])->assertSessionHas('success');

        $row = Integration::where('platform', 'leopards')->first();
        $this->assertSame('connected', $row->status);
        $this->assertSame('secret-pass', $row->credentials['api_password']);
        $this->assertStringNotContainsString('secret-pass', $row->getRawOriginal('credentials'));

        // The page never echoes the key or password back.
        $this->get(route('admin.settings.ecommerce.shipping'))->assertOk()->assertSee('Leopards Courier')->assertDontSee('secret-pass')->assertDontSee('KEY12345')->assertSee('2345');

        // Re-saving with blank key/password keeps them.
        $this->post(route('admin.settings.ecommerce.shipping.leopards.connect'), ['origin_city' => '475'])->assertSessionHas('success');
        $row->refresh();
        $this->assertSame('KEY12345', $row->credentials['api_key']);
        $this->assertSame('475', $row->credentials['origin_city']);
    }

    public function test_connect_reports_a_leopards_error(): void
    {
        Http::fake(['*' => Http::response(['status' => 0, 'error' => 'Invalid API Key'])]);

        $this->actingAs($this->admin())->post(route('admin.settings.ecommerce.shipping.leopards.connect'), [
            'api_key' => 'WRONGKEY1', 'api_password' => 'x',
        ])->assertSessionHas('error', 'Could not connect to Leopards: Leopards: Invalid API Key');

        $this->assertSame('error', Integration::where('platform', 'leopards')->value('status'));
    }

    public function test_test_mode_uses_the_staging_server(): void
    {
        $this->connect(test: true);
        Http::fake(['merchantapistaging.leopardscourier.com/*' => Http::response(self::CITIES)]);

        $this->actingAs($this->admin())->get(route('admin.sales.show', $this->sale()))->assertOk()->assertSee('TEST MODE');
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://merchantapistaging.leopardscourier.com/api/getAllCities/format/json/'));
    }

    public function test_order_page_prefills_and_books_a_cod_parcel(): void
    {
        $this->connect();
        Http::fake([
            'merchantapi.leopardscourier.com/api/getAllCities/*' => Http::response(self::CITIES),
            'merchantapi.leopardscourier.com/api/bookPacket/*' => Http::response(['status' => 1, 'error' => 0, 'track_number' => 'LE7512345678', 'slip_link' => 'https://merchantapi.leopardscourier.com/slip/LE7512345678']),
        ]);
        $admin = $this->admin();
        $sale = $this->sale();

        $this->actingAs($admin)->get(route('admin.sales.show', $sale))->assertOk()
            ->assertSee('Book with Leopards')
            ->assertSee('<option value="789" selected', false)   // "lahore" matched
            ->assertSee('value="2700"', false)                    // COD = due amount
            ->assertSee('value="400"', false);                    // default weight

        $this->post(route('admin.sales.shipments.store', $sale), [
            'destination_city_id' => '789', 'weight_grams' => 400, 'pieces' => 1, 'cod_amount' => 2700,
            'consignee_name' => 'Ali Khan', 'consignee_phone' => '03001234567', 'consignee_address' => 'House 1, Street 2, Lahore',
            'special_instructions' => 'Call before delivery',
        ])->assertSessionHas('success');

        Http::assertSent(function (Request $r) use ($sale) {
            return str_contains($r->url(), '/api/bookPacket/format/json/')
                && $r->method() === 'POST'
                && $r['api_key'] === 'KEY12345'
                && $r['booked_packet_collect_amount'] == 2700
                && $r['destination_city'] === '789'
                && $r['origin_city'] === 'self'
                && $r['shipment_name_eng'] === 'self'
                && $r['booked_packet_order_id'] === $sale->invoice_no;
        });

        $shipment = $sale->shipments()->first();
        $this->assertSame('LE7512345678', $shipment->tracking_number);
        $this->assertSame('Lahore', $shipment->destination_city);

        $this->get(route('admin.sales.show', $sale))->assertSee('LE7512345678')->assertSee('Print slip')->assertDontSee('Book with Leopards');
    }

    public function test_booking_is_refused_for_drafts_duplicates_and_leopards_errors(): void
    {
        $this->connect();
        Http::fake([
            '*/getAllCities/*' => Http::response(self::CITIES),
            '*/bookPacket/*' => Http::response(['status' => 0, 'error' => ['Destination city is not serviceable']]),
        ]);
        $admin = $this->admin();
        $payload = ['destination_city_id' => '789', 'weight_grams' => 400, 'pieces' => 1, 'cod_amount' => 100,
            'consignee_name' => 'A', 'consignee_phone' => '0300', 'consignee_address' => 'X'];

        $draft = $this->sale('draft');
        $this->actingAs($admin)->post(route('admin.sales.shipments.store', $draft), $payload)->assertSessionHas('error', 'Confirm the order before booking a courier.');

        $sale = $this->sale();
        $this->post(route('admin.sales.shipments.store', $sale), $payload)->assertSessionHas('error', 'Leopards: Destination city is not serviceable');
        $this->assertSame(0, Shipment::count());

        Shipment::create(['sale_id' => $sale->id, 'courier' => 'leopards', 'tracking_number' => 'LE1', 'weight_grams' => 1]);
        $this->post(route('admin.sales.shipments.store', $sale), $payload)->assertSessionHas('error');
        $this->assertSame(1, Shipment::count());

        // COD can't exceed the order total.
        $this->post(route('admin.sales.shipments.store', $this->sale()), ['cod_amount' => 99999] + $payload)->assertSessionHasErrors('cod_amount');
    }

    public function test_tracking_updates_status_and_stops_when_delivered(): void
    {
        $this->connect();
        Http::fake(['*/trackBookedPacket/*' => Http::response(['status' => 1, 'packet_list' => [
            ['track_number' => 'LE1', 'booked_packet_status' => 'Delivered'],
            ['track_number' => 'LE2', 'booked_packet_status' => 'Assigned to Courier'],
        ]])]);

        $a = Shipment::create(['sale_id' => $this->sale()->id, 'courier' => 'leopards', 'tracking_number' => 'LE1', 'weight_grams' => 1, 'status' => 'Booked']);
        $b = Shipment::create(['sale_id' => $this->sale()->id, 'courier' => 'leopards', 'tracking_number' => 'LE2', 'weight_grams' => 1, 'status' => 'Booked']);
        $voided = Shipment::create(['sale_id' => $this->sale()->id, 'courier' => 'leopards', 'tracking_number' => 'LE3', 'weight_grams' => 1, 'voided_at' => now()]);

        $this->artisan('couriers:track')->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r['track_numbers'] === 'LE1,LE2');
        $this->assertTrue($a->fresh()->is_final);
        $this->assertSame('Delivered', $a->fresh()->status);
        $this->assertFalse($b->fresh()->is_final);
        $this->assertSame('Assigned to Courier', $b->fresh()->status);
        $this->assertNull($voided->fresh()->last_tracked_at);

        // Delivered ones aren't asked about again.
        Http::fake(['*' => Http::response(['status' => 1, 'packet_list' => []])]);
        $this->artisan('couriers:track')->assertSuccessful();
        Http::assertSent(fn (Request $r) => $r['track_numbers'] === 'LE2');
    }

    public function test_final_status_detection(): void
    {
        $this->assertTrue(Shipment::statusIsFinal('Delivered'));
        $this->assertTrue(Shipment::statusIsFinal('Returned to shipper'));
        $this->assertFalse(Shipment::statusIsFinal('Undelivered'));
        $this->assertFalse(Shipment::statusIsFinal('Being Return'));
        $this->assertFalse(Shipment::statusIsFinal('Pickup Request not Send'));
        $this->assertFalse(Shipment::statusIsFinal(null));
    }

    public function test_void_allows_booking_again_and_customer_sees_tracking(): void
    {
        $customer = Customer::create(['name' => 'Sara', 'phone' => '03111111111', 'is_active' => true]);
        $sale = $this->sale('confirmed', $customer);
        $old = Shipment::create(['sale_id' => $sale->id, 'courier' => 'leopards', 'tracking_number' => 'LEOLD', 'weight_grams' => 1]);

        $this->actingAs($this->admin())->post(route('admin.sales.shipments.void', $old))->assertSessionHas('success');
        $this->assertNotNull($old->fresh()->voided_at);

        Shipment::create(['sale_id' => $sale->id, 'courier' => 'leopards', 'tracking_number' => 'LENEW', 'weight_grams' => 1, 'status' => 'In Transit']);

        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/customer/orders/{$sale->id}")->assertOk()
            ->assertJsonPath('data.shipment.tracking_number', 'LENEW')
            ->assertJsonPath('data.shipment.status', 'In Transit')
            ->assertJsonMissingPath('data.shipment.cod_amount');
    }

    public function test_no_courier_panel_without_connection(): void
    {
        Http::fake();
        $this->actingAs($this->admin())->get(route('admin.sales.show', $this->sale()))->assertOk()->assertDontSee('Book with Leopards');
        Http::assertNothingSent();
    }
}
