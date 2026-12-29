<?php

namespace Tests\Feature;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\DocumentNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class CoreTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Branch $jeddah;
    private Branch $aden;

    protected function setUp(): void
    {
        parent::setUp();
        $system = (new Role)->forceFill(['name' => 'مدير النظام', 'is_system' => true]);
        $system->save();
        $this->jeddah = $this->branch(1, 'جدة', 'SA', 'SAR', 15);
        $this->aden = $this->branch(2, 'عدن', 'YE', 'YER', 5);
        $this->admin = $this->user('admin', $system, [], true);
        AuditLog::query()->withoutGlobalScopes()->toBase()->delete();
    }

    private function branch(int $n, string $name, string $country, string $currency, float $tax): Branch
    {
        return Branch::create(['number' => $n, 'name' => $name, 'country_code' => $country, 'currency_code' => $currency, 'tax_rate' => $tax, 'is_active' => true]);
    }

    private function role(string $name, array $permissions): Role
    {
        $role = Role::create(['name' => $name]);
        $role->syncPermissions($permissions);

        return $role;
    }

    private function user(string $username, Role $role, array $branches, bool $all = false, array $extra = []): User
    {
        $user = User::create($extra + ['name' => $username, 'username' => $username, 'password' => 'secret123', 'role_id' => $role->id, 'all_branches' => $all, 'is_active' => true, 'must_change_password' => false]);
        $user->branches()->sync(array_map(fn ($b) => $b->id, $branches));

        return $user->fresh();
    }

    public function test_setup_creates_company_then_closes(): void
    {
        $form = ['company_name' => 'شركة', 'business_type' => 'auto_parts', 'reporting_currency' => 'SAR', 'branch_name' => 'الرئيسي', 'country_code' => 'YE', 'name' => 'مدير', 'username' => 'boss', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'setup_key' => 'k'];
        $this->post('setup', $form)->assertNotFound();

        DB::table('audit_logs')->delete();
        User::query()->toBase()->delete();
        DB::table('warehouses')->delete();
        DB::table('tax_rates')->delete();
        Branch::query()->toBase()->delete();
        Role::query()->toBase()->delete();

        $this->post('setup', $form)->assertSessionHasErrors('setup_key');
        config(['erp.setup_key' => 'k']);
        $this->post('setup', $form)->assertRedirect(route('home'));
        $this->assertSame('YER', Branch::sole()->currency_code);
        $this->assertTrue(User::sole()->role->is_system);
        $this->assertAuthenticated();
        $this->post('setup', $form)->assertNotFound();
    }

    public function test_login_rejects_wrong_password_and_inactive_account(): void
    {
        $this->post('login', ['username' => 'admin', 'password' => 'bad'])->assertSessionHasErrors('username');
        $this->user('off', $this->role('r', []), [$this->jeddah], false, ['is_active' => false]);
        $this->post('login', ['username' => 'off', 'password' => 'secret123'])->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->post('login', ['username' => 'admin', 'password' => 'secret123'])->assertRedirect(route('home'));
        $this->assertAuthenticated();
    }

    public function test_login_is_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('login', ['username' => 'admin', 'password' => 'bad']);
        }
        $this->post('login', ['username' => 'admin', 'password' => 'secret123'])->assertStatus(429);
    }

    public function test_suspending_account_ends_open_session(): void
    {
        $u = $this->user('u', $this->role('r', []), [$this->jeddah]);
        $this->actingAs($u)->get('/')->assertOk();
        $u->update(['is_active' => false]);
        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_temporary_password_must_be_changed(): void
    {
        $u = $this->user('u', $this->role('r', []), [$this->jeddah], false, ['must_change_password' => true]);
        $this->actingAs($u)->get('/')->assertRedirect(route('password.edit'));
        $this->put('password', ['current_password' => 'secret123', 'password' => 'newpass99', 'password_confirmation' => 'newpass99'])->assertRedirect(route('home'));
        $this->get('/')->assertOk();
    }

    public function test_branch_user_sees_only_his_branch(): void
    {
        $role = $this->role('مدير فرع', ['branches.view', 'users.view', 'audit.view']);
        $jed = $this->user('jeduser', $role, [$this->jeddah]);
        $this->user('adenuser', $role, [$this->aden]);
        AuditLog::create(['action' => 'created', 'branch_id' => $this->jeddah->id, 'subject_label' => 'سري-جدة']);
        AuditLog::create(['action' => 'created', 'branch_id' => $this->aden->id, 'subject_label' => 'سري-عدن']);
        AuditLog::create(['action' => 'created', 'branch_id' => null, 'subject_label' => 'سري-عام']);

        $this->actingAs($jed);
        $html = $this->get('branches')->assertOk()->assertSee('جدة')->getContent();
        // «ساعدني» فيها الحروف نفسها
        $this->assertDoesNotMatchRegularExpression('/(?<!سا)عدن/u', $html);
        $this->get('users')->assertOk()->assertSee('jeduser')->assertDontSee('adenuser')->assertDontSee('admin');
        $this->get('audit')->assertOk();
        $this->assertSame(['سري-جدة'], AuditLog::whereNotNull('subject_label')->where('subject_label', 'like', 'سري%')->pluck('subject_label')->all());
        $this->post('current-branch', ['branch_id' => $this->aden->id])->assertForbidden();
    }

    public function test_user_without_any_active_branch_sees_no_branch_data(): void
    {
        $u = $this->user('u', $this->role('r', ['audit.view']), [$this->jeddah]);
        $this->jeddah->update(['is_active' => false]);
        $this->actingAs($u)->get('audit')->assertOk();
        $this->assertSame(0, AuditLog::count());
    }

    public function test_admin_switches_between_all_and_one_branch(): void
    {
        AuditLog::create(['action' => 'x', 'branch_id' => $this->jeddah->id]);
        AuditLog::create(['action' => 'x', 'branch_id' => $this->aden->id]);
        $this->actingAs($this->admin)->get('/');
        $this->assertSame(2, AuditLog::where('action', 'x')->count());
        $this->post('current-branch', ['branch_id' => $this->aden->id])->assertRedirect();
        $this->get('/');
        $this->assertSame(1, AuditLog::where('action', 'x')->count());
    }

    public function test_pages_are_denied_without_permission(): void
    {
        $this->actingAs($this->user('u', $this->role('r', []), [$this->jeddah]));
        foreach (['branches', 'branches/create', 'users', 'users/create', 'roles', 'settings', 'audit'] as $page) {
            $this->get($page)->assertForbidden();
        }
    }

    public function test_company_wide_permission_needs_all_branches(): void
    {
        $role = $this->role('r', ['branches.manage', 'roles.manage', 'settings.manage']);
        $this->actingAs($this->user('one', $role, [$this->jeddah]))->get('settings')->assertForbidden();
        $this->actingAs($this->user('all', $role, [], true))->get('settings')->assertOk();
    }

    public function test_branch_manager_cannot_escalate(): void
    {
        $manager = $this->role('مدير', ['users.view', 'users.manage']);
        $clerk = $this->role('بائع', []);
        $strong = $this->role('أقوى', ['users.view', 'users.manage', 'audit.view']);
        $actor = $this->user('actor', $manager, [$this->jeddah]);
        $both = $this->user('both', $clerk, [$this->jeddah, $this->aden]);
        $this->actingAs($actor);
        $base = ['name' => 'n', 'username' => 'newuser', 'password' => 'secret123', 'is_active' => 1];

        $this->post('users', $base + ['role_id' => $this->admin->role_id, 'branches' => [$this->jeddah->id]])->assertSessionHasErrors('role_id');
        $this->post('users', $base + ['role_id' => $strong->id, 'branches' => [$this->jeddah->id]])->assertSessionHasErrors('role_id');
        $this->post('users', $base + ['role_id' => $clerk->id, 'branches' => [$this->aden->id]])->assertSessionHasErrors('branches.0');
        $this->post('users', $base + ['role_id' => $clerk->id, 'all_branches' => 1])->assertSessionHasErrors('branches');
        $this->get("users/{$this->admin->id}/edit")->assertForbidden();
        $this->put("users/{$both->id}", $base + ['role_id' => $clerk->id, 'branches' => [$this->jeddah->id]])->assertForbidden();

        $this->post('users', $base + ['role_id' => $clerk->id, 'branches' => [$this->jeddah->id]])->assertRedirect(route('users.index'));
        $new = User::firstWhere('username', 'newuser');
        $this->assertFalse($new->all_branches);
        $this->assertTrue($new->must_change_password);
    }

    public function test_admin_cannot_lock_himself_out(): void
    {
        $this->actingAs($this->admin)->put("users/{$this->admin->id}", ['name' => 'admin', 'username' => 'admin', 'role_id' => $this->admin->role_id])->assertSessionHasErrors('role_id');
        $this->assertTrue($this->admin->fresh()->is_active);
        $this->get("roles/{$this->admin->role_id}/edit")->assertForbidden();
    }

    public function test_branch_and_role_forms_save(): void
    {
        $this->actingAs($this->admin);
        $data = ['number' => 3, 'name' => 'الدمام', 'country_code' => 'SA', 'currency_code' => 'SAR', 'tax_rate' => '15.00', 'is_active' => 1];
        $this->post('branches', $data)->assertRedirect(route('branches.index'));
        $this->post('branches', $data)->assertSessionHasErrors('number');
        $this->post('roles', ['name' => 'محاسب', 'permissions' => ['audit.view']])->assertRedirect();
        $role = Role::firstWhere('name', 'محاسب');
        $this->assertSame(['audit.view'], $role->permissions());
        $this->post('roles', ['name' => 'x', 'permissions' => ['hack']])->assertSessionHasErrors('permissions.0');
        $this->user('acc', $role, [$this->jeddah]);
        $this->delete("roles/{$role->id}")->assertSessionHasErrors('role');
        foreach (['/', 'branches', 'branches/create', "branches/{$this->aden->id}/edit", 'users', 'users/create', "users/{$this->admin->id}/edit", 'roles', 'roles/create', "roles/{$role->id}/edit", 'settings', 'audit', 'password'] as $page) {
            $this->get($page)->assertOk();
        }
    }

    public function test_audit_records_changes_without_passwords_and_is_append_only(): void
    {
        $this->actingAs($this->admin)->put("branches/{$this->aden->id}", ['number' => 2, 'name' => 'عدن', 'country_code' => 'YE', 'currency_code' => 'YER', 'phone' => '0777', 'is_active' => 1]);
        $log = AuditLog::where('action', 'updated')->sole();
        $this->assertNull($log->changes['old']['phone']);
        $this->assertSame('0777', $log->changes['new']['phone']);
        $this->assertSame($this->admin->id, $log->user_id);

        $this->put("users/{$this->admin->id}", ['name' => 'admin', 'username' => 'admin', 'role_id' => $this->admin->role_id, 'is_active' => 1, 'password' => 'another123'])->assertRedirect(route('users.index'));
        $this->assertStringNotContainsString('$2y$', (string) json_encode(AuditLog::pluck('changes')));

        $this->expectException(LogicException::class);
        $log->update(['action' => 'x']);
    }

    public function test_document_numbers_are_sequential_per_branch_and_year(): void
    {
        $n = app(DocumentNumber::class);
        DB::transaction(function () use ($n) {
            $this->assertSame('1-26-00001', $n->next($this->jeddah, 'invoice', 2026));
            $this->assertSame('1-26-00002', $n->next($this->jeddah, 'invoice', 2026));
            $this->assertSame('2-26-00001', $n->next($this->aden, 'invoice', 2026));
            $this->assertSame('1-27-00001', $n->next($this->jeddah, 'invoice', 2027));
        });
    }
}
