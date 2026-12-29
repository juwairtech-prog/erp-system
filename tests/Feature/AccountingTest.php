<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Accounting\Services\LedgerReport;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Branch $jeddah;
    private Branch $aden;

    protected function setUp(): void
    {
        parent::setUp();
        $role = (new Role)->forceFill(['name' => 'مدير النظام', 'is_system' => true]);
        $role->save();
        $this->jeddah = Branch::create(['number' => 1, 'name' => 'جدة', 'country_code' => 'SA', 'currency_code' => 'SAR', 'tax_rate' => 15, 'is_active' => true]);
        $this->aden = Branch::create(['number' => 2, 'name' => 'عدن', 'country_code' => 'YE', 'currency_code' => 'YER', 'tax_rate' => 5, 'is_active' => true]);
        $this->admin = User::create(['name' => 'admin', 'username' => 'admin', 'password' => 'secret123', 'role_id' => $role->id, 'all_branches' => true, 'is_active' => true, 'must_change_password' => false])->fresh();
        $this->actingAs($this->admin)->get('/');
    }

    private function id(string $key): int
    {
        return Account::system($key)->id;
    }

    private function entry(array $lines, array $extra = [], ?Branch $branch = null): array
    {
        return $extra + ['branch_id' => ($branch ?? $this->jeddah)->id, 'date' => '2026-03-10', 'description' => 'قيد', 'action' => 'post', 'lines' => $lines];
    }

    private function simple(string $amount = '100', array $extra = [], ?Branch $branch = null): array
    {
        return $this->entry([['account_id' => $this->id('cash'), 'debit' => $amount], ['account_id' => $this->id('sales'), 'credit' => $amount]], $extra, $branch);
    }

    private function clerk(array $permissions, Branch $branch): User
    {
        $role = Role::create(['name' => 'r'.uniqid()]);
        $role->syncPermissions($permissions);
        $u = User::create(['name' => 'u', 'username' => uniqid('u'), 'password' => 'secret123', 'role_id' => $role->id, 'all_branches' => false, 'is_active' => true, 'must_change_password' => false]);
        $u->branches()->sync([$branch->id]);

        return $u->fresh();
    }

    public function test_balanced_entry_posts_with_branch_number(): void
    {
        $this->post('journal', $this->simple())->assertSessionHasNoErrors();
        $this->assertSame('1-26-00001', JournalEntry::sole()->number);
        $this->post('journal', $this->simple('5', [], $this->aden));
        $this->assertNotNull(JournalEntry::firstWhere('number', '2-26-00001'));
    }

    public function test_bad_entries_are_rejected_and_leave_nothing(): void
    {
        $c = $this->id('cash');
        $s = $this->id('sales');
        $group = Account::firstWhere('code', '11')->id;
        $this->post('journal', $this->entry([['account_id' => $c, 'debit' => '100'], ['account_id' => $s, 'credit' => '99.99']]))->assertSessionHasErrors('entry');
        $this->post('journal', $this->entry([['account_id' => $c, 'debit' => '100', 'credit' => '100'], ['account_id' => $s, 'credit' => '0']]))->assertSessionHasErrors('entry');
        $this->post('journal', $this->entry([['account_id' => $group, 'debit' => '1'], ['account_id' => $s, 'credit' => '1']]))->assertSessionHasErrors('lines.0.account_id');
        $this->post('journal', $this->entry([['account_id' => $c, 'debit' => '-1'], ['account_id' => $s, 'credit' => '-1']]))->assertSessionHasErrors('lines.0.debit');
        $this->post('journal', $this->entry([['account_id' => $c, 'debit' => '1.005'], ['account_id' => $s, 'credit' => '1.005']]))->assertSessionHasErrors('lines.0.debit');
        $this->post('journal', $this->entry([['account_id' => $c, 'debit' => '1']]))->assertSessionHasErrors('lines');
        $this->assertSame(0, JournalEntry::count());
        $this->post('journal', $this->simple());
        $this->assertSame('1-26-00001', JournalEntry::sole()->number);
    }

    public function test_draft_is_editable_then_posted_entry_is_final(): void
    {
        $this->post('journal', $this->simple('100', ['action' => 'draft']));
        $e = JournalEntry::sole();
        $this->assertNull($e->number);
        $this->assertTrue(app(LedgerReport::class)->trialBalance('SAR', '2026-01-01', '2026-12-31')->isEmpty());
        $this->put("journal/{$e->id}", $this->simple('250', ['action' => 'draft']))->assertSessionHasNoErrors();
        $this->post("journal/{$e->id}/post")->assertSessionHasNoErrors();
        $this->assertSame('250.00', $e->fresh()->lines[0]->debit);

        $this->get("journal/{$e->id}/edit")->assertForbidden();
        $this->put("journal/{$e->id}", $this->simple('1'))->assertSessionHasErrors('entry');
        $this->delete("journal/{$e->id}")->assertSessionHasErrors('entry');
        $this->post("journal/{$e->id}/post")->assertSessionHasErrors('entry');
        $this->assertSame('250.00', $e->fresh()->lines[0]->debit);
        $this->expectException(LogicException::class);
        $e->fresh()->update(['description' => 'x']);
    }

    public function test_reversal_cancels_the_effect_once(): void
    {
        $this->post('journal', $this->simple());
        $e = JournalEntry::sole();
        $this->post("journal/{$e->id}/reverse", ['date' => '2026-03-01'])->assertSessionHasErrors('entry');
        $this->post("journal/{$e->id}/reverse", ['date' => '2026-03-20'])->assertSessionHasNoErrors();
        $this->post("journal/{$e->id}/reverse", ['date' => '2026-03-21'])->assertSessionHasErrors('entry');
        $this->assertSame(2, JournalEntry::count());
        $rows = app(LedgerReport::class)->trialBalance('SAR', '2026-01-01', '2026-12-31');
        $this->assertSame(0.0, (float) $rows->sum(fn ($r) => abs($r->closing)));
    }

    public function test_foreign_currency_is_converted_and_rate_is_frozen(): void
    {
        $lines = [['account_id' => $this->id('bank'), 'debit' => '100', 'currency_code' => 'USD'], ['account_id' => $this->id('sales'), 'credit' => '375.50']];
        $this->post('journal', $this->entry($lines))->assertSessionHasErrors('entry');
        $rate = ['branch_id' => $this->jeddah->id, 'currency_code' => 'USD', 'rate' => '3.755'];
        $this->post('rates', $rate + ['effective_date' => '2026-03-01'])->assertSessionHasNoErrors();
        $this->post('rates', ['rate' => '3.8', 'effective_date' => '2026-04-01'] + $rate);
        $this->post('journal', $this->entry($lines))->assertSessionHasNoErrors();
        $line = JournalLine::where('currency_code', 'USD')->sole();
        $this->assertSame(['100.00', '375.50', '3.75500000'], [$line->foreign_debit, $line->debit, $line->exchange_rate]);
        $this->post('rates', ['rate' => '9', 'effective_date' => '2026-03-01'] + $rate);
        $this->assertSame('375.50', $line->fresh()->debit);
        $this->post('rates', ['currency_code' => 'SAR', 'effective_date' => '2026-03-01'] + $rate)->assertSessionHasErrors('currency_code');
    }

    public function test_closed_period_blocks_posting_for_that_branch_only(): void
    {
        $close = ['branch_id' => $this->jeddah->id, 'closed_through' => '2026-03-31'];
        $this->post('journal', $this->simple('1', ['action' => 'draft']));
        $this->put('periods', $close)->assertSessionHasErrors('closed_through');
        $e = JournalEntry::sole();
        $this->post("journal/{$e->id}/post");
        $this->put('periods', $close)->assertSessionHasNoErrors();
        $this->post('journal', $this->simple())->assertSessionHasErrors('entry');
        $this->post("journal/{$e->id}/reverse", ['date' => '2026-03-31'])->assertSessionHasErrors('entry');
        $this->post("journal/{$e->id}/reverse", ['date' => '2026-04-01'])->assertSessionHasNoErrors();
        $this->post('journal', $this->simple('7', [], $this->aden))->assertSessionHasNoErrors();
    }

    public function test_trial_balance_and_statement_agree(): void
    {
        $this->post('journal', $this->simple('1000', ['date' => '2026-01-15']));
        $this->post('journal', $this->simple('0.10', ['date' => '2026-02-01']));
        $this->post('journal', $this->simple('0.20', ['date' => '2026-02-28']));
        $this->post('journal', $this->simple('5000', ['date' => '2026-02-10'], $this->aden));
        $report = app(LedgerReport::class);
        $rows = $report->trialBalance('SAR', '2026-02-01', '2026-02-28');
        $cash = $rows->first(fn ($r) => $r->account->system_key === 'cash');
        $this->assertSame([1000.0, 0.3, 1000.3], [$cash->opening, $cash->debit, $cash->closing]);
        $this->assertEqualsWithDelta(0, $rows->sum('closing'), 0.001);
        $st = $report->statement(Account::system('cash'), 'SAR', '2026-02-01', '2026-02-28');
        $this->assertSame([1000.0, 1000.3, 2], [$st['opening'], $st['closing'], $st['rows']->count()]);
        $this->assertSame(5000.0, $report->trialBalance('YER', '2026-01-01', '2026-12-31')->first()->debit);
    }

    public function test_branch_user_cannot_reach_other_branch_entries(): void
    {
        $this->post('journal', $this->simple('777', ['action' => 'draft'], $this->aden));
        $e = JournalEntry::sole();
        $this->actingAs($this->clerk(['journal.view', 'journal.create', 'journal.post', 'reports.view', 'rates.manage', 'periods.manage'], $this->jeddah));
        $this->app->forgetScopedInstances();
        $this->get("journal/{$e->id}")->assertNotFound();
        $this->get("journal/{$e->id}/edit")->assertNotFound();
        $this->post("journal/{$e->id}/post")->assertNotFound();
        $this->delete("journal/{$e->id}")->assertNotFound();
        $this->post('journal', $this->simple('1', [], $this->aden))->assertNotFound();
        $this->post('rates', ['branch_id' => $this->aden->id, 'currency_code' => 'USD', 'rate' => 1, 'effective_date' => '2026-01-01'])->assertNotFound();
        $this->put('periods', ['branch_id' => $this->aden->id, 'closed_through' => '2026-01-01'])->assertNotFound();
        $this->get('journal')->assertOk()->assertDontSee('777.00');
        $this->get('trial-balance?currency=YER')->assertOk()->assertDontSee('777.00');
        $this->assertSame('draft', DB::table('journal_entries')->value('status'));
    }

    public function test_permission_to_draft_does_not_allow_posting(): void
    {
        $this->actingAs($this->clerk(['journal.view', 'journal.create'], $this->jeddah));
        $this->post('journal', $this->simple())->assertSessionHasNoErrors();
        $this->assertSame('draft', DB::table('journal_entries')->value('status'));
        $this->post('journal/'.DB::table('journal_entries')->value('id').'/post')->assertForbidden();
        foreach (['accounts', 'accounts/create', 'rates', 'periods', 'trial-balance', 'statement'] as $page) {
            $this->get($page)->assertForbidden();
        }
    }

    public function test_used_and_system_accounts_keep_their_place(): void
    {
        $parent = Account::firstWhere('code', '52');
        $data = ['name' => 'قرطاسية', 'code' => '5210', 'parent_id' => $parent->id, 'is_active' => 1];
        $this->post('accounts', $data)->assertSessionHasNoErrors();
        $this->post('accounts', $data)->assertSessionHasErrors('code');
        $a = Account::firstWhere('code', '5210');
        $this->assertSame('expense', $a->type);
        $this->post('journal', $this->entry([['account_id' => $a->id, 'debit' => '5'], ['account_id' => $this->id('cash'), 'credit' => '5']]));
        $this->put("accounts/{$a->id}", ['name' => 'قرطاسية ومطبوعات', 'code' => '1999', 'parent_id' => Account::firstWhere('code', '11')->id, 'is_group' => 1, 'is_active' => 1]);
        $a->refresh();
        $this->assertSame(['قرطاسية ومطبوعات', '5210', 'expense', false], [$a->name, $a->code, $a->type, $a->is_group]);
        $this->put('accounts/'.$this->id('cash'), ['name' => 'النقدية']);
        $this->assertTrue(Account::system('cash')->is_active);
        $this->put("accounts/{$parent->id}", ['name' => 'x', 'code' => '52', 'parent_id' => $parent->id, 'is_group' => 1, 'is_active' => 1])->assertSessionHasErrors('parent_id');
    }

    public function test_branch_currency_is_locked_after_entries(): void
    {
        $data = ['number' => 1, 'name' => 'جدة 2', 'country_code' => 'SA', 'currency_code' => 'SAR', 'tax_rate' => '15', 'is_active' => 1];
        $this->post('journal', $this->simple());
        $this->put("branches/{$this->jeddah->id}", ['currency_code' => 'USD'] + $data)->assertSessionHasErrors('currency_code');
        $this->put("branches/{$this->jeddah->id}", $data)->assertSessionHasNoErrors();
        $this->assertSame(['جدة 2', 'SAR'], [$this->jeddah->fresh()->name, $this->jeddah->fresh()->currency_code]);
    }

    public function test_pages_open(): void
    {
        $this->get('journal/create')->assertRedirect(route('journal.index'));
        $this->post('journal', $this->simple());
        $this->post('journal', $this->simple('9', ['action' => 'draft']));
        [$posted, $draft] = JournalEntry::orderBy('id')->pluck('id');
        $this->post('current-branch', ['branch_id' => $this->jeddah->id]);
        foreach (['accounts', 'accounts/create', 'accounts/1/edit', 'accounts/'.$this->id('cash').'/edit', 'journal', 'journal/create', "journal/$posted", "journal/$draft", "journal/$draft/edit", 'rates', 'periods', 'trial-balance', 'statement', 'statement?account_id='.$this->id('cash'), 'audit'] as $page) {
            $this->get($page)->assertOk();
        }
    }
}
