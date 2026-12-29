<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Branch $jeddah;
    private Branch $aden;
    private Item $brake;
    private Item $filter;

    protected function setUp(): void
    {
        parent::setUp();
        $role = (new Role)->forceFill(['name' => 'مدير النظام', 'is_system' => true]);
        $role->save();
        $this->jeddah = Branch::create(['number' => 1, 'name' => 'جدة', 'country_code' => 'SA', 'currency_code' => 'SAR', 'tax_rate' => 15, 'is_active' => true]);
        $this->aden = Branch::create(['number' => 2, 'name' => 'عدن', 'country_code' => 'YE', 'currency_code' => 'YER', 'tax_rate' => 5, 'is_active' => true]);
        $this->admin = User::create(['name' => 'admin', 'username' => 'admin', 'password' => 'secret123', 'role_id' => $role->id, 'all_branches' => true, 'is_active' => true, 'must_change_password' => false])->fresh();
        $this->actingAs($this->admin)->get('/');
        $this->brake = Item::create(['code' => '04465-60280', 'name' => 'فحمات أمامية', 'unit_id' => 1, 'reorder_level' => 5, 'is_active' => true])->fresh();
        $this->filter = Item::create(['code' => 'OF-1', 'name' => 'فلتر زيت', 'unit_id' => 1, 'reorder_level' => 0, 'is_active' => true])->fresh();
    }

    private function wh(Branch $b): int
    {
        return DB::table('warehouses')->where('branch_id', $b->id)->min('id');
    }

    private function in(string $qty, string $cost, ?Item $item = null, ?Branch $branch = null, string $date = '2026-03-01')
    {
        return $this->post('adjustments', ['type' => 'in', 'warehouse_id' => $this->wh($branch ?? $this->jeddah), 'date' => $date, 'account_id' => Account::system('opening_balance')->id, 'lines' => [['item_id' => ($item ?? $this->brake)->id, 'quantity' => $qty, 'unit_cost' => $cost]]]);
    }

    private function out(string $qty, ?Item $item = null, array $extra = [])
    {
        return $this->post('adjustments', $extra + ['type' => 'out', 'warehouse_id' => $this->wh($this->jeddah), 'date' => '2026-03-02', 'account_id' => Account::system('inventory_difference')->id, 'lines' => [['item_id' => ($item ?? $this->brake)->id, 'quantity' => $qty]]]);
    }

    private function send(string $qty, int $to, array $extra = [])
    {
        return $this->post('transfers', $extra + ['warehouse_id' => $this->wh($this->jeddah), 'to_warehouse_id' => $to, 'date' => '2026-03-05', 'lines' => [['item_id' => $this->brake->id, 'quantity' => $qty]]]);
    }

    private function balance(Branch $b, ?Item $item = null): array
    {
        $r = DB::table('stock_balances')->where('warehouse_id', $this->wh($b))->where('item_id', ($item ?? $this->brake)->id)->first();

        return $r ? [(float) $r->quantity, (float) $r->value] : [0.0, 0.0];
    }

    private function ledger(Branch $b, string $key): float
    {
        return (float) DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->where('e.status', 'posted')
            ->where('l.branch_id', $b->id)->where('l.account_id', Account::system($key)->id)->sum(DB::raw('l.debit - l.credit'));
    }

    /** الشرط الأساسي: الرصيد = مجموع الحركات، وقيمته = حساب المخزون. */
    private function assertStockMatches(): void
    {
        foreach ([$this->jeddah, $this->aden] as $b) {
            $this->assertEqualsWithDelta($this->ledger($b, 'inventory'), (float) DB::table('stock_balances')->where('branch_id', $b->id)->sum('value'), 0.001);
        }
        $bad = DB::select('SELECT b.item_id FROM stock_balances b LEFT JOIN (SELECT warehouse_id, item_id, SUM(quantity) q, SUM(value) v FROM stock_movements GROUP BY warehouse_id, item_id) m USING (warehouse_id, item_id) WHERE b.quantity <> COALESCE(m.q, 0) OR b.value <> COALESCE(m.v, 0)');
        $this->assertSame([], $bad);
    }

    public function test_weighted_average_and_ledger_match(): void
    {
        $this->in('10', '100')->assertSessionHasNoErrors();
        $this->in('5', '130')->assertSessionHasNoErrors();
        $this->assertSame([15.0, 1650.0], $this->balance($this->jeddah));
        $this->out('4')->assertSessionHasNoErrors();
        $this->assertSame([11.0, 1210.0], $this->balance($this->jeddah));
        $this->assertSame(440.0, $this->ledger($this->jeddah, 'inventory_difference'));
        $this->assertStockMatches();
    }

    public function test_rounding_leaves_no_value_on_zero_stock(): void
    {
        $this->in('3', '33.333333');
        $this->out('1');
        $this->out('1');
        $this->out('1');
        $this->assertSame([0.0, 0.0], $this->balance($this->jeddah));
        $this->assertStockMatches();
    }

    public function test_stock_never_goes_negative_and_failed_document_leaves_nothing(): void
    {
        $this->in('2', '10');
        $this->in('5', '10', $this->filter);
        $docs = DB::table('stock_adjustments')->count();
        $this->post('adjustments', ['type' => 'out', 'warehouse_id' => $this->wh($this->jeddah), 'date' => '2026-03-02', 'account_id' => Account::system('inventory_difference')->id,
            'lines' => [['item_id' => $this->filter->id, 'quantity' => '1'], ['item_id' => $this->brake->id, 'quantity' => '2.001']]])->assertSessionHasErrors('stock');
        $this->assertSame([5.0, 50.0], $this->balance($this->jeddah, $this->filter));
        $this->assertSame($docs, DB::table('stock_adjustments')->count());
        $this->out('0')->assertSessionHasErrors('lines.0.quantity');
        $this->out('1', null, ['date' => '2099-01-01'])->assertSessionHasErrors('date');
        $this->assertStockMatches();
    }

    public function test_transfer_between_currencies(): void
    {
        $this->in('10', '100');
        $this->send('4', $this->wh($this->aden))->assertSessionHasNoErrors();
        $t = StockTransfer::sole();
        $this->assertSame('sent', $t->status);
        $this->assertSame([6.0, 600.0], $this->balance($this->jeddah));
        $this->assertSame([0.0, 0.0], $this->balance($this->aden));
        $this->assertSame(400.0, $this->ledger($this->jeddah, 'interbranch'));

        $this->post("transfers/{$t->id}/receive", ['date' => '2026-03-06'])->assertSessionHasErrors('stock');
        $this->post('rates', ['branch_id' => $this->aden->id, 'currency_code' => 'SAR', 'rate' => '410.5', 'effective_date' => '2026-03-01']);
        $this->post("transfers/{$t->id}/receive", ['date' => '2026-03-04'])->assertSessionHasErrors('stock');
        $this->post("transfers/{$t->id}/receive", ['date' => '2026-03-06'])->assertSessionHasNoErrors();
        $this->assertSame([4.0, 164200.0], $this->balance($this->aden));
        $this->assertSame(-164200.0, $this->ledger($this->aden, 'interbranch'));
        $this->post("transfers/{$t->id}/receive", ['date' => '2026-03-06'])->assertSessionHasErrors('stock');
        $this->post("transfers/{$t->id}/cancel", ['date' => '2026-03-06'])->assertSessionHasErrors('stock');
        $this->assertStockMatches();
    }

    public function test_cancelled_transfer_restores_source(): void
    {
        $this->in('10', '100');
        $this->send('4', $this->wh($this->aden));
        $this->post('transfers/'.StockTransfer::sole()->id.'/cancel', ['date' => '2026-03-06'])->assertSessionHasNoErrors();
        $this->assertSame([10.0, 1000.0], $this->balance($this->jeddah));
        $this->assertSame(0.0, $this->ledger($this->jeddah, 'interbranch'));
        $this->assertStockMatches();
    }

    public function test_move_inside_branch_is_immediate_without_entry(): void
    {
        $this->in('10', '100');
        $this->post('warehouses', ['branch_id' => $this->jeddah->id, 'name' => 'معرض', 'is_active' => 1])->assertSessionHasNoErrors();
        $second = DB::table('warehouses')->where('name', 'معرض')->value('id');
        $entries = JournalEntry::count();
        $this->send('3', $second)->assertSessionHasNoErrors();
        $this->assertSame('received', StockTransfer::sole()->status);
        $this->assertSame($entries, JournalEntry::count());
        $this->assertSame(3.0, (float) DB::table('stock_balances')->where('warehouse_id', $second)->value('quantity'));
        $this->put("warehouses/$second", ['name' => 'معرض'])->assertSessionHasErrors('is_active');
        $this->assertStockMatches();
    }

    public function test_count_adjusts_only_counted_items(): void
    {
        $this->in('10', '100');
        $this->in('20', '5', $this->filter);
        $this->post('counts', ['warehouse_id' => $this->wh($this->jeddah), 'date' => '2026-03-31', 'scope' => 'all'])->assertSessionHasNoErrors();
        $c = StockCount::sole();
        $lines = $c->lines()->pluck('id', 'item_id');
        $this->post("counts/{$c->id}/post")->assertSessionHasErrors('stock');
        $this->put("counts/{$c->id}", ['counted' => [$lines[$this->brake->id] => '8']])->assertSessionHasNoErrors();

        $this->out('1');
        $this->post("counts/{$c->id}/post")->assertSessionHasErrors('stock');
        $this->post("counts/{$c->id}/refresh")->assertSessionHasNoErrors();
        $this->post("counts/{$c->id}/post")->assertSessionHasNoErrors();
        $this->assertSame([8.0, 800.0], $this->balance($this->jeddah));
        $this->assertSame([20.0, 100.0], $this->balance($this->jeddah, $this->filter));
        $this->put("counts/{$c->id}", ['counted' => [$lines[$this->brake->id] => '1']])->assertForbidden();
        $this->post("counts/{$c->id}/post")->assertSessionHasErrors('stock');
        $this->assertStockMatches();
    }

    public function test_count_surplus_uses_last_cost_or_asks_for_it(): void
    {
        $this->in('2', '50');
        $this->out('2');
        $this->post('counts', ['warehouse_id' => $this->wh($this->jeddah), 'date' => '2026-03-31', 'scope' => 'all']);
        $c = StockCount::sole();
        $lines = $c->lines()->pluck('id', 'item_id');
        $this->put("counts/{$c->id}", ['counted' => [$lines[$this->brake->id] => '3', $lines[$this->filter->id] => '1']]);
        $this->post("counts/{$c->id}/post")->assertSessionHasErrors('stock');
        $this->put("counts/{$c->id}", ['counted' => [$lines[$this->filter->id] => '0']]);
        $this->post("counts/{$c->id}/post")->assertSessionHasNoErrors();
        $this->assertSame([3.0, 150.0], $this->balance($this->jeddah));
        $this->assertStockMatches();
    }

    public function test_closed_period_and_manual_entries_cannot_break_stock(): void
    {
        $this->in('10', '100');
        $doc = JournalEntry::sole();
        $this->post("journal/{$doc->id}/reverse", ['date' => '2026-03-20'])->assertSessionHasErrors('entry');
        $this->post('journal', ['branch_id' => $this->jeddah->id, 'date' => '2026-03-10', 'description' => 'x', 'action' => 'post', 'lines' => [['account_id' => Account::system('inventory')->id, 'debit' => '5'], ['account_id' => Account::system('cash')->id, 'credit' => '5']]])->assertSessionHasErrors('lines.0.account_id');
        $this->put('periods', ['branch_id' => $this->jeddah->id, 'closed_through' => '2026-03-31']);
        $this->out('1')->assertSessionHasErrors('entry');
        $this->in('1', '0')->assertSessionHasErrors('entry');
        $this->assertSame([10.0, 1000.0], $this->balance($this->jeddah));
        $this->assertStockMatches();
    }

    public function test_item_search_by_number_vehicle_and_alternatives(): void
    {
        $this->post('items', ['code' => 'BP-77', 'name' => 'فحمات بديلة', 'unit_id' => 1, 'category' => 'فرامل', 'is_active' => 1, 'alternatives' => '0446560280',
            'numbers' => [['number' => 'D 2228-8', 'brand' => 'Akebono'], ['number' => '']], 'vehicles' => [['make' => 'Toyota', 'model' => 'Land Cruiser', 'year_from' => 2008, 'year_to' => 2021]]])->assertSessionHasNoErrors();
        foreach (['d22288', 'bp77', 'cruiser', 'بديلة'] as $q) {
            $this->getJson('items/search?q='.urlencode($q))->assertJsonPath('0.code', 'BP-77');
        }
        $this->getJson('items/search?q=04465 60280')->assertJsonPath('0.code', '04465-60280');
        $this->get("items/{$this->brake->id}")->assertOk()->assertSee('BP-77');
        $this->post('items', ['code' => '0446560280', 'name' => 'x', 'unit_id' => 1])->assertSessionHasErrors('code');
        $this->post('items', ['code' => 'N1', 'name' => 'x', 'unit_id' => 1, 'alternatives' => 'NOPE'])->assertSessionHasErrors('alternatives');
        $this->in('3', '10');
        $this->get('items?low=1')->assertOk()->assertSee('04465-60280')->assertDontSee('OF-1');
    }

    public function test_branch_user_is_limited_to_his_stock(): void
    {
        $this->in('10', '100');
        $this->in('7', '9', null, $this->aden);
        $this->send('1', $this->wh($this->aden));
        $t = StockTransfer::sole();
        $role = Role::create(['name' => 'أمين']);
        $role->syncPermissions(['inventory.view', 'stock.adjust', 'stock.transfer', 'stock.count']);
        $u = User::create(['name' => 'u', 'username' => 'u', 'password' => 'secret123', 'role_id' => $role->id, 'all_branches' => false, 'is_active' => true, 'must_change_password' => false]);
        $u->branches()->sync([$this->aden->id]);
        $this->actingAs($u->fresh());

        $this->get('stock')->assertOk()->assertSee('عدن')->assertDontSee('جدة')->assertDontSee('63.00');
        $this->getJson('items/search?q=04465&warehouse_id='.$this->wh($this->jeddah))->assertJsonPath('0.stock', 0);
        $this->out('1')->assertNotFound();
        $this->send('1', $this->wh($this->aden))->assertNotFound();
        $this->get('adjustments/'.DB::table('stock_adjustments')->where('branch_id', $this->jeddah->id)->value('id'))->assertNotFound();
        $this->get("transfers/{$t->id}")->assertOk();
        $this->post("transfers/{$t->id}/cancel", ['date' => '2026-03-06'])->assertForbidden();
        $this->get('items/create')->assertForbidden();
        $this->get('warehouses')->assertForbidden();
        $this->post('counts', ['warehouse_id' => $this->wh($this->aden), 'date' => '2026-03-31', 'scope' => 'stock'])->assertSessionHasNoErrors();
        $this->post('counts/'.StockCount::sole()->id.'/post')->assertForbidden();
    }

    public function test_pages_open_in_both_languages(): void
    {
        $this->in('10', '100');
        $this->send('1', $this->wh($this->aden));
        $this->post('counts', ['warehouse_id' => $this->wh($this->jeddah), 'date' => '2026-03-31', 'scope' => 'all']);
        $c = StockCount::sole()->id;
        $pages = ['/', 'items', 'items/create', "items/{$this->brake->id}", "items/{$this->brake->id}/edit", 'stock', 'warehouses', 'warehouses/create', 'warehouses/'.$this->wh($this->jeddah).'/edit', 'adjustments', 'adjustments/create', 'adjustments/create?type=out', 'adjustments/'.DB::table('stock_adjustments')->value('id'),
            'transfers', 'transfers/create', 'transfers/'.StockTransfer::sole()->id, 'counts', 'counts/create', "counts/$c", "counts/$c/sheet", 'journal', 'journal/'.JournalEntry::min('id'), 'accounts', 'accounts/create', 'rates', 'periods', 'trial-balance', 'statement', 'branches', 'branches/create', 'users', 'users/create', 'roles', 'roles/create', 'settings', 'audit', 'password'];
        foreach (['ar', 'en'] as $locale) {
            $this->post('locale', ['locale' => $locale])->assertRedirect();
            $this->actingAs($this->admin->fresh());
            foreach ($pages as $page) {
                $html = $this->get($page)->assertOk()->assertSee('lang="'.$locale.'" dir="'.($locale === 'ar' ? 'rtl' : 'ltr').'"', false)->getContent();
                if ($locale === 'en') {
                    // لا يبقى في الواجهة الإنجليزية نص عربي غير بيانات المستخدم
                    $text = strip_tags(preg_replace('~<script.*?</script>|<bdi>.*?</bdi>~s', '', $html));
                    $text = str_replace(['جدة', 'عدن', 'فحمات أمامية', 'فلتر زيت'], '', $text);
                    $text = preg_replace('/(تحويل|إدخال مخزون) [^\n]*/u', '', $text); // بيان القيد محفوظ بالعربية
                    $this->assertDoesNotMatchRegularExpression('/[\x{0621}-\x{064A}]/u', $text, $page);
                }
            }
        }
    }
}
