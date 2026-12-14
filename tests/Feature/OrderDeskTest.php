<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureLicensed;
use App\Models\BlockedPhone;
use App\Models\Category;
use App\Models\Customer;
use App\Models\OrderContactLog;
use App\Models\Product;
use App\Models\ReorderReminder;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ReorderReminderService;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sprint 3: Online Order Desk, fake-order protection, repeat reminders. */
class OrderDeskTest extends TestCase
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
        return User::factory()->create(['role' => 'admin', 'name' => 'Sana']);
    }

    private function product(array $attributes = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'hair-care'], ['name' => 'Hair Care']);

        return Product::create(array_merge([
            'code' => 'HW-OIL', 'name' => 'Herbal Hair Oil', 'slug' => 'herbal-hair-oil', 'category_id' => $category->id,
            'unit' => 'pcs', 'purchase_price' => 300, 'sale_price' => 1499, 'wholesale_price' => 1499,
            'current_stock' => 50, 'is_active' => true, 'is_retail' => true,
        ], $attributes));
    }

    private function placeOrder(string $phone = '0300-1234567', ?Product $product = null)
    {
        $customer = Customer::firstOrCreate(['phone' => $phone], ['name' => 'Ali Khan', 'is_active' => true]);
        Sanctum::actingAs($customer);
        $product ??= Product::first() ?? $this->product();

        return $this->postJson('/api/v1/customer/orders', [
            'sale_date' => now()->toDateString(),
            'payment_term' => 'cash',
            'payment_method' => 'Cash on Delivery',
            'shipping_address' => ['name' => 'Ali Khan', 'phone' => $phone, 'city' => 'Multan', 'address_1' => 'House 1'],
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ]);
    }

    public function test_phone_normalisation(): void
    {
        $this->assertSame('923001234567', Phone::normalize('0300-1234567'));
        $this->assertSame('923001234567', Phone::normalize('+92 300 1234567'));
        $this->assertSame('923001234567', Phone::normalize('00923001234567'));
        $this->assertSame('923001234567', Phone::normalize('3001234567'));
        $this->assertSame('447700900123', Phone::normalize('+44 7700 900123'));
        $this->assertNull(Phone::normalize('12'));
        $this->assertNull(Phone::normalize(null));
        $this->assertSame('https://wa.me/923001234567?text=Hi%20there', Phone::whatsappLink('0300 1234567', 'Hi there'));
    }

    public function test_online_order_lands_on_the_desk_with_phone_and_whatsapp_message(): void
    {
        Setting::set('app_name', 'HerbWish');
        Setting::set('orders_confirm_message', 'Salam {name}! {store} order {invoice}: {items}. Total {total}');
        $this->placeOrder()->assertCreated();

        $sale = Sale::first();
        $this->assertSame('923001234567', $sale->contact_phone);
        $this->assertSame('new', $sale->confirmation_status);

        $response = $this->actingAs($this->admin())->get(route('admin.sales.order-desk'))->assertOk();
        $response
            ->assertSee($sale->invoice_no)
            ->assertSee('New customer')
            ->assertSee('+923001234567');

        $expected = 'https://wa.me/923001234567?text=' . rawurlencode("Salam Ali Khan! HerbWish order {$sale->invoice_no}: 2 x Herbal Hair Oil. Total Rs. 2,998");
        $response->assertSee(e($expected), false);
    }

    public function test_contact_outcomes_move_orders_to_follow_up_and_are_logged(): void
    {
        $this->placeOrder();
        $sale = Sale::first();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.sales.contact', $sale), ['outcome' => 'no_answer'])->assertSessionHas('success');
        $this->post(route('admin.sales.contact', $sale), ['outcome' => 'no_answer'])->assertSessionHas('success');
        $sale->refresh();
        $this->assertSame('no_answer', $sale->confirmation_status);
        $this->assertSame(2, $sale->confirmation_attempts);
        $this->assertTrue($sale->follow_up_at->isFuture());

        $this->get(route('admin.sales.order-desk')); // consumes the flash message (it names the invoice)
        $this->get(route('admin.sales.order-desk'))->assertDontSee($sale->invoice_no);
        $this->get(route('admin.sales.order-desk', ['tab' => 'follow-up']))->assertSee($sale->invoice_no)->assertSee('2 calls unanswered');

        $when = now()->addDays(2)->startOfMinute();
        $this->post(route('admin.sales.contact', $sale), ['outcome' => 'call_back', 'follow_up_at' => $when->format('Y-m-d\TH:i'), 'note' => 'After 6pm'])->assertSessionHas('success');
        $this->assertTrue($sale->fresh()->follow_up_at->equalTo($when));

        $this->post(route('admin.sales.contact', $sale), ['outcome' => 'note', 'note' => 'Asked for a discount'])->assertSessionHas('success');
        $this->assertSame(['no_answer', 'no_answer', 'call_back', 'note'], OrderContactLog::orderBy('id')->pluck('outcome')->all());
        $this->assertSame($admin->id, OrderContactLog::first()->user_id);

        $this->get(route('admin.sales.show', $sale))->assertOk()->assertSee('Order Confirmation')->assertSee('After 6pm')->assertSee('Asked for a discount');
    }

    public function test_confirm_and_cancel_are_logged(): void
    {
        $this->placeOrder();
        $this->placeOrder('03111111111');
        [$a, $b] = Sale::orderBy('id')->get();
        $admin = $this->admin();

        $this->seed(\Database\Seeders\AccountSeeder::class); // confirming posts to the ledger
        $this->actingAs($admin)->post(route('admin.sales.confirm', $a), ['note' => 'Customer said yes'])->assertSessionHas('success');
        $this->post(route('admin.sales.reject', $b))->assertSessionHas('success');

        $a->refresh();
        $this->assertSame('confirmed', $a->status);
        $this->assertSame('confirmed', $a->confirmation_status);
        $this->assertSame('Customer said yes', OrderContactLog::where('sale_id', $a->id)->value('note'));
        $this->assertSame('cancelled', $b->fresh()->confirmation_status);
        $this->assertSame('cancelled', OrderContactLog::where('sale_id', $b->id)->value('outcome'));
    }

    public function test_mark_fake_cancels_blocks_and_flags_the_next_order(): void
    {
        $this->placeOrder();
        $sale = Sale::first();

        $this->actingAs($this->admin())->post(route('admin.sales.mark-fake', $sale), ['block_phone' => '1', 'note' => 'Number off'])->assertSessionHas('success');
        $sale->refresh();
        $this->assertSame('cancelled', $sale->status);
        $this->assertSame('fake', $sale->confirmation_status);
        $this->assertTrue(BlockedPhone::isBlocked('+92 300 1234567'));

        // Default: blocked numbers are refused at checkout.
        $this->placeOrder()->assertStatus(422)->assertJsonPath('message', 'We could not place this order online. Please contact the store to order.');
        $this->assertSame(1, Sale::count());

        // "Flag" lets it through, marked high risk.
        Setting::set('orders_blocked_action', 'flag');
        $this->placeOrder()->assertCreated();
        $this->actingAs(User::first())->get(route('admin.sales.order-desk'))
            ->assertSee('High risk')->assertSee('Blocked number')->assertSee('1 fake before');
    }

    public function test_daily_limit_per_phone_flags_or_rejects(): void
    {
        Setting::set('orders_max_per_phone_per_day', '2');
        $this->placeOrder()->assertCreated();
        $this->placeOrder()->assertCreated();
        $this->placeOrder()->assertCreated(); // flag (default)

        $this->actingAs($this->admin())->get(route('admin.sales.order-desk'))->assertSee('3 orders in 24h');

        Setting::set('orders_limit_action', 'reject');
        $this->placeOrder()->assertStatus(422);
        // A different number is unaffected.
        $this->placeOrder('03219876543')->assertCreated();
    }

    public function test_courier_history_shows_returns_and_deliveries(): void
    {
        $this->placeOrder();
        $first = Sale::first();
        $first->forceFill(['status' => 'confirmed'])->saveQuietly();
        Shipment::create(['sale_id' => $first->id, 'courier' => 'leopards', 'tracking_number' => 'LE1', 'weight_grams' => 1, 'status' => 'Delivered', 'is_final' => true]);

        $this->placeOrder();
        $this->actingAs($this->admin())->get(route('admin.sales.order-desk'))->assertSee('Trusted')->assertSee('1 delivered');

        Shipment::first()->update(['status' => 'Returned to shipper']);
        $this->get(route('admin.sales.order-desk'))->assertSee('1 returned')->assertSee('Check');
    }

    public function test_reorder_reminders_fall_due_and_close_on_reorder(): void
    {
        Setting::set('orders_reorder_lead_days', '5');
        $product = $this->product(['course_days' => 30]);
        $this->placeOrder('0300-1234567', $product);
        $sale = Sale::first();
        $sale->forceFill(['status' => 'confirmed', 'sale_date' => now()->subDays(56)->toDateString()])->saveQuietly();

        $this->assertSame(1, app(ReorderReminderService::class)->sync());
        $this->assertSame(0, app(ReorderReminderService::class)->sync()); // idempotent
        $reminder = ReorderReminder::first();
        // 2 units x 30 days - 5 days lead = 55 days after the sale.
        $this->assertSame(now()->subDays(1)->toDateString(), $reminder->due_on->toDateString());

        Setting::set('orders_reorder_message', 'Salam {name}, {product} khatam?');
        $this->actingAs($this->admin())->get(route('admin.sales.order-desk', ['tab' => 'reminders']))->assertOk()
            ->assertSee('Herbal Hair Oil')
            ->assertSee(e('https://wa.me/923001234567?text=' . rawurlencode('Salam Ali Khan, Herbal Hair Oil khatam?')), false);

        // Reordering closes it.
        $this->placeOrder('0300-1234567', $product);
        app(ReorderReminderService::class)->sync();
        $this->assertSame('reordered', $reminder->fresh()->status);
    }

    public function test_reminder_can_be_marked_done(): void
    {
        $product = $this->product(['course_days' => 10]);
        $this->placeOrder('0300-1234567', $product);
        Sale::first()->forceFill(['status' => 'confirmed', 'sale_date' => now()->subDays(30)->toDateString()])->saveQuietly();
        app(ReorderReminderService::class)->sync();
        $reminder = ReorderReminder::first();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.sales.order-desk.reminder', $reminder), ['status' => 'contacted'])->assertSessionHas('success');
        $reminder->refresh();
        $this->assertSame('contacted', $reminder->status);
        $this->assertSame($admin->id, $reminder->handled_by);
    }

    public function test_reminders_can_be_switched_off(): void
    {
        Setting::set('orders_reorder_enabled', '0');
        $product = $this->product(['course_days' => 30]);
        $this->placeOrder('0300-1234567', $product);
        Sale::first()->forceFill(['status' => 'confirmed'])->saveQuietly();

        $this->assertSame(0, app(ReorderReminderService::class)->sync());
        $this->assertSame(0, ReorderReminder::count());
    }

    public function test_orders_settings_tab_saves_and_manages_the_blocklist(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.settings.ecommerce.orders'))->assertOk()
            ->assertSee('Fake Order Protection')->assertSee('Repeat Order Reminders');

        $this->post(route('admin.settings.ecommerce.orders.update'), [
            'orders_confirm_message' => 'Salam {name}',
            'orders_reorder_message' => 'Refill {product}?',
            'orders_max_per_phone_per_day' => 5,
            'orders_limit_action' => 'reject',
            'orders_blocked_action' => 'flag',
            'orders_reorder_enabled' => '0',
            'orders_reorder_lead_days' => 3,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Salam {name}', Setting::get('orders_confirm_message'));
        $this->assertSame('5', Setting::get('orders_max_per_phone_per_day'));
        $this->assertSame('0', Setting::get('orders_reorder_enabled'));

        $this->post(route('admin.settings.ecommerce.orders.update'), ['orders_limit_action' => 'nuke'])->assertSessionHasErrors(['orders_limit_action', 'orders_confirm_message']);

        $this->post(route('admin.settings.ecommerce.orders.block'), ['phone' => '+92 321 0000000', 'reason' => 'Prank'])->assertSessionHas('success');
        $blocked = BlockedPhone::first();
        $this->assertSame('923210000000', $blocked->phone);
        $this->get(route('admin.settings.ecommerce.orders'))->assertSee('923210000000')->assertSee('Prank');

        $this->post(route('admin.settings.ecommerce.orders.block'), ['phone' => 'abc'])->assertSessionHasErrors('phone');

        $this->delete(route('admin.settings.ecommerce.orders.unblock', $blocked))->assertSessionHas('success');
        $this->assertSame(0, BlockedPhone::count());
    }

    public function test_product_form_saves_course_length(): void
    {
        $product = $this->product();
        $this->actingAs($this->admin())->get(route('admin.products.edit', $product))->assertOk()->assertSee('Course Length (days)');
        $this->get(route('admin.products.create'))->assertOk()->assertSee('Course Length (days)');
    }

    public function test_settings_and_desk_are_linked_in_admin(): void
    {
        $this->actingAs($this->admin())->get(route('admin.settings.ecommerce.store'))->assertOk()->assertSee(route('admin.settings.ecommerce.orders'));
        $this->get(route('admin.sales.index'))->assertOk()->assertSee('Online Order Desk');
    }
}
