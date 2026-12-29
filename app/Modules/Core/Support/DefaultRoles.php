<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\Role;

/** أدوار جاهزة لأقسام الشركة. نقطة بداية يعدلها مدير النظام كما يريد. */
class DefaultRoles
{
    /** @return array<string, array{discount: int, permissions: list<string>}> */
    public static function all(): array
    {
        $sales = ['customers.view', 'customers.manage', 'sales.view', 'sales.order', 'sales.invoice', 'collections.manage'];
        $purchases = ['suppliers.view', 'suppliers.manage', 'purchases.view', 'purchases.order', 'purchases.invoice', 'purchases.return'];
        $store = ['inventory.view', 'stock.transfer', 'stock.count', 'purchases.receive', 'sales.deliver'];

        return [
            // كل الصلاحيات عدا إدارة الدخول والنسخة الاحتياطية الكاملة
            'المدير العام' => ['discount' => 100, 'permissions' => array_values(array_diff(Role::allPermissions(), ['users.manage', 'roles.manage', 'backup.manage', 'reports.owner']))],
            // يرى كل شيء، ولا يغير المستندات
            'المالك' => ['discount' => 0, 'permissions' => ['reports.owner', 'reports.financial', 'reports.view', 'sales.view', 'sales.profit', 'customers.view', 'purchases.view', 'suppliers.view', 'inventory.view', 'inventory.cost', 'hr.view', 'accounts.view', 'journal.view', 'branches.view', 'users.view', 'audit.view', 'messages.all']],
            'مدير فرع' => ['discount' => 15, 'permissions' => [...$sales, ...$purchases, ...$store, 'sales.approve', 'sales.return', 'sales.credit', 'sales.profit', 'prices.manage', 'purchases.approve', 'payments.manage',
                'items.manage', 'inventory.cost', 'stock.adjust', 'stock.count_post', 'journal.view', 'reports.view', 'reports.financial', 'branches.view', 'users.view', 'audit.view', 'hr.view', 'hr.attendance', 'hr.leaves', 'letters.manage', 'messages.all']],
            'موظف مبيعات' => ['discount' => 5, 'permissions' => [...$sales, 'inventory.view']],
            'موظف مشتريات' => ['discount' => 0, 'permissions' => [...$purchases, 'inventory.view', 'items.manage']],
            'أمين مستودع' => ['discount' => 0, 'permissions' => $store],
            'محاسب' => ['discount' => 0, 'permissions' => ['accounts.view', 'journal.view', 'journal.create', 'journal.post', 'rates.manage', 'taxes.manage', 'periods.manage', 'reports.view', 'reports.financial',
                'payments.manage', 'collections.manage', 'customers.view', 'suppliers.view', 'sales.view', 'sales.profit', 'purchases.view', 'purchases.invoice', 'inventory.view', 'inventory.cost',
                'hr.view', 'hr.advances', 'hr.payroll', 'hr.payroll_post']],
            // يعد المسير، ويصرفه المحاسب
            'موظف موارد بشرية' => ['discount' => 0, 'permissions' => ['hr.view', 'hr.manage', 'hr.attendance', 'hr.leaves', 'hr.payroll', 'hr.requests', 'letters.manage', 'mail.send', 'messages.all']],
            // حسابه وطلباته ورسائله فقط
            'موظف' => ['discount' => 0, 'permissions' => []],
        ];
    }

    /** يضيف الناقص فقط. دور عدّله المدير لا يُمس. */
    public static function install(): void
    {
        foreach (self::all() as $name => $r) {
            $role = Role::where('name', $name)->first();
            $untouched = $role && $name === 'مدير فرع' && $role->permissions() === ['audit.view', 'branches.view', 'users.view'];
            if (! $role || $untouched) {
                $role ??= new Role(['name' => $name]);
                $role->fill(['max_discount' => $r['discount']])->save();
                $role->syncPermissions($r['permissions']);
            }
        }
    }
}
