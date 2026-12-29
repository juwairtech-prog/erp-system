<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\Account;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\OfflineEntry;
use App\Modules\Sales\Models\CustomerReceipt;
use App\Modules\Sales\Models\Delivery;
use App\Modules\Sales\Models\ItemPrice;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SalesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Branch $jeddah;
    private Branch $aden;
    private Item $a;
    private Item $b;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $role = (new Role)->forceFill(['name' => 'مدير النظام', 'is_system' => true]);
        $role->save();
        $this->jeddah = Branch::create(['number' => 1, 'name' => 'جدة', 'country_code' => 'SA', 'currency_code' => 'SAR', 'tax_rate' => 15, 'is_active' => true]);
        $this->aden = Branch::create(['number' => 2, 'name' => 'عدن', 'country_code' => 'YE', 'currency_code' => 'YER', 'tax_rate' => 5, 'is_active' => true]);
        $this->admin = User::create(['name' => 'admin', 'username' => 'admin', 'password' => 'secret123', 'role_id' => $role->id, 'all_branches' => true, 'is_active' => true, 'must_change_password' => false])->fresh();
        $this->actingAs($this->admin)->get('/');
        $this->a = Item::create(['code' => 'A1', 'name' => 'فحمات', 'unit_id' => 1, 'reorder_level' => 0, 'is_active' => true, 'is_taxable' => true])->fresh();
        $this->b = Item::create(['code' => 'B1', 'name' => 'فلتر', 'unit_id' => 1, 'reorder_level' => 0, 'is_active' => true, 'is_taxable' => true])->fresh();
        $this->customer = Customer::create(['name' => 'ورشة أ', 'credit_days' => 30, 'is_active' => true, 'price_type' => 'retail'])->fresh();
        foreach ([[$this->jeddah, '60', '20'], [$this->aden, '24000', '8000']] as [$b, $x, $y]) {
            $this->post('adjustments', ['type' => 'in', 'warehouse_id' => $this->wh($b), 'date' => '2026-01-01', 'account_id' => Account::system('opening_balance')->id,
                'lines' => [['item_id' => $this->a->id, 'quantity' => '100', 'unit_cost' => $x], ['item_id' => $this->b->id, 'quantity' => '100', 'unit_cost' => $y]]])->assertSessionHasNoErrors();
        }
        $this->put('prices', ['branch_id' => $this->jeddah->id, 'prices' => [$this->a->id => ['retail' => '100', 'wholesale' => '80'], $this->b->id => ['retail' => '30', 'wholesale' => '']]])->assertSessionHasNoErrors();
    }

    private function wh(Branch $b): int
    {
        return DB::table('warehouses')->where('branch_id', $b->id)->min('id');
    }

    private function sell(array $lines, array $extra = [], ?Branch $branch = null)
    {
        $branch ??= $this->jeddah;

        return $this->post('sales-invoices', $extra + ['branch_id' => $branch->id, 'warehouse_id' => $this->wh($branch), 'customer_id' => $this->customer->id, 'date' => '2026-03-10', 'due_date' => '2026-04-09', 'currency_code' => $branch->currency_code, 'lines' => $lines]);
    }

    private function ln(Item $i, string $q, string $p, string $d = '', string $tax = '15'): array
    {
        return ['item_id' => $i->id, 'quantity' => $q, 'unit_price' => $p, 'discount_percent' => $d, 'tax_rate' => $tax];
    }

    private function seller(array $permissions, string $max = '0', ?Branch $branch = null): User
    {
        $role = Role::create(['name' => 'بائع '.uniqid(), 'max_discount' => $max]);
        $role->syncPermissions($permissions);
        $u = User::create(['name' => 'بائع', 'username' => uniqid('u'), 'password' => 'secret123', 'role_id' => $role->id, 'all_branches' => false, 'is_active' => true, 'must_change_password' => false]);
        $u->branches()->sync([($branch ?? $this->jeddah)->id]);
        $this->as($u);

        return $u;
    }

    private function as(User $u): void
    {
        $this->actingAs($u->fresh());
        $this->app->forgetScopedInstances();
    }

    private function stock(Item $i, ?Branch $b = null): array
    {
        $r = DB::table('stock_balances')->where('warehouse_id', $this->wh($b ?? $this->jeddah))->where('item_id', $i->id)->first();

        return [(float) $r->quantity, (float) $r->value];
    }

    private function ledger(string $key, ?Branch $b = null): float
    {
        return round((float) DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->where('e.status', 'posted')
            ->where('l.branch_id', ($b ?? $this->jeddah)->id)->where('l.account_id', Account::system($key)->id)->sum(DB::raw('l.debit - l.credit')), 2);
    }

    private function assertBooks(): void
    {
        foreach ([$this->jeddah, $this->aden] as $b) {
            $this->assertEqualsWithDelta($this->ledger('inventory', $b), (float) DB::table('stock_balances')->where('branch_id', $b->id)->sum('value'), 0.001);
            $lines = DB::table('sales_invoice_lines as l')->join('sales_invoices as i', 'i.id', '=', 'l.sales_invoice_id')->where('i.branch_id', $b->id);
            $this->assertEqualsWithDelta(-$this->ledger('sales', $b), (float) (clone $lines)->sum('base_net'), 0.001);
            $this->assertEqualsWithDelta($this->ledger('sales_returns', $b), (float) (clone $lines)->sum('returned_base_net'), 0.001);
            $pending = (float) DB::table('delivery_lines as l')->join('deliveries as d', 'd.id', '=', 'l.delivery_id')->where('d.branch_id', $b->id)->sum(DB::raw('l.value - l.invoiced_value'));
            $this->assertEqualsWithDelta($this->ledger('cogs', $b), $pending + (float) (clone $lines)->sum(DB::raw('cost - returned_cost')), 0.001);
        }
        $this->assertEquals(0, DB::table('journal_lines')->sum(DB::raw('debit - credit')));
        $this->assertSame(0, DB::table('journal_lines')->where('account_id', Account::system('receivable')->id)->whereNull('party_id')->count());
    }

    public function test_credit_sale_posts_revenue_tax_and_cost(): void
    {
        $this->sell([$this->ln($this->a, '3', '100', '10'), $this->ln($this->b, '1', '30')], ['discount' => '3'])->assertSessionHasNoErrors();
        $i = SalesInvoice::sole();
        // 270 + 30 - 3 = 297، والضريبة 44.55
        $this->assertSame(['300.00', '3.00', '44.55', '341.55'], [$i->subtotal, $i->discount, $i->tax, $i->total]);
        $this->assertSame([341.55, -297.0, -44.55, 200.0], [$this->ledger('receivable'), $this->ledger('sales'), $this->ledger('vat_output'), $this->ledger('cogs')]);
        $this->assertSame([97.0, 5820.0], $this->stock($this->a));
        $this->sell([$this->ln($this->a, '98', '100')])->assertSessionHasErrors('stock');
        $this->sell([$this->ln($this->b, '1', '30')], ['discount' => '31'])->assertSessionHasErrors('sale');
        $this->assertSame(1, SalesInvoice::count());
        $this->assertSame(1, Delivery::count());
        $this->assertBooks();
    }

    public function test_cash_customer_pays_in_full(): void
    {
        $cash = Customer::where('is_cash', true)->sole();
        $box = Account::system('cash')->id;
        $this->sell([$this->ln($this->a, '1', '100')], ['customer_id' => $cash->id])->assertSessionHasErrors('sale');
        $this->sell([$this->ln($this->a, '1', '100')], ['customer_id' => $cash->id, 'paid_account_id' => $box, 'paid_amount' => '100'])->assertSessionHasErrors('sale');
        $this->sell([$this->ln($this->a, '1', '100')], ['customer_id' => $cash->id, 'paid_account_id' => $box])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 115.0], [$this->ledger('receivable'), $this->ledger('cash')]);
        $this->assertSame(0.0, SalesInvoice::sole()->due());
        $r = CustomerReceipt::sole();
        $this->post("collections/{$r->id}/cancel", ['date' => '2026-03-10'])->assertSessionHasErrors('sale');
        // مرتجع ثم رد المبلغ
        $i = SalesInvoice::sole();
        $this->post('sales-returns', ['invoice_id' => $i->id, 'date' => '2026-03-11', 'quantity' => [$i->lines()->value('id') => '1']])->assertSessionHasNoErrors();
        $this->assertSame(115.0, $r->fresh()->unallocated());
        $refund = fn ($v) => $this->post("collections/{$r->id}/refund", ['date' => '2026-03-11', 'amount' => $v, 'account_id' => $box]);
        $refund('116')->assertSessionHasErrors('sale');
        $refund('115')->assertSessionHasNoErrors();
        $refund('1')->assertSessionHasErrors('sale');
        $this->assertSame([0.0, 0.0, 0.0], [$this->ledger('receivable'), $this->ledger('cash'), $this->ledger('vat_output')]);
        $this->assertSame([100.0, 6000.0], $this->stock($this->a));
        $this->assertBooks();
    }

    public function test_discount_limit_missing_price_and_below_cost(): void
    {
        $this->seller(['sales.invoice', 'sales.view'], '10');
        $this->sell([$this->ln($this->a, '2', '100', '10')])->assertSessionHasNoErrors();
        $this->sell([$this->ln($this->a, '2', '100', '10.5')])->assertSessionHasErrors('price');
        $this->sell([$this->ln($this->a, '2', '89')])->assertSessionHasErrors('price');
        // خصم السطر مع خصم الفاتورة يُحسبان معًا
        $this->sell([$this->ln($this->a, '2', '100', '5')], ['discount' => '11'])->assertSessionHasErrors('price');
        $this->sell([$this->ln($this->a, '2', '120')])->assertSessionHasNoErrors();
        $c = Item::create(['code' => 'C1', 'name' => 'x', 'unit_id' => 1, 'reorder_level' => 0, 'is_active' => true]);
        DB::table('stock_balances')->insert(['warehouse_id' => $this->wh($this->jeddah), 'branch_id' => $this->jeddah->id, 'item_id' => $c->id, 'quantity' => 0, 'value' => 0]);

        // الضريبة ليست من صلاحية البائع
        $this->sell([$this->ln($this->a, '1', '100', '', '0')])->assertSessionHasNoErrors();
        $this->assertSame('15.00', SalesInvoice::latest('id')->first()->tax);

        ItemPrice::withoutGlobalScopes()->where('item_id', $this->b->id)->delete();
        $this->sell([$this->ln($this->b, '1', '30')])->assertSessionHasErrors('price');

        $this->seller(['sales.invoice'], '50');
        $this->sell([$this->ln($this->a, '1', '100', '45')])->assertSessionHasErrors('price');
        $this->seller(['sales.invoice', 'sales.below_cost'], '50');
        $this->sell([$this->ln($this->a, '1', '100', '45')])->assertSessionHasNoErrors();
        $this->assertBooks();
    }

    public function test_approved_order_lets_seller_invoice_at_approved_price(): void
    {
        $seller = $this->seller(['sales.order', 'sales.deliver', 'sales.invoice', 'sales.view']);
        $this->post('sales-orders', ['branch_id' => $this->jeddah->id, 'customer_id' => $this->customer->id, 'date' => '2026-03-01', 'currency_code' => 'SAR', 'lines' => [['item_id' => $this->a->id, 'quantity' => '10', 'unit_price' => '100', 'discount_percent' => '30']]])->assertSessionHasNoErrors();
        $o = SalesOrder::sole();
        $this->post("sales-orders/{$o->id}/status", ['status' => 'approved'])->assertForbidden();
        $deliver = fn ($q) => $this->post('deliveries', ['order_id' => $o->id, 'warehouse_id' => $this->wh($this->jeddah), 'date' => '2026-03-02', 'quantity' => [$o->lines->first()->id => $q]]);
        $deliver('1')->assertSessionHasErrors('sale');
        $this->as($this->admin);
        $this->post("sales-orders/{$o->id}/status", ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->as($seller);
        $deliver('6')->assertSessionHasNoErrors();
        $deliver('5')->assertSessionHasErrors('sale');
        $d = Delivery::sole();
        $inv = fn ($q, $disc) => $this->post('sales-invoices', ['delivery_id' => $d->id, 'date' => '2026-03-03', 'due_date' => '2026-04-03', 'lines' => [['delivery_line_id' => $d->lines()->value('id'), 'quantity' => $q, 'unit_price' => '100', 'discount_percent' => $disc]]]);
        $inv('4', '31')->assertSessionHasErrors('price');
        $inv('4', '30')->assertSessionHasNoErrors();
        $this->assertBooks();
        $inv('3', '30')->assertSessionHasErrors('sale');
        $inv('2', '30')->assertSessionHasNoErrors();
        $deliver('4')->assertSessionHasNoErrors();
        $this->assertSame('delivered', $o->fresh()->status);
        $this->assertBooks();
    }

    public function test_approver_cannot_exceed_his_own_limits(): void
    {
        $this->seller(['sales.order', 'sales.approve', 'sales.view'], '20');
        $this->post('sales-orders', ['branch_id' => $this->jeddah->id, 'customer_id' => $this->customer->id, 'date' => '2026-03-01', 'currency_code' => 'SAR', 'lines' => [['item_id' => $this->a->id, 'quantity' => '1', 'unit_price' => '70']]]);
        $o = SalesOrder::sole();
        $this->post("sales-orders/{$o->id}/status", ['status' => 'approved'])->assertSessionHasErrors('price');
        $this->put("sales-orders/{$o->id}", ['customer_id' => $this->customer->id, 'date' => '2026-03-01', 'currency_code' => 'SAR', 'lines' => [['item_id' => $this->a->id, 'quantity' => '1', 'unit_price' => '80']]])->assertSessionHasNoErrors();
        $this->post("sales-orders/{$o->id}/status", ['status' => 'approved'])->assertSessionHasNoErrors();
    }

    public function test_wholesale_customer_and_credit_limit(): void
    {
        $this->customer->update(['price_type' => 'wholesale', 'credit_limit' => 200, 'credit_currency' => 'SAR']);
        $this->seller(['sales.invoice', 'collections.manage']);
        $this->sell([$this->ln($this->a, '1', '79')])->assertSessionHasErrors('price');
        $this->sell([$this->ln($this->a, '2', '80')])->assertSessionHasNoErrors();
        $this->sell([$this->ln($this->a, '1', '80')])->assertSessionHasErrors('sale');
        $this->sell([$this->ln($this->a, '1', '80')], ['paid_account_id' => Account::system('cash')->id])->assertSessionHasNoErrors();
        $this->seller(['sales.invoice', 'sales.credit']);
        $this->sell([$this->ln($this->a, '1', '80')])->assertSessionHasNoErrors();
        $this->assertBooks();
    }

    public function test_foreign_sale_return_and_collection(): void
    {
        $this->put('prices', ['branch_id' => $this->aden->id, 'prices' => [$this->a->id => ['retail' => '46203.75']]])->assertSessionHasNoErrors();
        $this->sell([$this->ln($this->a, '3', '33.33', '', '5')], ['currency_code' => 'USD', 'exchange_rate' => '1540.125'], $this->aden)->assertSessionHasNoErrors();
        $i = SalesInvoice::sole();
        $this->assertBooks();
        $this->post('sales-returns', ['invoice_id' => $i->id, 'date' => '2026-03-12', 'quantity' => [$i->lines()->value('id') => '1']])->assertSessionHasNoErrors();
        $this->assertBooks();
        $due = $i->fresh()->due();
        $this->post('collections', ['branch_id' => $this->aden->id, 'customer_id' => $this->customer->id, 'date' => '2026-03-15', 'currency_code' => 'USD', 'exchange_rate' => '1500', 'account_id' => Account::system('cash')->id, 'amount' => '100', 'allocations' => [$i->id => (string) $due]])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $i->fresh()->due());
        $left = round(100 - $due, 2);
        $this->assertEqualsWithDelta(-$left * 1500, $this->ledger('receivable', $this->aden), 0.02); // كسور تقريب بعملة الفرع
        $this->assertSame(150000.0, $this->ledger('cash', $this->aden));
        $r = CustomerReceipt::sole();
        // دفعة مقدمة توزع لاحقًا بسعر آخر، ثم يُلغى السند فيعود كل شيء
        $this->sell([$this->ln($this->a, '1', '35', '', '0')], ['currency_code' => 'USD', 'exchange_rate' => '1600', 'date' => '2026-03-16'], $this->aden)->assertSessionHasNoErrors();
        $n = SalesInvoice::latest('id')->first();
        $this->post("collections/{$r->id}/allocate", ['date' => '2026-03-17', 'allocations' => [$n->id => (string) $left]])->assertSessionHasNoErrors();
        $this->assertBooks();
        $this->post("collections/{$r->id}/cancel", ['date' => '2026-03-18'])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0], [$this->ledger('cash', $this->aden), $this->ledger('exchange_difference', $this->aden)]);
        $this->assertSame([$due, 35.0], [$i->fresh()->due(), $n->fresh()->due()]);
        $this->assertBooks();
    }

    public function test_price_suggestion_copy_and_profit_report(): void
    {
        ItemPrice::query()->delete();
        $second = Branch::create(['number' => 3, 'name' => 'الدمام', 'country_code' => 'SA', 'currency_code' => 'SAR', 'tax_rate' => 15, 'is_active' => true]);
        $this->post('prices/suggest', ['branch_id' => $this->jeddah->id, 'percent' => '33', 'round' => '0.5', 'target' => 'retail'])->assertSessionHasNoErrors();
        $this->assertEquals([80, 27], [ItemPrice::where('item_id', $this->a->id)->value('retail'), ItemPrice::where('item_id', $this->b->id)->value('retail')]);
        $this->post('prices/suggest', ['branch_id' => $this->jeddah->id, 'percent' => '50', 'round' => '1', 'target' => 'retail']);
        $this->assertEquals(80, ItemPrice::where('item_id', $this->a->id)->value('retail'));
        $this->post('prices/copy', ['branch_id' => $this->jeddah->id, 'branches' => [$second->id, $this->aden->id]])->assertSessionHasNoErrors();
        $this->assertSame([2, 0], [ItemPrice::where('branch_id', $second->id)->count(), ItemPrice::where('branch_id', $this->aden->id)->count()]);

        $this->sell([$this->ln($this->a, '4', '80')]);
        $i = SalesInvoice::sole();
        $this->post('sales-returns', ['invoice_id' => $i->id, 'date' => '2026-03-12', 'quantity' => [$i->lines()->value('id') => '1']]);
        foreach (['item', 'customer', 'branch', 'invoice', 'user', 'month'] as $by) {
            $this->get("profit?by=$by&from=2026-03-01&to=2026-03-31")->assertOk()->assertSee('240.00')->assertSee('180.00')->assertSee('60.00');
        }
        $this->seller(['sales.view']);
        $this->get('profit')->assertForbidden();
        $this->get("sales-invoices/{$i->id}")->assertOk()->assertDontSee('ربح الفاتورة');
        $this->get('deliveries')->assertOk()->assertDontSee('240.00');
    }

    public function test_branch_isolation_and_search(): void
    {
        $this->sell([$this->ln($this->a, '1', '100')]);
        $i = SalesInvoice::sole();
        $this->seller(['sales.view', 'sales.invoice', 'sales.return', 'sales.order', 'collections.manage', 'customers.view', 'prices.manage', 'sales.profit'], '0', $this->aden);
        $this->get("sales-invoices/{$i->id}")->assertNotFound();
        $this->get('sales-returns/create?invoice='.$i->id)->assertNotFound();
        $this->post('sales-returns', ['invoice_id' => $i->id, 'date' => '2026-03-20', 'quantity' => [1 => '1']])->assertNotFound();
        $this->sell([$this->ln($this->a, '1', '100')])->assertNotFound();
        $this->put('prices', ['branch_id' => $this->jeddah->id, 'prices' => [$this->a->id => ['retail' => '1']]])->assertNotFound();
        $this->get("customers/{$this->customer->id}")->assertOk()->assertDontSee('115.00');
        $this->get('profit?from=2026-01-01')->assertOk()->assertDontSee('100.00');
        $r = $this->get("items/search?q=A1&branch_id={$this->jeddah->id}")->assertOk()->json(0);
        $this->assertNull($r['prices']['retail']);
        $this->assertNull($r['cost']);
        $this->seller(['customers.view']);
        $this->get('items/search?q=A1')->assertForbidden();
    }

    public function test_manual_opening_balance_for_customer(): void
    {
        $lines = [['account_id' => Account::system('receivable')->id, 'debit' => '500'], ['account_id' => Account::system('opening_balance')->id, 'credit' => '500']];
        $entry = ['branch_id' => $this->jeddah->id, 'date' => '2026-01-01', 'description' => 'رصيد افتتاحي', 'action' => 'post'];
        $this->post('journal', $entry + ['lines' => $lines])->assertSessionHasErrors('lines.0.party_id');
        $lines[0]['party_id'] = $this->customer->id;
        $this->post('journal', $entry + ['lines' => $lines])->assertSessionHasNoErrors();
        $this->sell([$this->ln($this->a, '1', '100')]);
        $this->get("customers/{$this->customer->id}?from=2026-02-01&to=2026-12-01&currency=SAR")->assertOk()->assertSee('500.00')->assertSee('615.00');
        $this->get('customers')->assertOk()->assertSee('615.00');
    }

    public function test_role_discount_cannot_exceed_editor(): void
    {
        $u = $this->seller(['roles.manage'], '10');
        $u->update(['all_branches' => true]);
        $this->as($u);
        $this->post('roles', ['name' => 'r1', 'max_discount' => '11'])->assertSessionHasErrors('max_discount');
        $this->post('roles', ['name' => 'r1', 'max_discount' => '10'])->assertSessionHasNoErrors();
    }

    public function test_pages_open_in_both_languages(): void
    {
        $this->post('sales-orders', ['branch_id' => $this->jeddah->id, 'customer_id' => $this->customer->id, 'date' => '2026-03-01', 'currency_code' => 'SAR', 'valid_until' => '2026-03-09', 'lines' => [['item_id' => $this->a->id, 'quantity' => '4', 'unit_price' => '100']]]);
        $o = SalesOrder::sole();
        $this->post('current-branch', ['branch_id' => $this->jeddah->id]);
        $quote = ["sales-orders/{$o->id}", "sales-orders/{$o->id}/edit"];
        foreach ($quote as $p) {
            $this->get($p)->assertOk();
        }
        $this->post("sales-orders/{$o->id}/status", ['status' => 'approved']);
        $this->post('deliveries', ['order_id' => $o->id, 'warehouse_id' => $this->wh($this->jeddah), 'date' => '2026-03-02', 'quantity' => [$o->lines->first()->id => '2']]);
        $d = Delivery::sole()->id;
        $this->sell([$this->ln($this->a, '3', '100')], ['paid_account_id' => Account::system('cash')->id, 'paid_amount' => '345']);
        $i = SalesInvoice::sole();
        $this->post('sales-returns', ['invoice_id' => $i->id, 'date' => '2026-03-12', 'quantity' => [$i->lines()->value('id') => '1']]);
        $r = CustomerReceipt::sole()->id;
        $this->post("collections/$r/refund", ['date' => '2026-03-12', 'amount' => '5', 'account_id' => Account::system('cash')->id])->assertSessionHasNoErrors();
        $this->sell([$this->ln($this->a, '1', '100')]);
        $n = SalesInvoice::latest('id')->value('id');
        $pages = ['customers', 'customers/create', "customers/{$this->customer->id}", "customers/{$this->customer->id}/edit", 'sales-orders', 'sales-orders/create', "sales-orders/{$o->id}", 'deliveries', "deliveries/create?order={$o->id}", "deliveries/$d",
            'sales-invoices', 'sales-invoices?show=overdue', 'sales-invoices/create', "sales-invoices/create?delivery=$d", "sales-invoices/{$i->id}", 'sales-returns', "sales-returns/create?invoice=$n", 'sales-returns/'.DB::table('sales_returns')->value('id'),
            'collections', "collections/create?invoice=$n", "collections/$r", 'prices', 'profit?from=2026-01-01', 'journal/create', "items/{$this->a->id}", 'roles/create', 'audit'];
        foreach (['ar', 'en'] as $locale) {
            $this->post('locale', ['locale' => $locale]);
            $this->actingAs($this->admin->fresh());
            foreach ($pages as $page) {
                $html = $this->get($page)->assertOk()->getContent();
                if ($locale === 'en') {
                    $text = html_entity_decode(strip_tags(preg_replace('~<script.*?</script>~s', '', $html)));
                    $text = str_replace(['جدة', 'عدن', 'فحمات', 'فلتر', 'ورشة أ', 'العربية', 'تجزئة: ', 'جملة: '], '', $text);
                    $text = preg_replace('/(فاتورة بيع|مرتجع بيع|سند قبض|تسليم بضاعة|رد مبلغ للعميل) [^\n]*/u', '', $text);
                    $this->assertDoesNotMatchRegularExpression('/[\x{0621}-\x{064A}]/u', $text, $page);
                }
            }
        }
    }

    private function offline(User $u, string $type, array $payload, array $extra = []): array
    {
        $op = $extra + ['uid' => (string) \Illuminate\Support\Str::uuid(), 'type' => $type, 'branch_id' => $this->jeddah->id, 'reference' => 'AB12-1', 'made_at' => now()->subHour()->format('Y-m-d H:i:s'), 'payload' => $payload];

        return $this->postJson('offline/sync', ['user' => $u->id, 'ops' => [$op]])->assertOk()->json('results.0');
    }

    private function cashSale(string $q, string $price, string $total, string $d = '0'): array
    {
        return ['warehouse_id' => $this->wh($this->jeddah), 'account_id' => Account::system('cash')->id, 'customer_id' => Customer::where('is_cash', true)->value('id'), 'total' => $total, 'lines' => [['item_id' => $this->a->id, 'quantity' => $q, 'unit_price' => $price, 'discount_percent' => $d]]];
    }

    public function test_offline_sales_are_recorded_once_and_conflicts_wait_for_review(): void
    {
        $u = $this->seller(['sales.invoice'], '10');
        $data = $this->getJson('offline/data?branch='.$this->jeddah->id)->assertOk()->assertJsonPath('sell', true)->assertJsonPath('count', false)->json();
        $this->assertEquals([100, 100], [$data['items'][0]['price'], $data['items'][0]['stock'][$this->wh($this->jeddah)]]);
        $this->assertStringNotContainsString('cost', json_encode($data));
        $this->getJson('offline/data?branch='.$this->aden->id)->assertNotFound();

        $uid = (string) \Illuminate\Support\Str::uuid();
        $sale = $this->cashSale('2.5', '100', '258.75', '10');
        $this->assertSame('done', $this->offline($u, 'sale', $sale, ['uid' => $uid])['status']);
        // انقطع الاتصال قبل وصول الجواب فأُعيد الإرسال
        $this->assertSame('done', $this->offline($u, 'sale', $sale, ['uid' => $uid])['status']);
        $invoice = SalesInvoice::withoutGlobalScopes()->sole();
        $this->assertSame(['258.75', '258.75', $u->id], [$invoice->total, $invoice->paid, $invoice->user_id]);
        $this->assertSame(97.5, $this->stock($this->a)[0]);

        // تُحفظ للمراجعة: كمية غير متوفرة، وخصم زائد، وإجمالي لا يطابق، وتاريخ متقدم
        $this->assertSame('review', $this->offline($u, 'sale', $this->cashSale('150', '100', '17250.00'))['status']);
        $this->assertSame('review', $this->offline($u, 'sale', $this->cashSale('1', '100', '57.50', '50'))['status']);
        $this->assertStringContainsString('115.00', $this->offline($u, 'sale', $this->cashSale('1', '100', '105.00'))['message']);
        $this->assertSame('review', $this->offline($u, 'sale', $this->cashSale('1', '100', '115.00'), ['made_at' => now()->addDays(3)->format('Y-m-d H:i:s')])['status']);
        $this->assertSame('review', $this->offline($u, 'sale', $this->cashSale('1', '100', '115.00'), ['branch_id' => $this->aden->id])['status']);
        $this->assertSame(1, SalesInvoice::withoutGlobalScopes()->count());
        $this->postJson('offline/sync', ['user' => $this->admin->id, 'ops' => [['uid' => $uid, 'type' => 'sale', 'branch_id' => $this->jeddah->id, 'reference' => 'x', 'made_at' => now()->format('Y-m-d H:i:s'), 'payload' => $sale]]])->assertStatus(409);
        $first = OfflineEntry::withoutGlobalScopes()->where('status', 'review')->orderBy('id')->first();
        $this->post("offline/{$first->id}/apply")->assertForbidden();
        $this->get('offline')->assertOk()->assertSee('AB12-1');

        // المدير يعالج السبب ثم يعتمد، أو يستبعد مع السبب
        $this->as($this->admin);
        $this->post("offline/{$first->id}/apply")->assertSessionHasErrors('offline');
        $this->post('adjustments', ['type' => 'in', 'warehouse_id' => $this->wh($this->jeddah), 'date' => '2026-01-01', 'account_id' => Account::system('opening_balance')->id, 'lines' => [['item_id' => $this->a->id, 'quantity' => '100', 'unit_cost' => '60']]])->assertSessionHasNoErrors();
        $this->post("offline/{$first->id}/apply")->assertSessionHasNoErrors();
        $this->post("offline/{$first->id}/apply");
        $this->assertSame(2, SalesInvoice::withoutGlobalScopes()->count());
        $next = OfflineEntry::withoutGlobalScopes()->where('status', 'review')->orderBy('id')->first();
        $this->post("offline/{$next->id}/drop", [])->assertSessionHasErrors('reason');
        $this->post("offline/{$next->id}/drop", ['reason' => 'مكررة'])->assertSessionHasNoErrors();
        $this->assertSame('dropped', $next->fresh()->status);
        foreach (['review', 'done', 'dropped'] as $s) {
            $this->get("offline?status=$s")->assertOk();
        }
        $this->get('c/main/offline')->assertOk()->assertDontSee('فحمات');
    }

    public function test_offline_count_does_not_overwrite_a_colleague(): void
    {
        $this->post('counts', ['warehouse_id' => $this->wh($this->jeddah), 'date' => now()->format('Y-m-d'), 'scope' => 'stock'])->assertSessionHasNoErrors();
        $count = StockCount::withoutGlobalScopes()->sole();
        $u = $this->seller(['stock.count']);
        $this->getJson('offline/data?branch='.$this->jeddah->id)->assertOk()->assertJsonPath('sell', false)->assertJsonPath('counts.0.lines.0.counted', null);
        $send = fn ($q, $base, $item = null) => $this->offline($u, 'count', ['count_id' => $count->id, 'item_id' => ($item ?? $this->a)->id, 'quantity' => $q, 'base' => $base])['status'];
        $counted = fn () => (float) DB::table('stock_count_lines')->where('item_id', $this->a->id)->value('counted_quantity');
        $this->assertSame(['done', 'done', 98.0], [$send('97', null), $send('98', 97), $counted()]);
        // جهاز آخر نزّل القائمة قبل أن تُكتب الكمية
        $this->assertSame(['review', 98.0], [$send('90', null), $counted()]);
        $this->assertSame('review', $this->offline($u, 'sale', $this->cashSale('1', '100', '115.00'))['status']);
        $e = OfflineEntry::withoutGlobalScopes()->where('type', 'count')->where('status', 'review')->sole();
        $this->as($this->admin);
        $this->post("offline/{$e->id}/apply", ['force' => 1])->assertSessionHasNoErrors();
        $this->assertSame(90.0, $counted());
        $this->post("counts/{$count->id}/post");
        $this->as($u);
        $this->assertSame('review', $send('80', 90));
    }
}
