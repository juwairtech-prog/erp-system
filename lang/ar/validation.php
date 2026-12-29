<?php

return [
    'required' => 'حقل :attribute مطلوب.',
    'string' => 'حقل :attribute يجب أن يكون نصًا.',
    'integer' => 'حقل :attribute يجب أن يكون رقمًا صحيحًا.',
    'numeric' => 'حقل :attribute يجب أن يكون رقمًا.',
    'decimal' => 'حقل :attribute يقبل منزلتين عشريتين على الأكثر.',
    'array' => 'قيمة :attribute غير صالحة.',
    'date' => 'حقل :attribute ليس تاريخًا صحيحًا.',
    'in' => 'القيمة المختارة في :attribute غير مسموحة.',
    'exists' => 'القيمة المختارة في :attribute غير موجودة.',
    'unique' => ':attribute مستخدم من قبل.',
    'confirmed' => 'تأكيد :attribute غير مطابق.',
    'different' => ':attribute يجب أن تختلف عن :other.',
    'current_password' => 'كلمة المرور الحالية غير صحيحة.',
    'alpha_dash' => ':attribute يقبل الحروف الإنجليزية والأرقام والشرطة فقط.',
    'max' => ['string' => 'حقل :attribute أطول من :max حرفًا.', 'numeric' => 'حقل :attribute أكبر من :max.', 'array' => ':attribute أكثر من :max.'],
    'min' => ['string' => ':attribute يجب ألا تقل عن :min أحرف.', 'numeric' => 'حقل :attribute أقل من :min.', 'array' => ':attribute أقل من :min.'],
    'between' => ['numeric' => 'حقل :attribute يجب أن يكون بين :min و:max.', 'string' => 'طول :attribute يجب أن يكون بين :min و:max.'],
    'password' => ['letters' => ':attribute يجب أن تحتوي على حرف.', 'numbers' => ':attribute يجب أن تحتوي على رقم.'],
    'attributes' => [
        'company_name' => 'اسم الشركة', 'business_type' => 'نوع النشاط', 'reporting_currency' => 'عملة التقارير', 'branch_name' => 'اسم الفرع',
        'name' => 'الاسم', 'username' => 'اسم المستخدم', 'password' => 'كلمة المرور', 'current_password' => 'كلمة المرور الحالية', 'setup_key' => 'مفتاح الإعداد',
        'number' => 'رقم الفرع', 'country_code' => 'البلد', 'currency_code' => 'العملة', 'tax_rate' => 'نسبة الضريبة', 'tax_number' => 'الرقم الضريبي',
        'phone' => 'الهاتف', 'address' => 'العنوان', 'role_id' => 'الدور', 'branches' => 'الفروع', 'branches.*' => 'الفروع', 'permissions.*' => 'الصلاحيات',
        'from' => 'من تاريخ', 'to' => 'إلى تاريخ', 'user_id' => 'المستخدم',
    ],
];
