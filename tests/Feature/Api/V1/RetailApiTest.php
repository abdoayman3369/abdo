<?php

namespace Tests\Feature\Api\V1;

use App\Models\Cashbox;
use App\Models\Customer;
use App\Models\Manufacturer;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreUserPermission;
use App\Models\User;
use App\Services\Auth\StoreProvisioner;
use App\Services\Tenancy\CurrentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RetailApiTest extends TestCase
{
    use RefreshDatabase;

    private User $ownerA;
    private User $ownerB;
    private User $cashierA;
    private User $managerA;
    private Store $storeA;
    private Store $storeB;
    private string $tokenA;
    private string $tokenB;
    private string $cashierToken;
    private string $managerToken;

    protected function setUp(): void
    {
        parent::setUp();

        $provisioner = app(StoreProvisioner::class);

        $this->ownerA = User::query()->create([
            'name' => 'Owner A', 'email' => 'a@test.local', 'password' => 'password', 'is_active' => true,
        ]);
        $this->storeA = $provisioner->createStore(['name' => 'Store A', 'code' => 'STA'], $this->ownerA);
        $this->ownerA->current_store_id = $this->storeA->id;
        $this->ownerA->save();

        $this->ownerB = User::query()->create([
            'name' => 'Owner B', 'email' => 'b@test.local', 'password' => 'password', 'is_active' => true,
        ]);
        $this->storeB = $provisioner->createStore(['name' => 'Store B', 'code' => 'STB'], $this->ownerB);
        $this->ownerB->current_store_id = $this->storeB->id;
        $this->ownerB->save();

        $this->cashierA = $this->attach($this->storeA, 'cashier', 'cashier-a@test.local');
        $this->managerA = $this->attach($this->storeA, 'manager', 'manager-a@test.local');

        $this->tokenA = $this->ownerA->createToken('test')->plainTextToken;
        $this->tokenB = $this->ownerB->createToken('test')->plainTextToken;
        $this->cashierToken = $this->cashierA->createToken('test')->plainTextToken;
        $this->managerToken = $this->managerA->createToken('test')->plainTextToken;
    }

    public function test_stores_cannot_read_each_others_catalog(): void
    {
        $variantA = $this->seedVariant($this->storeA, 'A-SKU');
        $this->seedVariant($this->storeB, 'B-SKU');

        $this->asStore($this->tokenA, $this->storeA)
            ->getJson('/api/v1/variants/'.$variantA->id)
            ->assertOk()
            ->assertJsonPath('data.sku', 'A-SKU');

        $this->asStore($this->tokenB, $this->storeB)
            ->getJson('/api/v1/variants/'.$variantA->id)
            ->assertNotFound();

        $this->asStore($this->tokenA, $this->storeB)
            ->getJson('/api/v1/customers')
            ->assertNotFound();
    }

    public function test_cashier_over_threshold_needs_manager_approval(): void
    {
        $this->openShift($this->storeA);
        $variant = $this->seedVariant($this->storeA, 'APR-SKU', sale: 6000, qty: 5);
        $customer = $this->customer($this->storeA, 'عميل آجل', credit: 20000);

        $draft = $this->asStore($this->cashierToken, $this->storeA)
            ->withHeader('Idempotency-Key', 'draft-1')
            ->postJson('/api/v1/invoices', [
                'type' => 'sale',
                'counterparty_id' => $customer->id,
                'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 6000]],
            ])
            ->assertCreated()
            ->json('data.id');

        $this->asStore($this->cashierToken, $this->storeA)
            ->withHeader('Idempotency-Key', 'submit-1')
            ->postJson('/api/v1/invoices/'.$draft.'/submit', [
                'payment' => ['method' => 'cash', 'amount' => 6000, 'cashbox_id' => $this->cashboxId($this->storeA)],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_approval');

        $this->assertSame(5, (int) StockBalance::withoutGlobalScopes()->where('product_variant_id', $variant->id)->value('on_hand'));

        $this->asStore($this->managerToken, $this->storeA)
            ->withHeader('Idempotency-Key', 'approve-1')
            ->postJson('/api/v1/invoices/'.$draft.'/approve', [
                'payment' => ['method' => 'cash', 'amount' => 6000, 'cashbox_id' => $this->cashboxId($this->storeA)],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid');
    }

    public function test_four_invoice_types_attribute_stock_to_manufacturer(): void
    {
        $this->openShift($this->storeA);
        $variant = $this->seedVariant($this->storeA, 'FLOW-SKU', cost: 100, sale: 250, qty: 0);
        $manufacturerId = $variant->manufacturer_id;
        $customer = $this->customer($this->storeA, 'ليلى', credit: 5000);
        $cashbox = $this->cashboxId($this->storeA);

        $purchase = $this->postInvoice($this->tokenA, [
            'type' => 'purchase',
            'counterparty_id' => $manufacturerId,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 10, 'unit_price' => 100]],
        ]);
        $this->assertSame('posted', $purchase['status']);

        $manufacturer = Manufacturer::withoutGlobalScopes()->find($manufacturerId);
        $this->assertEquals('1000.00', $manufacturer->current_balance);
        $this->getJsonBalance($this->tokenA, '/api/v1/manufacturers/'.$manufacturerId, 'علينا');

        $sale = $this->postInvoice($this->tokenA, [
            'type' => 'sale',
            'counterparty_id' => $customer->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 4, 'unit_price' => 250]],
        ]);
        $this->assertSame('posted', $sale['status']);
        $this->getJsonBalance($this->tokenA, '/api/v1/customers/'.$customer->id, 'لينا');

        $saleReturn = $this->postInvoice($this->tokenA, [
            'type' => 'sales_return',
            'counterparty_id' => $customer->id,
            'reference_invoice_id' => $sale['id'],
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 250]],
        ]);
        $this->assertSame('posted', $saleReturn['status']);

        $purchaseReturn = $this->postInvoice($this->tokenA, [
            'type' => 'purchase_return',
            'counterparty_id' => $manufacturerId,
            'reference_invoice_id' => $purchase['id'],
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 100]],
        ]);
        $this->assertSame('posted', $purchaseReturn['status']);

        $movements = StockMovement::withoutGlobalScopes()->where('store_id', $this->storeA->id)->where('product_variant_id', $variant->id)->get();
        $this->assertTrue($movements->every(fn ($m) => (int) $m->manufacturer_id === (int) $manufacturerId));

        $balance = StockBalance::withoutGlobalScopes()->where('product_variant_id', $variant->id)->first();
        $this->assertSame(10, (int) $balance->purchased_qty);
        $this->assertSame(4, (int) $balance->sold_qty);
        $this->assertSame(1, (int) $balance->returned_from_customers_qty);
        $this->assertSame(2, (int) $balance->returned_to_manufacturers_qty);
        $this->assertSame(5, (int) $balance->on_hand);

        $this->asStore($this->tokenA, $this->storeA)
            ->getJson('/api/v1/reports/manufacturers?manufacturer_id='.$manufacturerId)
            ->assertOk()
            ->assertJsonPath('0.purchased_qty', 10)
            ->assertJsonPath('0.sold_qty', 4)
            ->assertJsonPath('0.balance_label_ar', 'علينا');
    }

    public function test_partial_payment_and_offset_settlement(): void
    {
        $this->openShift($this->storeA);
        $variant = $this->seedVariant($this->storeA, 'PAY-SKU', cost: 50, sale: 200, qty: 0);
        $customer = $this->customer($this->storeA, 'مقاصة عميل', credit: 5000);

        $purchase = $this->postInvoice($this->tokenA, [
            'type' => 'purchase',
            'counterparty_id' => $variant->manufacturer_id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 5, 'unit_price' => 50]],
        ]);
        $sale = $this->postInvoice($this->tokenA, [
            'type' => 'sale',
            'counterparty_id' => $customer->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 200]],
        ]);

        $this->asStore($this->tokenA, $this->storeA)
            ->withHeader('Idempotency-Key', 'partial-1')
            ->postJson('/api/v1/invoices/'.$sale['id'].'/payments', [
                'amount' => 150,
                'method' => 'instapay',
                'cashbox_id' => $this->cashboxId($this->storeA),
            ])
            ->assertCreated()
            ->assertJsonPath('invoice.status', 'partially_paid')
            ->assertJsonPath('invoice.remaining_amount', '250.00');

        $this->asStore($this->tokenA, $this->storeA)
            ->withHeader('Idempotency-Key', 'offset-1')
            ->postJson('/api/v1/settlements/offset', [
                'customer_id' => $customer->id,
                'manufacturer_id' => $variant->manufacturer_id,
                'amount' => 250,
                'allocations' => [
                    ['invoice_id' => $sale['id'], 'amount' => 250],
                ],
            ])
            ->assertCreated();

        $this->asStore($this->tokenA, $this->storeA)
            ->getJson('/api/v1/invoices/'.$sale['id'])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid');

        $this->asStore($this->tokenA, $this->storeA)
            ->getJson('/api/v1/reports/receivables-payables')
            ->assertOk()
            ->assertJsonStructure(['customers', 'manufacturers']);

        $this->asStore($this->tokenA, $this->storeA)
            ->getJson('/api/v1/reports/overview')
            ->assertOk()
            ->assertJsonPath('sales_total', '400.00');

        $this->assertNotEmpty($purchase['id']);

        $customerBalance = Customer::withoutGlobalScopes()->find($customer->id)->current_balance;
        $this->asStore($this->tokenA, $this->storeA)
            ->withHeader('Idempotency-Key', 'offset-pay-bug')
            ->postJson('/api/v1/payments', [
                'direction' => 'in',
                'method' => 'offset',
                'counterparty_type' => 'customer',
                'counterparty_id' => $customer->id,
                'amount' => 10,
                'allocations' => [['invoice_id' => $sale['id'], 'amount' => 10]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'offset_requires_settlement');

        $this->assertEquals($customerBalance, Customer::withoutGlobalScopes()->find($customer->id)->current_balance);
    }

    public function test_void_reverses_stock_and_customer_balance(): void
    {
        $this->openShift($this->storeA);
        $variant = $this->seedVariant($this->storeA, 'VOID-SKU', cost: 40, sale: 100, qty: 3);
        $customer = $this->customer($this->storeA, 'عميل إلغاء', credit: 5000);

        $sale = $this->postInvoice($this->tokenA, [
            'type' => 'sale',
            'counterparty_id' => $customer->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 100]],
        ]);

        $this->assertSame(1, (int) StockBalance::withoutGlobalScopes()->where('product_variant_id', $variant->id)->value('on_hand'));
        $this->assertEquals('200.00', Customer::withoutGlobalScopes()->find($customer->id)->current_balance);

        $this->asStore($this->tokenA, $this->storeA)
            ->withHeader('Idempotency-Key', 'void-1')
            ->postJson('/api/v1/invoices/'.$sale['id'].'/void', ['reason' => 'خطأ إدخال'])
            ->assertOk()
            ->assertJsonPath('data.status', 'voided');

        $this->assertSame(3, (int) StockBalance::withoutGlobalScopes()->where('product_variant_id', $variant->id)->value('on_hand'));
        $this->assertEquals('0.00', Customer::withoutGlobalScopes()->find($customer->id)->current_balance);
        $this->assertSame(0, (int) StockBalance::withoutGlobalScopes()->where('product_variant_id', $variant->id)->value('sold_qty'));
    }

    public function test_discount_backdate_and_credit_are_denied(): void
    {
        $this->openShift($this->storeA);
        $variant = $this->seedVariant($this->storeA, 'DENY-SKU', cost: 50, sale: 200, qty: 4);
        $customer = $this->customer($this->storeA, 'عميل حدود', credit: 5000);

        $backdated = $this->asStore($this->cashierToken, $this->storeA)
            ->withHeader('Idempotency-Key', 'backdate-draft')
            ->postJson('/api/v1/invoices', [
                'type' => 'sale',
                'counterparty_id' => $customer->id,
                'business_date' => now('Africa/Cairo')->subDay()->toDateString(),
                'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 200]],
            ])
            ->assertCreated()
            ->json('data.id');

        $this->asStore($this->cashierToken, $this->storeA)
            ->withHeader('Idempotency-Key', 'backdate-submit')
            ->postJson('/api/v1/invoices/'.$backdated.'/submit', [
                'payment' => ['method' => 'cash', 'amount' => 200, 'cashbox_id' => $this->cashboxId($this->storeA)],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'backdate_forbidden');

        $creditDraft = $this->asStore($this->cashierToken, $this->storeA)
            ->withHeader('Idempotency-Key', 'credit-draft')
            ->postJson('/api/v1/invoices', [
                'type' => 'sale',
                'counterparty_id' => $customer->id,
                'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 200]],
            ])
            ->assertCreated()
            ->json('data.id');

        $this->asStore($this->cashierToken, $this->storeA)
            ->withHeader('Idempotency-Key', 'credit-submit')
            ->postJson('/api/v1/invoices/'.$creditDraft.'/submit')
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_approval');

        app(CurrentStore::class)->set($this->storeA);
        $managerRole = Role::withoutGlobalScopes()->where('store_id', $this->storeA->id)->where('slug', 'manager')->first();
        \App\Models\IssuingPolicy::withoutGlobalScopes()->where('role_id', $managerRole->id)->update([
            'allow_credit_sales' => false,
            'max_discount_percent' => 5,
        ]);
        $managerRole->permissions()->detach(
            \App\Models\Permission::query()->where('name', 'invoices.discount.override')->value('id')
        );
        $managerRole->permissions()->detach(
            \App\Models\Permission::query()->where('name', 'invoices.credit.issue')->value('id')
        );
        app(CurrentStore::class)->set(null);

        $this->asStore($this->managerToken, $this->storeA)
            ->withHeader('Idempotency-Key', 'credit-deny')
            ->postJson('/api/v1/invoices/'.$creditDraft.'/approve')
            ->assertStatus(422)
            ->assertJsonPath('code', 'credit_forbidden');

        $discountDraft = $this->asStore($this->tokenA, $this->storeA)
            ->withHeader('Idempotency-Key', 'discount-draft')
            ->postJson('/api/v1/invoices', [
                'type' => 'sale',
                'counterparty_id' => $customer->id,
                'discount' => 80,
                'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 200]],
            ])
            ->assertCreated()
            ->json('data.id');

        $cashierDiscount = $this->asStore($this->cashierToken, $this->storeA)
            ->withHeader('Idempotency-Key', 'discount-cashier-draft')
            ->postJson('/api/v1/invoices', [
                'type' => 'sale',
                'counterparty_id' => $customer->id,
                'discount' => 80,
                'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 200]],
            ])
            ->assertCreated()
            ->json('data.id');

        $this->asStore($this->cashierToken, $this->storeA)
            ->withHeader('Idempotency-Key', 'discount-submit')
            ->postJson('/api/v1/invoices/'.$cashierDiscount.'/submit', [
                'payment' => ['method' => 'cash', 'amount' => 120, 'cashbox_id' => $this->cashboxId($this->storeA)],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_approval');

        $pendingDiscount = $this->asStore($this->tokenA, $this->storeA)
            ->withHeader('Idempotency-Key', 'discount-owner-draft')
            ->postJson('/api/v1/invoices', [
                'type' => 'sale',
                'counterparty_id' => $customer->id,
                'discount' => 80,
                'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 200]],
            ])
            ->assertCreated()
            ->json('data.id');

        app(CurrentStore::class)->set($this->storeA);
        \App\Models\Invoice::withoutGlobalScopes()->whereKey($pendingDiscount)->update(['status' => 'pending_approval']);
        app(CurrentStore::class)->set(null);

        $this->asStore($this->managerToken, $this->storeA)
            ->withHeader('Idempotency-Key', 'discount-deny')
            ->postJson('/api/v1/invoices/'.$pendingDiscount.'/approve', [
                'payment' => ['method' => 'cash', 'amount' => 120, 'cashbox_id' => $this->cashboxId($this->storeA)],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'discount_cap_exceeded');
    }

    public function test_inventory_report_shape_and_issuing_audit(): void
    {
        $this->openShift($this->storeA);
        $variant = $this->seedVariant($this->storeA, 'RPT-SKU', cost: 30, sale: 90, qty: 6);
        $customer = $this->customer($this->storeA, 'عميل تقرير', credit: 5000);

        $sale = $this->postInvoice($this->tokenA, [
            'type' => 'sale',
            'counterparty_id' => $customer->id,
            'discount' => 10,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 90]],
        ]);

        $this->asStore($this->tokenA, $this->storeA)
            ->getJson('/api/v1/reports/inventory-movement')
            ->assertOk()
            ->assertJsonStructure([
                'variants' => [['opening_qty', 'purchased_qty', 'sold_qty', 'returned_in_qty', 'returned_out_qty', 'closing_qty']],
                'low_stock_alerts',
            ]);

        $this->asStore($this->tokenA, $this->storeA)
            ->getJson('/api/v1/reports/overview')
            ->assertOk()
            ->assertJsonPath('receivables_label_ar', 'ليا')
            ->assertJsonPath('payables_label_ar', 'عليا')
            ->assertJsonStructure(['receivables_lina', 'payables_alayna']);

        $this->asStore($this->tokenA, $this->storeA)
            ->getJson('/api/v1/reports/manufacturers?manufacturer_id='.$variant->manufacturer_id)
            ->assertOk()
            ->assertJsonStructure(['0' => ['stock_value', 'payable_alayna', 'receivable_lina', 'aging']]);

        $this->asStore($this->tokenA, $this->storeA)
            ->getJson('/api/v1/reports/issuing-audit')
            ->assertOk()
            ->assertJsonPath('0.invoice_id', $sale['id'])
            ->assertJsonPath('0.issued_by.id', $this->ownerA->id)
            ->assertJsonPath('0.discounted_by.id', $this->ownerA->id);
    }

    public function test_same_party_customer_offset_and_opening_ledger(): void
    {
        $this->openShift($this->storeA);
        $variant = $this->seedVariant($this->storeA, 'SAME-SKU', cost: 20, sale: 80, qty: 5);

        $created = $this->asStore($this->tokenA, $this->storeA)
            ->postJson('/api/v1/customers', [
                'name' => 'عميل افتتاحي',
                'credit_limit' => 5000,
                'opening_balance' => 150,
            ])
            ->assertCreated()
            ->json('data');

        $this->assertEquals('150.00', $created['current_balance']);
        $this->assertTrue(
            \App\Models\FinancialLedgerEntry::withoutGlobalScopes()
                ->where('customer_id', $created['id'])
                ->where('debit', 150)
                ->exists()
        );

        $customer = Customer::withoutGlobalScopes()->find($created['id']);
        $sale = $this->postInvoice($this->tokenA, [
            'type' => 'sale',
            'counterparty_id' => $customer->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 80]],
        ]);
        $this->postInvoice($this->tokenA, [
            'type' => 'sales_return',
            'counterparty_id' => $customer->id,
            'reference_invoice_id' => $sale['id'],
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 80]],
        ]);

        $before = Customer::withoutGlobalScopes()->find($customer->id)->current_balance;
        $this->asStore($this->tokenA, $this->storeA)
            ->withHeader('Idempotency-Key', 'same-party-1')
            ->postJson('/api/v1/settlements/offset', [
                'customer_id' => $customer->id,
                'amount' => 80,
            ])
            ->assertCreated()
            ->assertJsonPath('data.customer_id', $customer->id)
            ->assertJsonPath('data.manufacturer_id', null);

        $this->assertEquals($before, Customer::withoutGlobalScopes()->find($customer->id)->current_balance);
        $this->asStore($this->tokenA, $this->storeA)
            ->getJson('/api/v1/invoices/'.$sale['id'])
            ->assertOk()
            ->assertJsonPath('data.status', 'partially_paid')
            ->assertJsonPath('data.remaining_amount', '80.00');
    }

    public function test_token_list_and_revoke(): void
    {
        $listed = $this->withToken($this->tokenA)
            ->getJson('/api/v1/auth/tokens')
            ->assertOk()
            ->json('data');

        $this->assertNotEmpty($listed);
        $tokenId = $listed[0]['id'];

        $this->withToken($this->tokenA)
            ->deleteJson('/api/v1/auth/tokens/'.$tokenId)
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($this->tokenA)
            ->getJson('/api/v1/me')
            ->assertUnauthorized();
    }

    private function postInvoice(string $token, array $payload): array
    {
        $id = $this->asStore($token, $this->storeA)
            ->withHeader('Idempotency-Key', uniqid('inv-', true))
            ->postJson('/api/v1/invoices', $payload)
            ->assertCreated()
            ->json('data.id');

        return $this->asStore($token, $this->storeA)
            ->withHeader('Idempotency-Key', uniqid('sub-', true))
            ->postJson('/api/v1/invoices/'.$id.'/submit')
            ->assertOk()
            ->json('data');
    }

    private function getJsonBalance(string $token, string $uri, string $label): void
    {
        $this->asStore($token, $this->storeA)->getJson($uri)->assertOk()->assertJsonPath('data.balance_label_ar', $label);
    }

    private function asStore(string $token, Store $store)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->withHeader('X-Store-Id', (string) $store->id);
    }

    private function attach(Store $store, string $slug, string $email): User
    {
        $user = User::query()->create([
            'name' => $slug, 'email' => $email, 'password' => 'password', 'is_active' => true, 'current_store_id' => $store->id,
        ]);
        $roleId = Role::withoutGlobalScopes()->where('store_id', $store->id)->where('slug', $slug)->value('id');
        StoreUserPermission::withoutGlobalScopes()->create([
            'store_id' => $store->id, 'user_id' => $user->id, 'role_id' => $roleId, 'status' => 'active',
        ]);

        return $user;
    }

    private function seedVariant(Store $store, string $sku, float $cost = 100, float $sale = 200, int $qty = 8): ProductVariant
    {
        app(CurrentStore::class)->set($store);
        $manufacturer = Manufacturer::query()->create([
            'name' => 'مصنع '.$sku, 'opening_balance' => 0, 'current_balance' => 0,
        ]);
        $product = \App\Models\Product::query()->create(['name' => 'منتج '.$sku, 'code' => $sku]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'manufacturer_id' => $manufacturer->id,
            'sku' => $sku,
            'barcode' => $sku,
            'season' => 'SS',
            'default_cost_price' => $cost,
            'default_sale_price' => $sale,
            'average_cost' => $cost,
            'min_stock_alert' => 1,
        ]);
        StockBalance::query()->create(['product_variant_id' => $variant->id]);
        if ($qty > 0) {
            app(\App\Services\Inventory\StockPoster::class)->move([
                'product_variant_id' => $variant->id,
                'manufacturer_id' => $manufacturer->id,
                'movement_type' => 'purchase_in',
                'direction' => 'in',
                'quantity' => $qty,
                'unit_cost' => $cost,
                'business_date' => now('Africa/Cairo')->toDateString(),
            ]);
        }
        app(CurrentStore::class)->set(null);

        return $variant->fresh();
    }

    private function customer(Store $store, string $name, float $credit): Customer
    {
        app(CurrentStore::class)->set($store);
        $customer = Customer::query()->create([
            'name' => $name, 'credit_limit' => $credit, 'opening_balance' => 0, 'current_balance' => 0,
        ]);
        app(CurrentStore::class)->set(null);

        return $customer;
    }

    private function cashboxId(Store $store): int
    {
        return (int) Cashbox::withoutGlobalScopes()->where('store_id', $store->id)->where('kind', 'cash')->value('id');
    }

    private function openShift(Store $store): void
    {
        app(CurrentStore::class)->set($store);
        Shift::query()->create([
            'cashbox_id' => $this->cashboxId($store),
            'opened_by' => $this->ownerA->id,
            'opened_at' => now(),
            'opening_cash' => 0,
            'status' => 'open',
        ]);
        app(CurrentStore::class)->set(null);
    }
}
