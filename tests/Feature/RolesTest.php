<?php

namespace Tests\Feature;

use App\Modules\Accounting\Models\Account;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\DefaultRoles;
use App\Modules\Core\Support\Menu;
use App\Modules\Inventory\Models\Item;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Delivery;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        (new Role)->forceFill(['name' => 'مدير النظام', 'is_system' => true])->save();
        $this->branch = Branch::create(['number' => 1, 'name' => 'جدة', 'country_code' => 'SA', 'currency_code' => 'SAR', 'tax_rate' => 15, 'is_active' => true]);
        DefaultRoles::install();
    }

    private function login(string $role): User
    {
        $r = Role::where('name', $role)->sole();
        $u = User::create(['name' => 'u', 'username' => uniqid('u'), 'password' => 'secret123', 'role_id' => $r->id, 'all_branches' => $r->is_system, 'is_active' => true, 'must_change_password' => false]);
        $u->branches()->sync([$this->branch->id]);
        $this->actingAs($u->fresh());
        $this->app->forgetScopedInstances();

        return $u;
    }

    public function test_install_keeps_edited_roles_and_uses_known_permissions(): void
    {
        foreach (DefaultRoles::all() as $r) {
            $this->assertSame([], array_diff($r['permissions'], Role::allPermissions()));
            $this->assertSame(count($r['permissions']), count(array_unique($r['permissions'])));
        }
        $role = Role::where('name', 'محاسب')->sole();
        $role->syncPermissions(['journal.view']);
        $manager = Role::where('name', 'مدير فرع')->sole();
        $manager->syncPermissions(['branches.view', 'users.view', 'audit.view']);
        DefaultRoles::install();
        $this->assertSame(7, Role::count());
        $this->assertSame(['journal.view'], $role->fresh()->permissions());
        $this->assertContains('sales.approve', $manager->fresh()->permissions());
    }

    /** كل رابط يظهر في قائمة الدور يفتح فعلًا، ولا يظهر ما لا يخصه. */
    public function test_every_menu_link_opens_for_each_role(): void
    {
        foreach (array_keys(DefaultRoles::all()) as $name) {
            $this->login($name);
            $this->get('/')->assertOk();
            $links = array_merge(...array_values(Menu::sidebar()), ...array_values(Menu::hub('reports')), ...array_values(Menu::hub('settings')));
            $this->assertGreaterThan(4, count($links), $name);
            foreach ($links as $l) {
                $this->get(route(...(array) $l[0]))->assertOk();
            }
        }
    }

    public function test_departments_work_together_without_seeing_costs(): void
    {
        $this->login('مدير النظام');
        $item = Item::create(['code' => 'A1', 'name' => 'فحمات', 'unit_id' => 1, 'reorder_level' => 0, 'is_active' => true, 'is_taxable' => true]);
        $wh = DB::table('warehouses')->value('id');
        $supplier = Supplier::create(['name' => 'مورد', 'credit_days' => 0, 'is_active' => true]);
        $this->put('prices', ['branch_id' => $this->branch->id, 'prices' => [$item->id => ['retail' => '100']]])->assertSessionHasNoErrors();
        $line = fn ($q, $p, $d = '') => [['item_id' => $item->id, 'quantity' => $q, 'unit_price' => $p, 'discount_percent' => $d]];

        $this->login('موظف مشتريات');
        $this->post('purchase-orders', ['branch_id' => $this->branch->id, 'supplier_id' => $supplier->id, 'date' => '2026-01-01', 'currency_code' => 'SAR', 'lines' => $line('10', '61.37')])->assertSessionHasNoErrors();
        $po = PurchaseOrder::sole();
        $this->post("purchase-orders/{$po->id}/status", ['status' => 'approved'])->assertForbidden();
        $this->login('مدير فرع');
        $this->post("purchase-orders/{$po->id}/status", ['status' => 'approved'])->assertSessionHasNoErrors();

        $this->login('أمين مستودع');
        $this->get("receipts/create?order={$po->id}")->assertOk()->assertDontSee('61.37');
        $this->post('receipts', ['order_id' => $po->id, 'warehouse_id' => $wh, 'date' => '2026-01-02', 'quantity' => [$po->lines->first()->id => '10']])->assertSessionHasNoErrors();
        $id = GoodsReceipt::sole()->id;
        foreach (['receipts', "receipts/$id", 'stock', "items/{$item->id}", '/'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('613.70')->assertDontSee('61.37');
        }
        $this->get("purchase-orders/{$po->id}")->assertForbidden();
        $this->get('sales-invoices')->assertForbidden();

        $this->login('موظف مبيعات');
        $this->post('customers', ['name' => 'ورشة', 'price_type' => 'wholesale', 'credit_limit' => '999999', 'credit_currency' => 'SAR', 'is_active' => '1'])->assertSessionHasNoErrors();
        $c = Customer::where('name', 'ورشة')->sole();
        $this->assertSame(['retail', null], [$c->price_type, $c->credit_limit]);
        $this->assertNull($this->get("items/search?q=A1&branch_id={$this->branch->id}")->json(0)['cost']);
        $sale = fn ($d) => $this->post('sales-invoices', ['branch_id' => $this->branch->id, 'warehouse_id' => $wh, 'customer_id' => $c->id, 'date' => '2026-01-03', 'due_date' => '2026-01-03', 'currency_code' => 'SAR', 'lines' => $line('1', '100', $d)]);
        $sale('6')->assertSessionHasErrors('price');
        $sale('5')->assertSessionHasNoErrors();
        $this->post('sales-orders', ['branch_id' => $this->branch->id, 'customer_id' => $c->id, 'date' => '2026-01-03', 'currency_code' => 'SAR', 'lines' => $line('2', '100', '12')])->assertSessionHasNoErrors();
        $so = SalesOrder::sole();
        $this->get('profit')->assertForbidden();
        $this->login('مدير فرع');
        $this->post("sales-orders/{$so->id}/status", ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->login('أمين مستودع');
        $this->post('deliveries', ['order_id' => $so->id, 'warehouse_id' => $wh, 'date' => '2026-01-04', 'quantity' => [$so->lines->first()->id => '2']])->assertSessionHasNoErrors();
        $this->get('deliveries/'.Delivery::latest('id')->value('id'))->assertOk()->assertDontSee('122.74');

        $this->login('محاسب');
        $this->post('journal', ['branch_id' => $this->branch->id, 'date' => '2026-01-05', 'description' => 'x', 'action' => 'post', 'lines' => [['account_id' => Account::system('bank')->id, 'debit' => '5'], ['account_id' => Account::system('cash')->id, 'credit' => '5']]])->assertSessionHasNoErrors();
        $this->get('income-statement')->assertOk();
        $sale('')->assertForbidden();
        $this->get('users')->assertForbidden();
    }
}
