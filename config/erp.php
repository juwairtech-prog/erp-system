<?php

/*
| الصلاحيات معرّفة هنا فقط. كل مرحلة جديدة تضيف مجموعتها إلى هذه القائمة.
| company_wide: صلاحيات تمس الشركة كلها، فلا تعمل إلا لمن يصل إلى جميع الفروع.
*/
return [
    // مفتاح يُطلب عند الإعداد الأول على استضافة عامة
    'setup_key' => env('SETUP_KEY'),

    // قاعدة كل شركة جديدة: البادئة ثم رقمها
    'company_database_prefix' => env('DB_DATABASE', 'erp').'_c',

    // نسخة للتجربة قبل التحديث: شريط تنبيه، ولا تظهر في محركات البحث
    'staging' => (bool) env('ERP_STAGING', false),

    // مجلد دائم على الخادم للمرفقات والنسخ. الفارغ يعني أنه غير متاح
    'files_path' => env('ERP_FILES_PATH'),

    // فعّله على خادم الشركة نفسها فقط، ليتصل النظام بأجهزة داخل شبكتها
    'allow_private_hosts' => (bool) env('ERP_ALLOW_PRIVATE_HOSTS', false),

    // على خادم شركة مستقلة: مجلد مشترك مع برنامج التحديث، وعنوان آخر إصدار عند المزود
    'update_dir' => env('ERP_UPDATE_DIR'),
    'update_url' => env('ERP_UPDATE_URL', 'https://erp-system-production-e2c0422b.up.railway.app/version.json'),

    'permissions' => [
        'الفروع' => [
            'branches.view' => 'عرض الفروع',
            'branches.manage' => 'إضافة الفروع وتعديلها',
        ],
        'المستخدمون' => [
            'users.view' => 'عرض المستخدمين',
            'users.manage' => 'إضافة المستخدمين وتعديلهم',
            'roles.manage' => 'إدارة الأدوار والصلاحيات',
        ],
        'المخزون' => [
            'inventory.view' => 'عرض الأصناف والأرصدة',
            'inventory.cost' => 'عرض التكلفة وقيمة المخزون',
            'items.manage' => 'إضافة الأصناف وتعديلها',
            'warehouses.manage' => 'إدارة المستودعات',
            'stock.adjust' => 'إدخال المخزون وإخراجه',
            'stock.transfer' => 'إرسال التحويلات واستلامها',
            'stock.count' => 'إدخال الجرد',
            'stock.count_post' => 'ترحيل الجرد',
        ],
        'المشتريات' => [
            'suppliers.view' => 'عرض الموردين وكشوف حساباتهم',
            'suppliers.manage' => 'إضافة الموردين وتعديلهم',
            'purchases.view' => 'عرض مستندات الشراء',
            'purchases.order' => 'إعداد أوامر الشراء',
            'purchases.approve' => 'اعتماد أوامر الشراء وإغلاقها',
            'purchases.receive' => 'استلام البضاعة',
            'purchases.invoice' => 'تسجيل فواتير الشراء ومصاريفها',
            'purchases.return' => 'تسجيل مرتجعات الشراء',
            'payments.manage' => 'سندات الصرف للموردين',
        ],
        'المبيعات' => [
            'customers.view' => 'عرض العملاء وكشوف حساباتهم',
            'customers.manage' => 'إضافة العملاء وتعديلهم',
            'prices.manage' => 'تعديل أسعار البيع',
            'sales.view' => 'عرض مستندات البيع',
            'sales.order' => 'إعداد عروض الأسعار',
            'sales.approve' => 'اعتماد طلبات البيع وإغلاقها',
            'sales.deliver' => 'تسليم البضاعة للعملاء',
            'sales.invoice' => 'تسجيل فواتير البيع',
            'sales.return' => 'تسجيل مرتجعات البيع',
            'collections.manage' => 'سندات القبض من العملاء',
            'sales.below_cost' => 'البيع تحت التكلفة',
            'sales.credit' => 'تجاوز حد ائتمان العميل',
            'sales.profit' => 'عرض أرباح المبيعات',
        ],
        'الموارد البشرية' => [
            'hr.view' => 'عرض الموظفين',
            'hr.manage' => 'إضافة الموظفين وتعديلهم',
            'hr.attendance' => 'تسجيل الحضور',
            'hr.leaves' => 'تسجيل الإجازات والبت فيها',
            'hr.advances' => 'صرف السلف وتحصيلها',
            'hr.payroll' => 'رؤية الرواتب وإعداد المسير',
            'hr.payroll_post' => 'ترحيل الرواتب وصرفها',
            'hr.requests' => 'البت في طلبات الموظفين',
        ],
        'المكتب' => [
            'letters.manage' => 'إصدار خطابات الشركة الرسمية',
            'mail.send' => 'إرسال بريد إلكتروني باسم الشركة',
            'messages.all' => 'مراسلة كل الموظفين والأقسام',
        ],
        'المحاسبة' => [
            'accounts.view' => 'عرض دليل الحسابات',
            'accounts.manage' => 'إضافة الحسابات وتعديلها',
            'journal.view' => 'عرض القيود',
            'journal.create' => 'إضافة مسودات القيود وتعديلها',
            'journal.post' => 'ترحيل القيود وعكسها',
            'rates.manage' => 'إدخال أسعار الصرف',
            'taxes.manage' => 'تعديل نسب الضريبة',
            'periods.manage' => 'إقفال الفترات وفتحها',
            'reports.view' => 'عرض ميزان المراجعة وكشف الحساب',
            'reports.owner' => 'لوحة المالك: رأس المال والمسحوبات وقيمة الشركة',
            'reports.financial' => 'عرض القوائم المالية وأعمار الديون وتقرير الضريبة',
        ],
        'النظام' => [
            'settings.manage' => 'تعديل إعدادات الشركة',
            'import.manage' => 'استيراد البيانات من Excel',
            'backup.manage' => 'تنزيل النسخ الاحتياطية',
            'audit.view' => 'عرض سجل العمليات',
        ],
    ],

    'company_wide' => ['reports.owner', 'import.manage', 'backup.manage', 'branches.manage', 'roles.manage', 'settings.manage', 'accounts.manage'],

    'business_types' => [
        'auto_parts' => 'قطع غيار سيارات',
        'general' => 'تجارة عامة',
    ],
];
