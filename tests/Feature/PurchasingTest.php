<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\TaxRate;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\Item;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchasingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Branch $jeddah;
    private Branch $aden;
    private Item $a;
    private Item $b;
    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $role = (new Role)->forceFill(['name' => 'مدير النظام', 'is_system' => true]);
        $role->save();
        $this->jeddah = Branch::create(['number' => 1, 'name' => 'جدة', 'country_code' => 'SA', 'currency_code' => 'SAR', 'tax_rate' => 15, 'is_active' => true]);
        $this->aden = Branch::create(['number' => 2, 'name' => 'عدن', 'country_code' => 'YE', 'currency_code' => 'YER', 'tax_rate' => 5, 'is_active' => true]);
        $this->admin = User::create(['name' => 'admin', 'username' => 'admin', 'password' => 'secret123', 'role_id' => $role->id, 'all_branches' => true, 'is_active' => true, 'must_change_password' => false])->fresh();
        $this->actingAs($this->admin)->get('/');
        $this->a = Item::create(['code' => 'A1', 'name' => 'فحمات', 'unit_id' => 1, 'reorder_level' => 0, 'is_active' => true])->fresh();
        $this->b = Item::create(['code' => 'B1', 'name' => 'فلتر', 'unit_id' => 1, 'reorder_level' => 0, 'is_active' => true])->fresh();
        $this->supplier = Supplier::create(['name' => 'مورد أ', 'credit_days' => 30, 'is_active' => true])->fresh();
    }

    private function wh(Branch $b): int
    {
        return DB::table('warehouses')->where('branch_id', $b->id)->min('id');
    }

    private function direct(array $lines, array $extra = [], ?Branch $branch = null)
    {
        $branch ??= $this->jeddah;

        return $this->post('purchase-invoices', $extra + ['branch_id' => $branch->id, 'warehouse_id' => $this->wh($branch), 'supplier_id' => $this->supplier->id, 'supplier_number' => uniqid(), 'date' => '2026-03-10', 'due_date' => '2026-04-09', 'currency_code' => $branch->currency_code, 'lines' => $lines]);
    }

    private function ln(Item $i, string $q, string $p, string $tax = '15', string $d = ''): array
    {
        return ['item_id' => $i->id, 'quantity' => $q, 'unit_price' => $p, 'discount_percent' => $d, 'tax_rate' => $tax];
    }

    private function approvedOrder(array $lines, array $extra = []): PurchaseOrder
    {
        $this->post('purchase-orders', $extra + ['branch_id' => $this->jeddah->id, 'supplier_id' => $this->supplier->id, 'date' => '2026-03-01', 'currency_code' => 'SAR', 'lines' => $lines])->assertSessionHasNoErrors();
        $o = PurchaseOrder::latest('id')->first();
        $this->post("purchase-orders/{$o->id}/status", ['status' => 'approved'])->assertSessionHasNoErrors();

        return $o->fresh();
    }

    private function stock(Item $i, ?Branch $b = null): array
    {
        $r = DB::table('stock_balances')->where('warehouse_id', $this->wh($b ?? $this->jeddah))->where('item_id', $i->id)->first();

        return $r ? [(float) $r->quantity, (float) $r->value] : [0.0, 0.0];
    }

    private function ledger(string $key, ?Branch $b = null): float
    {
        return round((float) DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->where('e.status', 'posted')
            ->where('l.branch_id', ($b ?? $this->jeddah)->id)->where('l.account_id', Account::system($key)->id)->sum(DB::raw('l.debit - l.credit')), 2);
    }

    private function assertBooks(): void
    {
        foreach ([$this->jeddah, $this->aden] as $b) {
            $this->assertEqualsWithDelta($this->ledger('inventory', $b), (float) DB::table('stock_balances')->where('branch_id', $b->id)->sum('value'), 0.001, 'المخزون');
            $grni = DB::table('goods_receipt_lines as l')->join('goods_receipts as r', 'r.id', '=', 'l.goods_receipt_id')->where('r.branch_id', $b->id)->sum(DB::raw('l.value - l.invoiced_value'));
            $this->assertEqualsWithDelta(-$this->ledger('goods_received', $b), (float) $grni, 0.001, 'غير المفوتر');
        }
        $this->assertEquals(0, DB::table('journal_lines')->sum(DB::raw('debit - credit')));
        $this->assertSame(0, DB::table('journal_lines')->where('account_id', Account::system('payable')->id)->whereNull('party_id')->count());
        $bad = DB::select('SELECT b.item_id FROM stock_balances b LEFT JOIN (SELECT warehouse_id, item_id, SUM(quantity) q, SUM(value) v FROM stock_movements GROUP BY warehouse_id, item_id) m USING (warehouse_id, item_id) WHERE b.quantity <> COALESCE(m.q, 0) OR b.value <> COALESCE(m.v, 0)');
        $this->assertSame([], $bad);
    }

    public function test_direct_invoice_with_discounts_and_tax(): void
    {
        // 10×100 - 10% = 900، 5×20 = 100، خصم الفاتورة 50 يوزع 45 و 5
        $this->direct([$this->ln($this->a, '10', '100', '15', '10'), $this->ln($this->b, '5', '20', '0')], ['discount' => '50'])->assertSessionHasNoErrors();
        $i = PurchaseInvoice::sole();
        $this->assertSame(['1000.00', '50.00', '128.25', '1078.25'], [$i->subtotal, $i->discount, $i->tax, $i->total]);
        $this->assertSame([10.0, 855.0], $this->stock($this->a));
        $this->assertSame([5.0, 95.0], $this->stock($this->b));
        $this->assertSame([-1078.25, 128.25, 0.0], [$this->ledger('payable'), $this->ledger('vat_input'), $this->ledger('goods_received')]);
        $this->direct([$this->ln($this->a, '1', '1')], ['supplier_number' => $i->supplier_number])->assertSessionHasErrors('supplier_number');
        $this->direct([$this->ln($this->a, '1', '1')], ['discount' => '5'])->assertSessionHasErrors('purchase');
        $this->assertSame(1, GoodsReceipt::count());
        $this->assertBooks();
    }

    public function test_order_receipt_invoice_in_parts_with_price_difference(): void
    {
        $o = $this->approvedOrder([['item_id' => $this->a->id, 'quantity' => '10', 'unit_price' => '33.3333']]);
        $line = $o->lines->first()->id;
        $receive = fn ($q) => $this->post('receipts', ['order_id' => $o->id, 'warehouse_id' => $this->wh($this->jeddah), 'date' => '2026-03-05', 'quantity' => [$line => $q]]);
        $receive('6')->assertSessionHasNoErrors();
        $receive('5')->assertSessionHasErrors('purchase');
        $r = GoodsReceipt::sole();
        $this->assertSame([6.0, 200.0], $this->stock($this->a));
        $this->assertSame(-200.0, $this->ledger('goods_received'));
        $this->assertSame('approved', $o->fresh()->status);

        $inv = fn ($q, $p, $n) => $this->post('purchase-invoices', ['receipt_id' => $r->id, 'supplier_number' => $n, 'date' => '2026-03-08', 'due_date' => '2026-04-08', 'lines' => [['receipt_line_id' => $r->lines()->value('id'), 'quantity' => $q, 'unit_price' => $p, 'tax_rate' => '15']]]);
        $inv('4', '40', 'x1')->assertSessionHasNoErrors();
        $this->assertBooks();
        // 6 حبات: 200 + فرق (160 - 133.33)
        $this->assertSame([6.0, 226.67], $this->stock($this->a));
        $inv('3', '40', 'x2')->assertSessionHasErrors('purchase');
        $inv('2', '33.3333', 'x3')->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->ledger('goods_received'));
        $receive('4')->assertSessionHasNoErrors();
        $this->assertSame('received', $o->fresh()->status);
        $this->get("purchase-orders/{$o->id}/edit")->assertForbidden();
        $this->assertBooks();
    }

    public function test_price_difference_on_sold_goods_goes_to_cost_of_sales(): void
    {
        $o = $this->approvedOrder([['item_id' => $this->a->id, 'quantity' => '10', 'unit_price' => '100']]);
        $this->post('receipts', ['order_id' => $o->id, 'warehouse_id' => $this->wh($this->jeddah), 'date' => '2026-03-05', 'quantity' => [$o->lines->first()->id => '10']]);
        $this->post('adjustments', ['type' => 'out', 'warehouse_id' => $this->wh($this->jeddah), 'date' => '2026-03-06', 'account_id' => Account::system('cogs')->id, 'lines' => [['item_id' => $this->a->id, 'quantity' => '7']]])->assertSessionHasNoErrors();
        $r = GoodsReceipt::sole();
        $this->post('purchase-invoices', ['receipt_id' => $r->id, 'supplier_number' => 'x', 'date' => '2026-03-08', 'due_date' => '2026-03-08', 'lines' => [['receipt_line_id' => $r->lines()->value('id'), 'quantity' => '10', 'unit_price' => '110', 'tax_rate' => '0']]])->assertSessionHasNoErrors();
        $this->assertSame([3.0, 330.0], $this->stock($this->a));
        $this->assertSame(770.0, $this->ledger('cogs'));
        $this->assertBooks();
    }

    public function test_landed_cost_raises_item_cost(): void
    {
        $this->direct([$this->ln($this->a, '10', '90', '0'), $this->ln($this->b, '10', '10', '0')]);
        $r = GoodsReceipt::sole();
        $cash = Account::system('cash')->id;
        $this->post("receipts/{$r->id}/costs", ['date' => '2026-03-11', 'description' => 'شحن', 'amount' => '100', 'tax' => '15', 'payer' => "a:$cash"])->assertSessionHasNoErrors();
        $this->assertSame([[10.0, 990.0], [10.0, 110.0]], [$this->stock($this->a), $this->stock($this->b)]);
        $this->assertSame([-115.0, 15.0], [$this->ledger('cash'), $this->ledger('vat_input')]);
        $this->post("receipts/{$r->id}/costs", ['date' => '2026-03-11', 'description' => 'جمارك', 'amount' => '0.07', 'payer' => "s:{$this->supplier->id}"])->assertSessionHasNoErrors();
        $this->post("receipts/{$r->id}/costs", ['date' => '2026-03-12', 'description' => 'تصحيح', 'amount' => '-100', 'tax' => '-15', 'payer' => "a:$cash"])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->ledger('cash'));
        $this->post("receipts/{$r->id}/costs", ['date' => '2026-03-11', 'description' => 'x', 'amount' => '5', 'payer' => 'a:'.Account::system('inventory')->id])->assertSessionHasErrors('account_id');
        $this->assertBooks();
    }

    public function test_return_reduces_debt_and_stock(): void
    {
        $this->direct([$this->ln($this->a, '3', '33.33')]);
        $i = PurchaseInvoice::sole();
        $line = $i->lines()->value('id');
        $back = fn ($q) => $this->post('purchase-returns', ['invoice_id' => $i->id, 'date' => '2026-03-12', 'quantity' => [$line => $q]]);
        $back('1')->assertSessionHasNoErrors();
        $back('3')->assertSessionHasErrors('purchase');
        $this->assertBooks();
        $back('2')->assertSessionHasNoErrors();
        $this->assertSame(0.0, $i->fresh()->due());
        $this->assertSame([0.0, 0.0], $this->stock($this->a));
        $this->assertSame([0.0, 0.0], [$this->ledger('payable'), $this->ledger('vat_input')]);
        $this->assertBooks();
    }

    public function test_payment_allocation_and_cancel(): void
    {
        $this->direct([$this->ln($this->a, '1', '100', '0')]);
        $this->direct([$this->ln($this->a, '1', '200', '0')]);
        [$x, $y] = PurchaseInvoice::orderBy('id')->pluck('id')->all();
        $pay = fn ($amount, $alloc) => $this->post('payments', ['branch_id' => $this->jeddah->id, 'supplier_id' => $this->supplier->id, 'date' => '2026-03-15', 'currency_code' => 'SAR', 'account_id' => Account::system('bank')->id, 'amount' => $amount, 'allocations' => $alloc]);
        $pay('100', [$x => '101'])->assertSessionHasErrors('purchase');
        $pay('100', [$x => '100', $y => '1'])->assertSessionHasErrors('purchase');
        $pay('180', [$x => '100', $y => '50'])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 150.0], [PurchaseInvoice::find($x)->due(), PurchaseInvoice::find($y)->due()]);
        $this->assertSame([-120.0, -180.0], [$this->ledger('payable'), $this->ledger('bank')]);
        $p = SupplierPayment::sole();
        $this->post("payments/{$p->id}/cancel", ['date' => '2026-03-16'])->assertSessionHasNoErrors();
        $this->post("payments/{$p->id}/cancel", ['date' => '2026-03-16'])->assertSessionHasErrors('purchase');
        $this->assertSame([100.0, -300.0, 0.0], [PurchaseInvoice::find($x)->due(), $this->ledger('payable'), $this->ledger('bank')]);
        $this->assertBooks();
    }

    public function test_foreign_invoice_and_exchange_difference(): void
    {
        $this->direct([$this->ln($this->a, '3', '33.33', '5')], ['currency_code' => 'USD'], $this->aden)->assertSessionHasErrors('purchase');
        $this->direct([$this->ln($this->a, '3', '33.33', '5')], ['currency_code' => 'USD', 'exchange_rate' => '1540.125'], $this->aden)->assertSessionHasNoErrors();
        $i = PurchaseInvoice::sole();
        $this->assertSame('104.99', $i->total);
        $this->assertBooks();
        $this->post('payments', ['branch_id' => $this->aden->id, 'supplier_id' => $this->supplier->id, 'date' => '2026-03-15', 'currency_code' => 'USD', 'exchange_rate' => '1600', 'account_id' => Account::system('cash')->id, 'amount' => '104.99', 'allocations' => [$i->id => '104.99']])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->ledger('payable', $this->aden));
        $this->assertSame(-167984.0, $this->ledger('cash', $this->aden));
        $this->assertSame(round(167984 - 104.99 * 1540.125, 2), $this->ledger('exchange_difference', $this->aden));
        $this->assertBooks();
    }

    public function test_foreign_advance_allocated_later_released_by_return_and_cancelled(): void
    {
        $this->post('payments', ['branch_id' => $this->aden->id, 'supplier_id' => $this->supplier->id, 'date' => '2026-03-01', 'currency_code' => 'USD', 'exchange_rate' => '1500', 'account_id' => Account::system('cash')->id, 'amount' => '100'])->assertSessionHasNoErrors();
        $p = SupplierPayment::sole();
        $this->direct([$this->ln($this->a, '4', '20', '0')], ['currency_code' => 'USD', 'exchange_rate' => '1600'], $this->aden)->assertSessionHasNoErrors();
        $i = PurchaseInvoice::sole();
        $this->get("payments/{$p->id}")->assertOk()->assertSee($i->number);
        $give = fn ($v, $d = '2026-03-11') => $this->post("payments/{$p->id}/allocate", ['date' => $d, 'allocations' => [$i->id => $v]]);
        $give('81')->assertSessionHasErrors('purchase');
        $give('')->assertSessionHasErrors('purchase');
        $give('10', '2026-02-01')->assertSessionHasErrors('purchase');
        $give('80')->assertSessionHasNoErrors();
        $this->assertSame([0.0, 20.0], [$i->fresh()->due(), $p->fresh()->unallocated()]);
        // المتبقي في الحساب 20 دولارًا بسعر السند، والربح 80 × 100
        $this->assertSame([30000.0, -8000.0], [$this->ledger('payable', $this->aden), $this->ledger('exchange_difference', $this->aden)]);
        $this->post('purchase-returns', ['invoice_id' => $i->id, 'date' => '2026-03-12', 'quantity' => [$i->lines()->value('id') => '1']])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 40.0], [$i->fresh()->due(), $p->fresh()->unallocated()]);
        $this->assertSame([60000.0, -6000.0], [$this->ledger('payable', $this->aden), $this->ledger('exchange_difference', $this->aden)]);
        $this->assertBooks();
        $this->post("payments/{$p->id}/cancel", ['date' => '2026-03-16'])->assertSessionHasNoErrors();
        $this->assertSame([60.0, -96000.0, 0.0, 0.0], [$i->fresh()->due(), $this->ledger('payable', $this->aden), $this->ledger('cash', $this->aden), $this->ledger('exchange_difference', $this->aden)]);
        $give('10')->assertSessionHasErrors('purchase');
        $this->assertBooks();
    }

    public function test_tax_rate_changes_by_date_without_touching_old_documents(): void
    {
        $this->post('taxes', ['branches' => [$this->jeddah->id], 'rate' => '10', 'effective_date' => '2026-06-01'])->assertSessionHasNoErrors();
        $this->assertSame(['15.00', '10.00', '5.00'], [TaxRate::rateOn($this->jeddah->id, '2026-05-31'), TaxRate::rateOn($this->jeddah->id, '2026-06-01'), TaxRate::rateOn($this->aden->id, '2026-06-01')]);
        $this->direct([$this->ln($this->a, '1', '100')]);
        $this->post('taxes', ['branches' => [$this->jeddah->id], 'rate' => '20', 'effective_date' => '2026-01-01']);
        $this->assertSame('15.00', PurchaseInvoice::sole()->tax);
        $this->delete('taxes/'.TaxRate::where('rate', 10)->value('id'))->assertSessionHasErrors('tax');
        $this->post('taxes', ['branches' => [$this->jeddah->id], 'rate' => '7', 'effective_date' => '2099-01-01']);
        $this->delete('taxes/'.TaxRate::where('rate', 7)->value('id'))->assertSessionHasNoErrors();
        $this->post('taxes', ['branches' => [$this->jeddah->id], 'rate' => '101', 'effective_date' => '2026-01-01'])->assertSessionHasErrors('rate');
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'tax_deleted')->count());
    }

    public function test_manual_entry_on_suppliers_needs_a_name_and_reaches_statement(): void
    {
        $lines = [['account_id' => Account::system('opening_balance')->id, 'debit' => '500'], ['account_id' => Account::system('payable')->id, 'credit' => '500']];
        $entry = ['branch_id' => $this->jeddah->id, 'date' => '2026-01-01', 'description' => 'رصيد افتتاحي', 'action' => 'post'];
        $this->post('journal', $entry + ['lines' => $lines])->assertSessionHasErrors('lines.1.party_id');
        $lines[1]['party_id'] = $this->supplier->id;
        $this->post('journal', $entry + ['lines' => $lines])->assertSessionHasNoErrors();
        $this->direct([$this->ln($this->a, '1', '100')]);
        $this->get("suppliers/{$this->supplier->id}?from=2026-02-01&to=2026-12-01&currency=SAR")->assertOk()->assertSee('500.00')->assertSee('615.00');
        $this->get('suppliers')->assertOk()->assertSee('615.00');
        $this->assertBooks();
    }

    public function test_closed_period_and_branch_isolation(): void
    {
        $this->direct([$this->ln($this->a, '2', '100')]);
        $i = PurchaseInvoice::sole();
        $this->put('periods', ['branch_id' => $this->jeddah->id, 'closed_through' => '2026-03-31'])->assertSessionHasNoErrors();
        $this->direct([$this->ln($this->a, '1', '100')])->assertSessionHasErrors('entry');
        $this->post('purchase-returns', ['invoice_id' => $i->id, 'date' => '2026-03-20', 'quantity' => [$i->lines()->value('id') => '1']])->assertSessionHasErrors('entry');
        $this->assertSame(1, PurchaseInvoice::count());

        $role = Role::create(['name' => 'مشتريات']);
        $role->syncPermissions(['purchases.view', 'purchases.invoice', 'purchases.order', 'purchases.return', 'suppliers.view', 'payments.manage']);
        $u = User::create(['name' => 'u', 'username' => 'u', 'password' => 'secret123', 'role_id' => $role->id, 'all_branches' => false, 'is_active' => true, 'must_change_password' => false]);
        $u->branches()->sync([$this->aden->id]);
        $this->actingAs($u->fresh());
        $this->app->forgetScopedInstances();
        $this->get("purchase-invoices/{$i->id}")->assertNotFound();
        $this->post('purchase-returns', ['invoice_id' => $i->id, 'date' => '2026-04-20', 'quantity' => [1 => '1']])->assertNotFound();
        $this->direct([$this->ln($this->a, '1', '1')])->assertNotFound();
        $this->get('payments/create?invoice='.$i->id)->assertNotFound();
        $this->get("suppliers/{$this->supplier->id}")->assertOk()->assertDontSee('230.00');
        $this->get('taxes')->assertForbidden();
        $this->post('purchase-orders', ['branch_id' => $this->aden->id, 'supplier_id' => $this->supplier->id, 'date' => '2026-03-01', 'currency_code' => 'YER', 'lines' => [['item_id' => $this->a->id, 'quantity' => 1, 'unit_price' => 1]]])->assertSessionHasNoErrors();
        $this->post('purchase-orders/'.PurchaseOrder::sole()->id.'/status', ['status' => 'approved'])->assertForbidden();
    }

    public function test_pages_open_in_both_languages(): void
    {
        $o = $this->approvedOrder([['item_id' => $this->a->id, 'quantity' => '4', 'unit_price' => '10']]);
        $this->post('receipts', ['order_id' => $o->id, 'warehouse_id' => $this->wh($this->jeddah), 'date' => '2026-03-05', 'quantity' => [$o->lines->first()->id => '2']]);
        $open = GoodsReceipt::sole()->id;
        $this->direct([$this->ln($this->b, '5', '100')]);
        $i = PurchaseInvoice::sole();
        $this->post('receipts/'.$i->lines()->first()->receiptLine->goods_receipt_id.'/costs', ['date' => '2026-03-11', 'description' => 'freight', 'amount' => '9', 'payer' => 's:'.$this->supplier->id]);
        $this->post('purchase-returns', ['invoice_id' => $i->id, 'date' => '2026-03-12', 'quantity' => [$i->lines()->value('id') => '1']]);
        $this->post('payments', ['branch_id' => $this->jeddah->id, 'supplier_id' => $this->supplier->id, 'date' => '2026-03-15', 'currency_code' => 'SAR', 'account_id' => Account::system('bank')->id, 'amount' => '10', 'allocations' => [$i->id => '10']]);
        $this->post('purchase-orders', ['branch_id' => $this->jeddah->id, 'supplier_id' => $this->supplier->id, 'date' => '2026-03-01', 'currency_code' => 'USD', 'lines' => [['item_id' => $this->a->id, 'quantity' => 1, 'unit_price' => 1]]]);
        $draft = PurchaseOrder::where('status', 'draft')->value('id');
        $this->from('purchase-invoices')->get('purchase-invoices/create')->assertRedirect('purchase-invoices');
        $this->post('current-branch', ['branch_id' => $this->jeddah->id]);
        $pages = ['suppliers', 'suppliers/create', "suppliers/{$this->supplier->id}", "suppliers/{$this->supplier->id}/edit", 'purchase-orders', 'purchase-orders/create', "purchase-orders/{$o->id}", "purchase-orders/$draft/edit", 'receipts', "receipts/create?order={$o->id}", "receipts/$open", 'receipts/'.$i->lines()->first()->receiptLine->goods_receipt_id,
            'purchase-invoices', 'purchase-invoices?show=overdue', 'purchase-invoices/create', "purchase-invoices/create?receipt=$open", "purchase-invoices/{$i->id}", 'purchase-returns', "purchase-returns/create?invoice={$i->id}", 'purchase-returns/'.DB::table('purchase_returns')->value('id'), 'payments', "payments/create?invoice={$i->id}", 'payments/'.SupplierPayment::sole()->id, 'taxes', 'branches/'.$this->jeddah->id.'/edit', 'journal/create', 'journal/'.$i->journal_entry_id, "items/{$this->b->id}", 'roles/create', 'audit'];
        foreach (['ar', 'en'] as $locale) {
            $this->post('locale', ['locale' => $locale]);
            $this->actingAs($this->admin->fresh());
            foreach ($pages as $page) {
                $html = $this->get($page)->assertOk()->getContent();
                if ($locale === 'en') {
                    $text = str_replace(['جدة', 'عدن', 'فحمات', 'فلتر', 'مورد أ'], '', strip_tags(preg_replace('~<script.*?</script>~s', '', $html)));
                    $text = preg_replace('/(فاتورة شراء|مرتجع شراء|سند صرف|استلام بضاعة|freight على) [^\n]*/u', '', $text);
                    $this->assertDoesNotMatchRegularExpression('/[\x{0621}-\x{064A}]/u', str_replace("\u{627}\u{644}\u{639}\u{631}\u{628}\u{64A}\u{629}", '', html_entity_decode($text)), $page);
                }
            }
        }
    }
}
