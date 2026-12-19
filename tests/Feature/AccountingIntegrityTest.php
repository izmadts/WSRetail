<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureLicensed;
use App\Models\Account;
use App\Models\Category;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Models\Setting;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AccountReconciliationService;
use Database\Seeders\AccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Stock + ledger effects of sales, online orders, returns, purchases and
 * adjustments - the cases found broken in the December 2026 audit.
 */
class AccountingIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Customer $customer;
    private Supplier $supplier;
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureLicensed::class);
        config(['cache.default' => 'array']);
        $this->seed(AccountSeeder::class);

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
        $this->category = Category::create(['name' => 'Cat', 'slug' => 'cat']);
        $this->customer = Customer::create(['name' => 'Buyer', 'phone' => '03000000001', 'is_active' => true]);
        $this->supplier = Supplier::create(['name' => 'Supplier', 'phone' => '03000000002']);
    }

    // ---------------------------------------------------------------- helpers

    private function bal(string $code): float
    {
        $id = Account::where('code', $code)->value('id');
        $dr = JournalEntry::where('account_id', $id)->where('type', 'debit')->sum('amount');
        $cr = JournalEntry::where('account_id', $id)->where('type', 'credit')->sum('amount');

        return round($dr - $cr, 2);
    }

    private function assertBalanced(): void
    {
        $this->assertEquals(
            round(JournalEntry::where('type', 'debit')->sum('amount'), 2),
            round(JournalEntry::where('type', 'credit')->sum('amount'), 2),
            'Trial balance is out'
        );
    }

    private function product(string $code, float $cost, float $price, float $stock = 0, array $extra = []): Product
    {
        return Product::create($extra + [
            'code' => $code, 'name' => "Item {$code}", 'category_id' => $this->category->id, 'unit' => 'pcs',
            'purchase_price' => $cost, 'sale_price' => $price, 'current_stock' => $stock,
            'is_active' => true, 'is_retail' => true,
        ]);
    }

    private function variantProduct(float $variantStock = 5): array
    {
        $parent = $this->product('V' . uniqid(), 0, 0, 0, ['has_variants' => true]);
        $variant = ProductVariant::create(['product_id' => $parent->id, 'sku' => 'S' . uniqid(), 'label' => 'Small',
            'purchase_price' => 50, 'sale_price' => 80, 'current_stock' => $variantStock, 'is_active' => true]);

        return [$parent, $variant];
    }

    private function sale(array $items, string $term = 'cash', ?float $received = null): Sale
    {
        $total = collect($items)->sum(fn ($i) => $i['quantity'] * $i['unit_price']);
        $this->post(route('admin.sales.store'), [
            'customer_id' => $this->customer->id, 'sale_date' => now()->toDateString(), 'payment_term' => $term,
            'status' => 'confirmed', 'sub_total' => $total, 'items' => $items,
            'amount_received' => $term === 'cash' ? ($received ?? $total) : 0, 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        return Sale::latest('id')->first();
    }

    private function onlineOrder(Product $product, float $qty): Sale
    {
        Sanctum::actingAs($this->customer);
        $this->postJson('/api/v1/customer/orders', [
            'sale_date' => now()->toDateString(), 'payment_term' => 'cash', 'payment_method' => 'Cash on Delivery',
            'shipping_address' => ['name' => 'Buyer', 'phone' => '03000000001', 'city' => 'Multan', 'address_1' => 'H1'],
            'items' => [['product_id' => $product->id, 'quantity' => $qty]],
        ])->assertSuccessful();
        $this->actingAs($this->admin);

        return Sale::latest('id')->first();
    }

    private function scanCategories(): array
    {
        return collect(app(AccountReconciliationService::class)->scan()['issues'])
            ->map(fn ($i) => $i['category'] . ':' . $i['reference_type'])->all();
    }

    // ------------------------------------------------------------------ sales

    public function test_counter_cash_sale_ends_in_cash_with_nothing_receivable(): void
    {
        $p = $this->product('P1', 100, 150, 10);
        $sale = $this->sale([['product_id' => $p->id, 'quantity' => 2, 'unit_price' => 150]]);

        $this->assertSame('paid', $sale->fresh()->status);
        $this->assertEquals(300, $this->bal('1010'));
        $this->assertEquals(0, $this->bal('1040'));
        $this->assertEquals(-300, $this->bal('4010'));
        $this->assertEquals(200, $this->bal('5010'));
        $this->assertBalanced();
        $this->assertNotContains('cash_posting_gap:sale', $this->scanCategories());
    }

    public function test_confirmed_cod_order_is_receivable_until_the_money_arrives(): void
    {
        $p = $this->product('P1', 100, 150, 10);
        $order = $this->onlineOrder($p, 1);

        $this->post(route('admin.sales.confirm', $order))->assertSessionHas('success');
        $total = (float) $order->fresh()->total_amount;
        $this->assertEquals(0, $this->bal('1010'), 'Unpaid COD order must not touch Cash');
        $this->assertEquals($total, $this->bal('1040'));
        $this->assertEquals($total, round((float) $this->customer->fresh()->balance, 2), 'Customer balance agrees with Receivable');

        $this->post(route('admin.sales.add-payment', $order), ['amount' => $total, 'payment_date' => now()->toDateString(), 'payment_method' => 'cash'])
            ->assertSessionHas('success');
        $this->assertEquals($total, $this->bal('1010'));
        $this->assertEquals(0, $this->bal('1040'));
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertBalanced();
        $this->assertNotContains('cash_posting_gap:sale', $this->scanCategories());
    }

    public function test_backorder_can_be_confirmed_only_when_backorders_are_on(): void
    {
        $p = $this->product('Z1', 10, 20, 0);
        Setting::set('storefront_allow_backorders', '1');
        $order = $this->onlineOrder($p, 2);

        Setting::set('storefront_allow_backorders', '0');
        $this->post(route('admin.sales.confirm', $order))->assertSessionHas('error');
        $this->assertSame('draft', $order->fresh()->status);

        Setting::set('storefront_allow_backorders', '1');
        $this->post(route('admin.sales.confirm', $order))->assertSessionHas('success');
        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertEquals(-2, (float) $p->fresh()->current_stock);
        $this->assertBalanced();
    }

    public function test_sale_with_a_payment_cannot_be_deleted(): void
    {
        $p = $this->product('P1', 100, 150, 10);
        $sale = $this->sale([['product_id' => $p->id, 'quantity' => 2, 'unit_price' => 150]], 'credit');
        $this->post(route('admin.sales.add-payment', $sale), ['amount' => 100, 'payment_date' => now()->toDateString(), 'payment_method' => 'cash']);

        $this->delete(route('admin.sales.destroy', $sale))->assertSessionHas('error');
        $this->assertNotNull(Sale::find($sale->id));
        $this->assertEquals(100, $this->bal('1010'));
    }

    public function test_sale_store_rejects_a_variant_of_another_product(): void
    {
        $p = $this->product('P1', 100, 150, 10);
        [, $variant] = $this->variantProduct();

        $this->post(route('admin.sales.store'), [
            'customer_id' => $this->customer->id, 'sale_date' => now()->toDateString(), 'payment_term' => 'credit',
            'status' => 'confirmed', 'sub_total' => 150,
            'items' => [['product_id' => $p->id, 'product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 150]],
        ])->assertSessionHasErrors('items.0.product_variant_id');
        $this->assertSame(0, Sale::count());
    }

    // ---------------------------------------------------------- sales returns

    public function test_sales_return_rejects_overpricing_and_items_from_another_sale(): void
    {
        $p = $this->product('P1', 100, 150, 10);
        $a = $this->sale([['product_id' => $p->id, 'quantity' => 2, 'unit_price' => 150]]);
        $b = $this->sale([['product_id' => $p->id, 'quantity' => 1, 'unit_price' => 150]]);

        $base = ['sale_id' => $a->id, 'return_date' => now()->toDateString(), 'refund_method' => 'cash'];
        $this->post(route('admin.sales-returns.store'), $base + ['items' => [[
            'sale_item_id' => $a->items->first()->id, 'product_id' => $p->id, 'quantity' => 1, 'unit_price' => 999, 'total_price' => 999,
        ]]])->assertSessionHasErrors('items');
        $this->post(route('admin.sales-returns.store'), $base + ['items' => [[
            'sale_item_id' => $b->items->first()->id, 'product_id' => $p->id, 'quantity' => 1, 'unit_price' => 150, 'total_price' => 150,
        ]]])->assertSessionHasErrors('items');

        $this->assertSame(0, SalesReturn::count());
        $this->assertEquals(450, $this->bal('1010'));
    }

    public function test_cash_refund_cannot_exceed_what_was_paid_and_credit_return_reduces_due(): void
    {
        $p = $this->product('P1', 100, 150, 10);
        $sale = $this->sale([['product_id' => $p->id, 'quantity' => 2, 'unit_price' => 150]], 'credit');
        $line = ['sale_item_id' => $sale->items->first()->id, 'product_id' => $p->id, 'quantity' => 1, 'unit_price' => 150, 'total_price' => 150];

        $this->post(route('admin.sales-returns.store'), [
            'sale_id' => $sale->id, 'return_date' => now()->toDateString(), 'refund_method' => 'cash', 'items' => [$line],
        ])->assertSessionHasErrors('refund_method');

        $this->post(route('admin.sales-returns.store'), [
            'sale_id' => $sale->id, 'return_date' => now()->toDateString(), 'refund_method' => 'credit', 'items' => [$line],
        ])->assertSessionHasNoErrors();

        $sale->refresh();
        $this->assertEquals(150, (float) $sale->due_amount);
        $this->assertEquals(150, $this->bal('1040'));
        $this->assertEquals(150, round((float) $this->customer->fresh()->balance, 2));
        $this->assertEquals(9, (float) $p->fresh()->current_stock);
        $this->assertBalanced();
    }

    public function test_cash_refund_on_a_paid_sale_leaves_customer_balance_at_zero(): void
    {
        $p = $this->product('P1', 100, 150, 10);
        $sale = $this->sale([['product_id' => $p->id, 'quantity' => 2, 'unit_price' => 150]]);

        $this->post(route('admin.sales-returns.store'), [
            'sale_id' => $sale->id, 'return_date' => now()->toDateString(), 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $sale->items->first()->id, 'product_id' => $p->id, 'quantity' => 1, 'unit_price' => 150, 'total_price' => 150]],
        ])->assertSessionHasNoErrors();

        $this->assertEquals(150, $this->bal('1010'));
        $this->assertEquals(0, round((float) $this->customer->fresh()->balance, 2));
        $this->assertEquals(0, (float) $sale->fresh()->due_amount);
    }

    public function test_variant_sales_return_goes_back_to_the_variant(): void
    {
        [$parent, $variant] = $this->variantProduct(5);
        $sale = $this->sale([['product_id' => $parent->id, 'product_variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 80]]);
        $this->assertEquals(3, (float) $variant->fresh()->current_stock);

        $this->post(route('admin.sales-returns.store'), [
            'sale_id' => $sale->id, 'return_date' => now()->toDateString(), 'refund_method' => 'cash',
            'items' => [['sale_item_id' => $sale->items->first()->id, 'product_id' => $parent->id, 'quantity' => 1, 'unit_price' => 80, 'total_price' => 80]],
        ])->assertSessionHasNoErrors();

        $this->assertEquals(4, (float) $variant->fresh()->current_stock);
        $this->assertEquals(0, (float) $parent->fresh()->current_stock);
        $this->assertEquals(-50, $this->bal('1030'), 'Two sold at cost 50, one came back');

        $this->delete(route('admin.sales-returns.destroy', SalesReturn::first()))->assertSessionHas('success');
        $this->assertEquals(3, (float) $variant->fresh()->current_stock);
        $this->assertBalanced();
    }

    // ------------------------------------------------- purchases and returns

    public function test_purchase_updates_cost_and_delete_restores_it(): void
    {
        $p = $this->product('P1', 50, 80, 0);
        $buy = fn (float $price) => $this->post(route('admin.purchases.store'), [
            'supplier_id' => $this->supplier->id, 'purchase_date' => now()->toDateString(), 'payment_term' => 'credit',
            'status' => 'received', 'discount_type' => 'fixed', 'sub_total' => 10 * $price,
            'items' => [['product_id' => $p->id, 'quantity' => 10, 'unit_price' => $price]],
        ])->assertSessionHasNoErrors();

        $buy(55);
        $this->assertEquals(55, (float) $p->fresh()->purchase_price);
        $buy(60);
        $this->assertEquals(60, (float) $p->fresh()->purchase_price);

        $this->delete(route('admin.purchases.destroy', Purchase::latest('id')->first()));
        $this->assertEquals(55, (float) $p->fresh()->purchase_price);
        $this->assertBalanced();
    }

    public function test_variant_purchase_return_takes_stock_from_the_variant(): void
    {
        [$parent, $variant] = $this->variantProduct(0);
        $this->post(route('admin.purchases.store'), [
            'supplier_id' => $this->supplier->id, 'purchase_date' => now()->toDateString(), 'payment_term' => 'credit',
            'status' => 'received', 'discount_type' => 'fixed', 'sub_total' => 600,
            'items' => [['product_id' => $parent->id, 'product_variant_id' => $variant->id, 'quantity' => 10, 'unit_price' => 60]],
        ])->assertSessionHasNoErrors();
        $purchase = Purchase::latest('id')->first();
        $this->assertEquals(60, (float) $variant->fresh()->purchase_price);

        $this->post(route('admin.purchase-returns.store'), [
            'purchase_id' => $purchase->id, 'return_date' => now()->toDateString(), 'refund_method' => 'credit',
            'items' => [['purchase_item_id' => $purchase->items->first()->id, 'product_id' => $parent->id, 'quantity' => 2, 'unit_price' => 60, 'discount' => 10, 'total_price' => 110]],
        ])->assertSessionHasNoErrors();

        $return = PurchaseReturn::first();
        $this->assertEquals(110, (float) $return->total_amount, 'Line discount applied once, not twice');
        $this->assertEquals(8, (float) $variant->fresh()->current_stock);
        $this->assertEquals(490, (float) $purchase->fresh()->due_amount);
        $this->assertEquals(-490, $this->bal('2010'));
        $this->assertBalanced();
    }

    // -------------------------------------------------------- adjustments

    public function test_variant_stock_adjustment_moves_the_variant_and_posts_at_its_cost(): void
    {
        [$parent, $variant] = $this->variantProduct(3);

        $this->post(route('admin.inventory.adjustments.store'), ['product_id' => $parent->id, 'type' => 'in', 'quantity' => 5])
            ->assertSessionHasErrors('product_variant_id');

        $this->post(route('admin.inventory.adjustments.store'), ['product_id' => $parent->id, 'product_variant_id' => $variant->id, 'type' => 'in', 'quantity' => 5])
            ->assertSessionHasNoErrors();
        $this->assertEquals(8, (float) $variant->fresh()->current_stock);
        $this->assertEquals(0, (float) $parent->fresh()->current_stock);
        $this->assertEquals(250, $this->bal('1030'));

        $this->delete(route('admin.inventory.adjustments.destroy', StockAdjustment::first()));
        $this->assertEquals(3, (float) $variant->fresh()->current_stock);
        $this->assertEquals(0, $this->bal('1030'));
    }

    // -------------------------------------------------------------- reconcile

    public function test_reconcile_finds_and_fixes_an_old_style_cod_cash_posting(): void
    {
        $p = $this->product('P1', 100, 150, 10);
        $order = $this->onlineOrder($p, 1);
        $this->post(route('admin.sales.confirm', $order));
        $total = (float) $order->fresh()->total_amount;

        // What the old code posted: the full total straight to Cash.
        JournalEntry::where('reference_type', 'sale')->where('reference_id', $order->id)
            ->where('account_id', Account::where('code', '1040')->value('id'))
            ->update(['account_id' => Account::where('code', '1010')->value('id')]);
        $this->assertEquals($total, $this->bal('1010'));

        $service = app(AccountReconciliationService::class);
        $issue = collect($service->scan()['issues'])->firstWhere('category', 'cash_posting_gap');
        $this->assertNotNull($issue);

        $service->fix([['reference_type' => $issue['reference_type'], 'reference_id' => $issue['reference_id'], 'category' => $issue['category']]]);
        $this->assertEquals(0, $this->bal('1010'));
        $this->assertEquals($total, $this->bal('1040'));
        $this->assertNotContains('cash_posting_gap:sale', $this->scanCategories());
        $this->assertBalanced();
    }

    public function test_reconcile_does_not_flag_purchased_stock_as_missing_opening(): void
    {
        $p = $this->product('P1', 100, 150, 0);
        $this->post(route('admin.purchases.store'), [
            'supplier_id' => $this->supplier->id, 'purchase_date' => now()->toDateString(), 'payment_term' => 'credit',
            'status' => 'received', 'discount_type' => 'fixed', 'sub_total' => 1000,
            'items' => [['product_id' => $p->id, 'quantity' => 10, 'unit_price' => 100]],
        ]);

        $this->assertNotContains('missing:opening', $this->scanCategories());
    }
}
