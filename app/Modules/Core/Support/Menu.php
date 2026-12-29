<?php

namespace App\Modules\Core\Support;

use Illuminate\Support\Facades\Auth;

/**
 * القائمة الجانبية: الشاشات اليومية ظاهرة كلها دون طي أو تمرير.
 * التقارير والإعدادات تجتمع في صفحتين، حتى لا تطول القائمة عن شاشة اللابتوب.
 * كل رابط: [المسار، الاسم، الصلاحية، نمط المسارات التابعة، الوصف؟]
 */
class Menu
{
    public static function sidebar(): array
    {
        $hubs = [];
        foreach (['reports' => __('التقارير'), 'settings' => __('الإعدادات')] as $hub => $label) {
            if ($groups = self::hub($hub)) {
                $hubs[] = ["hub.$hub", $label, null, ["hub.$hub", ...array_merge(...array_map(fn ($g) => array_column($g, 3), array_values($groups)))]];
            }
        }

        return self::allowed([
            '' => [['home', __('الرئيسية'), null, 'home']],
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
            ],
            __('المحاسبة والإدارة') => [['journal.index', __('القيود اليومية'), 'journal.view', 'journal.*'], ...$hubs],
        ]);
    }

    /** صفحة تجمع روابطها مع وصف قصير لكل رابط. */
    public static function hub(string $hub): array
    {
        return self::allowed($hub === 'reports' ? [
            __('المبيعات والديون') => [
                ['reports.profit', __('أرباح المبيعات'), 'sales.profit', 'reports.profit', __('الربح حسب الصنف أو العميل أو الفرع أو البائع.')],
                [['reports.aging', 'customers'], __('أعمار ديون العملاء'), 'reports.financial', 'reports.aging', __('من تأخر في السداد، وكم يومًا.')],
                [['reports.aging', 'suppliers'], __('أعمار مستحقات الموردين'), 'reports.financial', 'reports.aging', __('ما عليك للموردين ومتى يستحق.')],
            ],
            __('التقارير المالية') => [
                ['reports.income', __('قائمة الدخل'), 'reports.financial', 'reports.income', __('الإيرادات والمصروفات وصافي الربح، بعمود لكل فرع.')],
                ['reports.balance', __('المركز المالي'), 'reports.financial', 'reports.balance', __('الأصول والالتزامات وحقوق الملكية، لكل فرع أو مجمعة.')],
                ['reports.tax', __('تقرير الضريبة'), 'reports.financial', 'reports.tax', __('ضريبة المبيعات والمشتريات والصافي المستحق.')],
                ['reports.trial-balance', __('ميزان المراجعة'), 'reports.view', 'reports.trial-balance', __('أرصدة كل الحسابات وحركتها خلال مدة.')],
                ['reports.statement', __('كشف حساب'), 'reports.view', 'reports.statement', __('حركة حساب واحد من دليل الحسابات.')],
            ],
        ] : [
            __('الشركة والمستخدمون') => [
                ['settings.edit', __('إعدادات الشركة'), 'settings.manage', 'settings.*', __('الاسم ونوع النشاط وعملة التقارير المجمعة.')],
                ['branches.index', __('الفروع'), 'branches.view', 'branches.*', __('بيانات كل فرع وبلده وعملته.')],
                ['warehouses.index', __('المستودعات'), 'warehouses.manage', 'warehouses.*', __('مستودعات كل فرع.')],
                ['users.index', __('المستخدمون'), 'users.view', 'users.*', __('حسابات الدخول وفروع كل مستخدم.')],
                ['roles.index', __('الأدوار والصلاحيات'), 'roles.manage', 'roles.*', __('ما يراه كل دور، وأقصى خصم له عند البيع.')],
            ],
            __('إعدادات المحاسبة') => [
                ['taxes.index', __('نسب الضريبة'), 'taxes.manage', 'taxes.*', __('النسبة لكل فرع وتاريخ سريانها.')],
                ['rates.index', __('أسعار الصرف'), 'rates.manage', 'rates.*', __('سعر كل عملة حسب الفرع والتاريخ.')],
                ['accounts.index', __('دليل الحسابات'), 'accounts.view', 'accounts.*', __('شجرة الحسابات المشتركة بين الفروع.')],
                ['periods.index', __('إقفال الفترات'), 'periods.manage', 'periods.*', __('منع التسجيل حتى تاريخ محدد في كل فرع.')],
            ],
            __('البيانات') => [
                ['import.show', __('استيراد من Excel'), 'import.manage', 'import.*', __('الأصناف والعملاء والموردون وأرصدتهم الافتتاحية.')],
                ['backup.show', __('النسخ الاحتياطي'), 'backup.manage', 'backup.*', __('تنزيل نسخة كاملة من بيانات النظام.')],
                ['audit.index', __('سجل العمليات'), 'audit.view', 'audit.*', __('من فعل ماذا ومتى.')],
            ],
        ]);
    }

    private static function allowed(array $groups): array
    {
        return array_filter(array_map(fn ($items) => array_values(array_filter($items, fn ($i) => ! $i[2] || Auth::user()->can($i[2]))), $groups));
    }
}
