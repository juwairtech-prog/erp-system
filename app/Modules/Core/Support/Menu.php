<?php

namespace App\Modules\Core\Support;

use App\Modules\Platform\Services\Tenancy;
use App\Modules\Reports\Services\Dashboards;
use Illuminate\Support\Facades\Auth;

/** القائمة الجانبية: أقسام رئيسية تفتح شاشاتها. كل رابط: [المسار، الاسم، الصلاحية، نمط المسارات التابعة]. */
class Menu
{
    /** @return list<array{title: string, items: list<array>}> أقسام المستخدم الحالي فقط */
    public static function groups(): array
    {
        $groups = [
            __('مكتبي') => [
                ['me', __('حسابي'), 'me.see', ['me', 'me.*']],
                ['requests.index', __('طلباتي'), 'me.see', ['requests.index', 'requests.create', 'requests.show']],
                ['offline.index', __('العمل دون اتصال'), 'work.offline', 'offline.*'],
                ['chat.index', __('المحادثات'), null, 'chat.*'],
                ['messages.index', __('الرسائل'), null, 'messages.*'],
                ['assistant', __('المساعد'), null, 'assistant'],
                ['letters.index', __('خطابات الشركة'), 'letters.manage', 'letters.*'],
                ['emails.index', __('البريد الإلكتروني'), 'mail.send', 'emails.*'],
            ],
            __('لوحات المتابعة') => [
                ['dashboards.owner', __('لوحة المالك'), 'reports.owner', 'dashboards.owner'],
                ...array_map(fn ($k, $d) => [['dashboards.show', $k], __($d[1]), $d[0], 'dashboards.show'], array_keys(Dashboards::ALL), Dashboards::ALL),
            ],
            __('المبيعات') => [
                ['sales-invoices.index', __('فواتير البيع'), 'sales.view', 'sales-invoices.*'],
                ['sales-orders.index', __('العروض والطلبات'), 'sales.view', 'sales-orders.*'],
                ['deliveries.index', __('تسليم البضاعة'), 'deliveries.see', 'deliveries.*'],
                ['sales-returns.index', __('مرتجعات البيع'), 'sales.view', 'sales-returns.*'],
                ['collections.index', __('سندات القبض'), 'collections.manage', 'collections.*'],
                ['customers.index', __('العملاء'), 'customers.view', 'customers.*'],
                ['prices.index', __('أسعار البيع'), 'prices.manage', 'prices.*'],
            ],
            __('المشتريات') => [
                ['purchase-invoices.index', __('فواتير الشراء'), 'purchases.view', 'purchase-invoices.*'],
                ['purchase-orders.index', __('أوامر الشراء'), 'purchases.view', 'purchase-orders.*'],
                ['receipts.index', __('استلام البضاعة'), 'receipts.see', 'receipts.*'],
                ['purchase-returns.index', __('مرتجعات الشراء'), 'purchases.view', 'purchase-returns.*'],
                ['payments.index', __('سندات الصرف'), 'payments.manage', 'payments.*'],
                ['suppliers.index', __('الموردون'), 'suppliers.view', 'suppliers.*'],
            ],
            __('المخزون') => [
                ['items.index', __('الأصناف'), 'inventory.view', 'items.*'],
                ['stock.index', __('أرصدة المخزون'), 'inventory.view', 'stock.*'],
                ['adjustments.index', __('إدخال وإخراج'), 'stock.adjust', 'adjustments.*'],
                ['transfers.index', __('التحويلات'), 'stock.transfer', 'transfers.*'],
                ['counts.index', __('الجرد'), 'stock.count', 'counts.*'],
                ['warehouses.index', __('المستودعات'), 'warehouses.manage', 'warehouses.*'],
            ],
            __('الموارد البشرية') => [
                ['employees.index', __('الموظفون'), 'hr.view', 'employees.*'],
                ['attendance.index', __('الحضور'), 'hr.attendance', 'attendance.*'],
                ['requests.review', __('طلبات الموظفين'), 'hr.requests', 'requests.review'],
                ['leaves.index', __('الإجازات'), 'hr.leaves', 'leaves.*'],
                ['advances.index', __('السلف'), 'hr.advances', 'advances.*'],
                ['payrolls.index', __('الرواتب'), 'hr.payroll', 'payrolls.*'],
            ],
            __('المحاسبة') => [
                ['journal.index', __('القيود اليومية'), 'journal.view', 'journal.*'],
                ['accounts.index', __('دليل الحسابات'), 'accounts.view', 'accounts.*'],
                ['taxes.index', __('نسب الضريبة'), 'taxes.manage', 'taxes.*'],
                ['rates.index', __('أسعار الصرف'), 'rates.manage', 'rates.*'],
                ['periods.index', __('إقفال الفترات'), 'periods.manage', 'periods.*'],
            ],
            __('التقارير') => [
                ['reports.income', __('قائمة الدخل'), 'reports.financial', 'reports.income'],
                ['reports.balance', __('المركز المالي'), 'reports.financial', 'reports.balance'],
                ['reports.profit', __('أرباح المبيعات'), 'sales.profit', 'reports.profit'],
                [['reports.aging', 'customers'], __('أعمار الديون'), 'reports.financial', 'reports.aging'],
                ['reports.tax', __('تقرير الضريبة'), 'reports.financial', 'reports.tax'],
                ['reports.trial-balance', __('ميزان المراجعة'), 'reports.view', 'reports.trial-balance'],
                ['reports.statement', __('كشف حساب'), 'reports.view', 'reports.statement'],
            ],
            __('الإعدادات') => [
                ['settings.edit', __('بيانات الشركة'), 'settings.manage', 'settings.*'],
                ['integrations', __('التكاملات'), 'settings.manage', 'integrations*'],
                ['templates.index', __('قوالب ومهارات المساعد'), 'settings.manage', ['templates.*', 'skills.*']],
                ['branches.index', __('الفروع'), 'branches.view', 'branches.*'],
                ['users.index', __('المستخدمون'), 'users.view', 'users.*'],
                ['roles.index', __('الأدوار والصلاحيات'), 'roles.manage', 'roles.*'],
                ['import.show', __('استيراد من Excel'), 'import.manage', 'import.*'],
                ['backup.show', __('النسخ الاحتياطي'), 'backup.manage', 'backup.*'],
                ['audit.index', __('سجل العمليات'), 'audit.view', 'audit.*'],
            ],
        ];
        $user = Auth::user();
        if (! app(Tenancy::class)->company()?->isOwner()) {
            $groups[__('الإعدادات')][] = ['subscription', __('اشتراكنا'), 'settings.manage', 'subscription'];
        }

        return array_filter(array_map(fn ($items) => array_values(array_filter($items, fn ($i) => ! $i[2] || $user->can($i[2]))), $groups));
    }
}
