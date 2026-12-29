<?php

/*
| الصلاحيات معرّفة هنا فقط. كل مرحلة جديدة تضيف مجموعتها إلى هذه القائمة.
| company_wide: صلاحيات تمس الشركة كلها، فلا تعمل إلا لمن يصل إلى جميع الفروع.
*/
return [
    // مفتاح يُطلب عند الإعداد الأول على استضافة عامة
    'setup_key' => env('SETUP_KEY'),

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
        ],
        'النظام' => [
            'settings.manage' => 'تعديل إعدادات الشركة',
            'audit.view' => 'عرض سجل العمليات',
        ],
    ],

    'company_wide' => ['branches.manage', 'roles.manage', 'settings.manage', 'accounts.manage'],

    'business_types' => [
        'auto_parts' => 'قطع غيار سيارات',
        'general' => 'تجارة عامة',
    ],
];
