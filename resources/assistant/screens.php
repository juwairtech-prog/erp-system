<?php

/*
| شرح زر «ساعدني» في كل شاشة. المفتاح: أسماء المسارات، وأول مطابقة هي المستخدمة.
| القيمة: العنوان، ثم فائدة الشاشة، ثم الأسطر: [الصلاحية أو null، النص]. كل نص بالعربية ثم الإنجليزية.
| السطر الذي لا يملك المستخدم صلاحيته يظهر له اسم الصلاحية فقط.
*/
return [
    // عام
    'home' => [['الرئيسية', 'Home'], ['ما ينتظر إجراءً منك، وملخص المبيعات لمن يحق له رؤيته.', 'What is waiting for you, plus a sales summary for those allowed to see it.'], [
        [null, ['اضغط أي بند في «يحتاج إلى متابعتك» لتفتح مستنداته مباشرة.', 'Press any item under “Needs your attention” to open its documents.']],
        [null, ['غيّر الفرع من أعلى الصفحة، فتتغير معه كل الشاشات.', 'Change the branch at the top and every screen follows it.']],
    ]],
    'updates' => [['الإصدار والتحديثات', 'Version and updates'], ['رقم إصدار النظام وما أضيف في كل إصدار.', 'The system version and what each release added.'], [
        [null, ['على خادم المزود تصل التحديثات تلقائيًا. وعلى خادم الشركة يحدّثه مدير النظام من هنا.', 'On the provider’s server updates arrive automatically. On the company’s own server the system admin updates from here.']],
    ]],
    'password.*' => [['حساب الدخول', 'Login account'], ['تغيير كلمة مرورك.', 'Change your password.'], [
        [null, ['اكتب كلمة المرور الحالية ثم الجديدة مرتين. إن نسيتها فاطلب من مدير النظام كلمة مؤقتة.', 'Enter the current password, then the new one twice. If you forgot it, ask the system admin for a temporary one.']],
    ]],
    // المكتب
    'me me.*' => [['حسابي', 'My account'], ['راتبك وخصمياتك ورصيد إجازاتك. لا يفتح هذه الصفحة غيرك.', 'Your salary, deductions and leave balance. Only you can open this page.'], [
        [null, ['راتب الشهر تقدير يتغير حتى يُرحّل المسير.', 'The month figure is an estimate that changes until payroll is posted.']],
        [null, ['عدّل بريدك وهاتفك وصورتك من قسم «بياناتي».', 'Edit your email, phone and photo under “My details”.']],
        [null, ['الحساب البنكي يتغير بعد موافقة الموارد البشرية فقط.', 'Your bank account changes only after HR approves it.']],
    ]],
    'requests.review' => [['طلبات الموظفين', 'Employee requests'], ['الطلبات التي تنتظر الرد وما سبق الرد عليه.', 'Requests waiting for an answer, and those already answered.'], [
        [null, ['افتح الطلب، ثم اقبله أو ارفضه مع ملاحظة تصل إلى الموظف.', 'Open a request, then approve or reject it with a note to the employee.']],
        [null, ['قبول الإجازة والاستقالة والحساب البنكي يُنفذ مباشرة. السلفة والزيادة تُنفذان من شاشتيهما.', 'Approving leave, resignation or a bank change applies at once. Advances and raises are carried out on their own screens.']],
    ]],
    'requests.*' => [['طلباتي', 'My requests'], ['طلباتك من الشركة: إجازة وسلفة وخطاب تعريف وغيرها.', 'Your requests to the company: leave, advance, certificate and more.'], [
        [null, ['اختر نوع الطلب، وراجع النص الجاهز وعدّله، ثم أرسله.', 'Choose a type, check and edit the prepared text, then send.']],
        [null, ['تصلك رسالة عند الرد، ويمكنك إلغاء الطلب قبل ذلك.', 'You get a message when it is answered, and can cancel before then.']],
    ]],
    'chat.*' => [['المحادثات', 'Chat'], ['كلام سريع مع الشركة أو فرعك أو زميل واحد. للأمور الرسمية التي لها موضوع استخدم «الرسائل».', 'Quick talk with the company, your branch or one colleague. For formal matters with a subject use “Messages”.'], [
        [null, ['محادثة الفرع لموظفيه فقط، والخاصة لطرفيها فقط.', 'A branch chat is for its staff only, and a private chat is for its two people only.']],
        [null, ['من ينضم لاحقًا لا يرى ما كُتب قبل انضمامه.', 'Someone who joins later does not see what was written before.']],
        [null, ['احذف رسالتك فتختفي عند الجميع. و«كتم» يوقف عدّادها فقط.', 'Deleting your message removes it for everyone. “Mute” only stops its counter.']],
    ]],
    'offline.*' => [['العمل دون اتصال', 'Work offline'], ['البيع النقدي وإدخال الجرد والبحث عن الأسعار عند انقطاع الشبكة، ثم إرسالها تلقائيًا عند عودتها.', 'Cash sales, stock-count entry and price search when the network is down, sent automatically when it returns.'], [
        [null, ['افتح شاشة العمل دون اتصال مرة وأنت متصل لتجهيز الجهاز، وحدّث بياناتها كل يوم.', 'Open the offline screen once while connected to prepare the device, and refresh its data daily.']],
        [null, ['ما لا يقبله النظام عند الإرسال، مثل كمية غير متوفرة، يظهر هنا للمراجعة ولا يضيع.', 'Anything the system cannot accept when sent, such as missing stock, appears here for review and is not lost.']],
        ['sales.approve', ['اعتمد العملية بعد معالجة سببها، أو استبعدها مع كتابة السبب.', 'Approve an entry after fixing its cause, or drop it with a reason.']],
    ]],
    'messages.*' => [['الرسائل', 'Messages'], ['رسائل رسمية بموضوع ومرفقات، وتنبيهات النظام لك.', 'Formal messages with a subject and attachments, plus system notices to you.'], [
        [null, ['اختر أشخاصًا أو قسمًا كاملًا، ثم اكتب الموضوع والرسالة.', 'Choose people or a whole department, then write the subject and message.']],
        ['messages.all', ['يمكنك مراسلة كل الموظفين أو موظفي فروعك مرة واحدة.', 'You can write to all employees, or to those in your branches, at once.']],
    ]],
    'assistant' => [['المساعد', 'Assistant'], ['اسأله كيف تنجز عملًا في النظام، أو اطلب منه تجهيز طلبك.', 'Ask how to do something in the system, or have it prepare a request.'], [
        [null, ['مثال: «أريد إجازة من 2027-01-10 إلى 2027-01-14». يفتح لك النموذج معبأً، وترسله أنت.', 'Example: “I need leave from 2027-01-10 to 2027-01-14”. It opens the filled form and you send it.']],
        [null, ['لا تُحفظ أسئلتك، و«مسح المحادثة» يخفيها من الشاشة.', 'Your questions are not stored, and “Clear chat” removes them from the screen.']],
    ]],
    'letters.*' => [['خطابات الشركة', 'Company letters'], ['خطابات رسمية بهوية الشركة وختمها.', 'Official letters with the company identity and stamp.'], [
        [null, ['اختر قالبًا والموظف المعني إن وجد، فتُملأ البيانات تلقائيًا.', 'Choose a template, and the employee if any, and the details fill in.']],
        [null, ['بعد الحفظ نزّل الخطاب بصيغة PDF أو Word.', 'After saving, download it as PDF or Word.']],
        ['mail.send', ['أرسل الخطاب بالبريد الإلكتروني من صفحته.', 'Email the letter from its page.']],
    ]],
    'emails.*' => [['البريد الإلكتروني', 'Email'], ['إرسال بريد باسم الشركة، وقائمة بما أرسلته.', 'Send email in the company name, and see what you sent.'], [
        [null, ['اكتب العنوان والموضوع والرسالة ثم أرسل.', 'Enter the address, subject and message, then send.']],
        ['settings.manage', ['إن لم يعمل الإرسال فراجع الإعدادات ← التكاملات.', 'If sending fails, check Settings → Integrations.']],
    ]],
    'dashboards.owner' => [['لوحة المالك', 'Owner dashboard'], ['رأس المال من أول يوم، وما أضفته وسحبته، والأرباح، وقيمة الشركة الدفترية اليوم.', 'Capital from day one, what you added and drew, profit, and the book value today.'], [
        [null, ['جدول «كيف وصلت الشركة إلى قيمتها» يبدأ برأس المال وينتهي بقيمة اليوم.', 'The table “How the company reached its value” starts with capital and ends with today’s value.']],
        ['journal.post', ['سجل إضافة رأس مال أو مسحوباتك من أسفل الصفحة، فيُنشأ القيد تلقائيًا.', 'Record added capital or your drawings at the bottom of the page, and the entry is created for you.']],
        [null, ['اختر فرعًا من أعلى الصفحة لترى قيمته وحده.', 'Choose a branch at the top to see its value alone.']],
    ]],
    'dashboards.show' => [['لوحة المتابعة', 'Dashboard'], ['أهم أرقام القسم في مدة تختارها، للفرع المحدد أو لكل الفروع.', 'Key figures of the department for a period you choose, for one branch or all.'], [
        [null, ['غيّر المدة من أعلى الصفحة. المقارنة تكون بالمدة السابقة التي لها الطول نفسه.', 'Change the period at the top. Comparisons use the previous period of the same length.']],
        [null, ['مرر المؤشر على العمود أو المسه لترى رقمه، أو افتح «الأرقام في جدول».', 'Hover or touch a column to see its number, or open “Numbers in a table”.']],
        ['sales.profit', ['في لوحة المبيعات ترى الربح أيضًا.', 'The sales dashboard also shows you profit.']],
        ['inventory.cost', ['في لوحة المخزون ترى القيمة بالتكلفة أيضًا.', 'The inventory dashboard also shows you value at cost.']],
    ]],
    // المبيعات
    'sales-invoices.*' => [['فواتير البيع', 'Sales invoices'], ['الفاتورة المرحّلة تُخرج البضاعة وتسجل القيد، ولا تُعدل بعد ذلك.', 'A posted invoice moves stock out and records the entry, and is not edited afterwards.'], [
        [null, ['ابحث عن فاتورة، أو افتحها لتطبعها وترى ما سُدد منها.', 'Search for an invoice, or open it to print it and see what was paid.']],
        ['sales.invoice', ['فاتورة جديدة: اختر الفرع أولًا، ثم العميل والأصناف، ثم «ترحيل الفاتورة». السعر يأتي من قائمة الأسعار.', 'New invoice: choose the branch first, then the customer and items, then “Post invoice”. Prices come from the price list.']],
        ['sales.return', ['للمرتجع افتح الفاتورة الأصلية وسجله منها.', 'For a return, open the original invoice and record it there.']],
        ['collections.manage', ['لتحصيل الباقي أنشئ سند قبض ووزعه على الفاتورة.', 'To collect the rest, create a receipt and allocate it to the invoice.']],
    ]],
    'sales-orders.*' => [['العروض والطلبات', 'Quotes and orders'], ['عرض السعر يصبح طلبًا بعد اعتماده، ثم يُسلَّم ويُفوتر.', 'A quote becomes an order once approved, then it is delivered and invoiced.'], [
        ['sales.order', ['أنشئ عرض سعر واطبعه للعميل. يمكنك تعديله قبل اعتماده.', 'Create a quote and print it for the customer. You can edit it before approval.']],
        ['sales.approve', ['اعتمد العرض كطلب، أو أغلق ما لن يكتمل.', 'Approve the quote as an order, or close one that will not be completed.']],
        ['sales.deliver', ['سلّم بضاعة الطلب المعتمد من صفحته.', 'Deliver an approved order from its page.']],
    ]],
    'deliveries.*' => [['تسليم البضاعة', 'Deliveries'], ['إخراج بضاعة الطلبات المعتمدة من المستودع.', 'Send the goods of approved orders out of the warehouse.'], [
        ['sales.deliver', ['اختر طلبًا من «بانتظار التسليم»، واكتب الكمية التي خرجت فعلًا. الباقي يبقى مفتوحًا.', 'Pick an order under “Waiting for delivery” and enter what actually left. The rest stays open.']],
        ['sales.invoice', ['أصدر فاتورة التسليم من صفحته.', 'Invoice a delivery from its page.']],
    ]],
    'sales-returns.*' => [['مرتجعات البيع', 'Sales returns'], ['ما أعاده العملاء. تعود البضاعة إلى المستودع وينقص حساب العميل.', 'What customers returned. Goods go back to stock and the customer balance drops.'], [
        ['sales.return', ['يُسجل المرتجع من صفحة فاتورة البيع الأصلية.', 'A return is recorded from the original sales invoice page.']],
        ['collections.manage', ['رد المبلغ نقدًا يكون من صفحة سند القبض.', 'A cash refund is made from the receipt page.']],
    ]],
    'collections.*' => [['سندات القبض', 'Receipts'], ['ما استلمته الشركة من العملاء.', 'Money received from customers.'], [
        [null, ['اختر العميل والمبلغ والحساب، ثم وزع المبلغ على فواتيره أو اضغط «توزيع على الأقدم».', 'Choose the customer, amount and account, then allocate it to invoices or press “Oldest first”.']],
        [null, ['ما لا يُوزع يبقى دفعة مقدمة، ويمكن توزيعها أو ردها لاحقًا من صفحة السند.', 'Anything left is an advance you can allocate or refund later from the receipt page.']],
    ]],
    'customers.*' => [['العملاء', 'Customers'], ['بيانات العملاء وأرصدتهم وكشوف حساباتهم.', 'Customer details, balances and statements.'], [
        [null, ['افتح العميل لترى كشف حسابه في مدة تحددها، وتطبعه.', 'Open a customer to see and print a statement for any period.']],
        ['customers.manage', ['أضف عميلًا أو عدّل بياناته ومهلة سداده.', 'Add a customer, or edit details and payment terms.']],
        ['sales.credit', ['حدد فئة السعر وحد الائتمان في صفحة التعديل.', 'Set the price type and credit limit on the edit page.']],
    ]],
    'prices.*' => [['أسعار البيع', 'Selling prices'], ['سعر التجزئة والجملة لكل صنف في الفرع المختار، قبل الضريبة.', 'Retail and wholesale price of each item in the selected branch, before tax.'], [
        [null, ['عدّل الأسعار ثم احفظ قبل الانتقال إلى صفحة أخرى من القائمة.', 'Edit prices, then save before moving to another page of the list.']],
        ['inventory.cost', ['سعّر الأصناف من تكلفتها بنسبة ربح تحددها.', 'Price items from their cost with a margin you choose.']],
        [null, ['انسخ أسعار هذا الفرع إلى فروع أخرى.', 'Copy this branch’s prices to other branches.']],
    ]],
    // المشتريات
    'purchase-invoices.*' => [['فواتير الشراء', 'Purchase invoices'], ['فواتير الموردين وما سُدد منها.', 'Supplier invoices and what was paid.'], [
        ['purchases.invoice', ['سجل فاتورة مباشرة تُدخل البضاعة، أو من صفحة الاستلام إن وصلت البضاعة قبلها.', 'Record a direct invoice that brings goods in, or invoice from the receipt page if goods arrived first.']],
        ['purchases.return', ['للمرتجع افتح الفاتورة الأصلية وسجله منها.', 'For a return, open the original invoice and record it there.']],
        ['payments.manage', ['سدد الفاتورة بسند صرف.', 'Pay the invoice with a payment voucher.']],
    ]],
    'purchase-orders.*' => [['أوامر الشراء', 'Purchase orders'], ['ما تطلبه الشركة من الموردين، قبل وصوله.', 'What the company orders from suppliers, before it arrives.'], [
        ['purchases.order', ['أنشئ أمرًا جديدًا، وعدّله قبل اعتماده.', 'Create an order, and edit it before approval.']],
        ['purchases.approve', ['اعتمد الأمر ليُستلم، أو أغلق ما لن يصل باقيه.', 'Approve the order so it can be received, or close one whose rest will not arrive.']],
        ['purchases.receive', ['استلم بضاعة الأمر المعتمد من صفحته.', 'Receive an approved order from its page.']],
    ]],
    'receipts.*' => [['استلام البضاعة', 'Goods receipts'], ['إدخال ما وصل من الموردين إلى المستودع.', 'Bring what arrived from suppliers into the warehouse.'], [
        ['purchases.receive', ['اختر أمر الشراء، واكتب الكمية التي وصلت فعلًا. الباقي يبقى مفتوحًا.', 'Choose the purchase order and enter what actually arrived. The rest stays open.']],
        ['purchases.invoice', ['من صفحة الاستلام سجل فاتورة المورد، ووزع الشحن والجمارك على تكلفة الأصناف.', 'From the receipt page record the supplier invoice, and spread freight and customs over item costs.']],
    ]],
    'purchase-returns.*' => [['مرتجعات الشراء', 'Purchase returns'], ['ما أعدته الشركة إلى الموردين.', 'What the company returned to suppliers.'], [
        ['purchases.return', ['يُسجل المرتجع من صفحة فاتورة الشراء الأصلية.', 'A return is recorded from the original purchase invoice page.']],
    ]],
    'payments.*' => [['سندات الصرف', 'Payments'], ['ما دفعته الشركة للموردين.', 'Money paid to suppliers.'], [
        [null, ['اختر المورد والمبلغ والحساب، ثم وزع المبلغ على فواتيره أو اضغط «توزيع على الأقدم».', 'Choose the supplier, amount and account, then allocate it to invoices or press “Oldest first”.']],
        [null, ['السند المرحّل لا يُعدل، بل يُلغى من صفحته ويُسجل غيره.', 'A posted voucher is not edited. Cancel it from its page and record another.']],
    ]],
    'suppliers.*' => [['الموردون', 'Suppliers'], ['بيانات الموردين وأرصدتهم وكشوف حساباتهم.', 'Supplier details, balances and statements.'], [
        [null, ['افتح المورد لترى كشف حسابه في مدة تحددها، وتطبعه للمطابقة.', 'Open a supplier to see and print a statement for any period.']],
        ['suppliers.manage', ['أضف موردًا أو عدّل بياناته ومهلة سداده.', 'Add a supplier, or edit details and payment terms.']],
    ]],
    // المخزون
    'items.*' => [['الأصناف', 'Items'], ['الأصناف وأرقامها البديلة وأرصدتها في المستودعات.', 'Items, their other part numbers and their stock in each warehouse.'], [
        ['inventory.view', ['ابحث بالاسم أو الباركود أو أي رقم للقطعة، وافتح الصنف لترى حركته.', 'Search by name, barcode or any part number, and open an item to see its movements.']],
        ['items.manage', ['أضف صنفًا، وحدد «حد الطلب» ليظهر تنبيه عند نقصه.', 'Add an item, and set its reorder level to be alerted when it runs low.']],
        ['items.manage', ['صورة الصنف اختيارية، وزر «توليد باركود» يعطي الصنف رقمًا جديدًا إن لم يكن عليه باركود.', 'The photo is optional, and “Generate barcode” gives the item a new number if it has none.']],
        ['import.manage', ['لإضافة أصناف كثيرة استخدم الإعدادات ← استيراد من Excel.', 'For many items use Settings → Import from Excel.']],
    ]],
    'stock.index' => [['أرصدة المخزون', 'Stock balances'], ['الكمية الموجودة من كل صنف في كل مستودع.', 'How much of each item is in each warehouse.'], [
        [null, ['اختر الفرع من أعلى الصفحة لترى مستودعاته وحدها.', 'Choose a branch at the top to see only its warehouses.']],
        ['inventory.cost', ['ترى التكلفة والقيمة، ومطابقة المخزون مع الحسابات.', 'You also see cost, value and the match with the accounts.']],
    ]],
    'adjustments.*' => [['إدخال وإخراج', 'Stock in and out'], ['حركة مخزون بلا بيع ولا شراء، مثل رصيد أول المدة أو التالف.', 'Stock changes without a sale or purchase, such as opening stock or damage.'], [
        [null, ['اختر المستودع والأصناف والحساب المقابل، ثم رحّل المستند.', 'Choose the warehouse, items and opposite account, then post.']],
        [null, ['المستند المرحّل لا يُعدل، ويُصحح بمستند معاكس.', 'A posted document is not edited. Correct it with an opposite one.']],
    ]],
    'transfers.*' => [['التحويلات', 'Transfers'], ['نقل البضاعة بين المستودعات والفروع.', 'Move goods between warehouses and branches.'], [
        [null, ['عند الإرسال تخرج الكمية من المستودع المرسل.', 'On sending, the quantity leaves the sending warehouse.']],
        [null, ['لا تدخل المستودع الآخر إلا عندما يفتح الفرع المستلم التحويل ويضغط «استلام البضاعة».', 'It enters the other warehouse only when the receiving branch opens the transfer and presses “Receive goods”.']],
    ]],
    'counts.*' => [['الجرد', 'Stock counts'], ['مقارنة الموجود فعلًا بالرصيد الدفتري.', 'Compare what is really there with the book balance.'], [
        [null, ['ابدأ جردًا للمستودع، واطبع ورقته، ثم أدخل الكميات واحفظ كل صفحة.', 'Start a count for a warehouse, print its sheet, then enter quantities and save each page.']],
        [null, ['إن تحركت البضاعة أثناء العد فاضغط «تحديث الأرصدة الدفترية».', 'If goods moved while counting, press “Refresh book balances”.']],
        ['stock.count_post', ['راجع الفروق ثم رحّل الجرد، فتُسجل الزيادة والعجز في الحسابات.', 'Check the differences, then post. Surplus and shortage go to the accounts.']],
    ]],
    'warehouses.*' => [['المستودعات', 'Warehouses'], ['مستودعات كل فرع. لكل فرع جديد مستودع جاهز.', 'Warehouses of each branch. A new branch gets one automatically.'], [
        [null, ['أضف مستودعًا، أو أوقف ما لم يعد مستخدمًا.', 'Add a warehouse, or stop one no longer used.']],
    ]],
    // الموارد البشرية
    'employees.cards' => [['بطاقات الموظفين', 'Employee cards'], ['البطاقات جاهزة للطباعة، ورمز كل بطاقة يؤكد سريانها.', 'Cards ready to print. The code on each card confirms it is valid.'], [
        [null, ['اطبع بالحجم الفعلي 100%، وجرّب بطاقة واحدة أولًا.', 'Print at actual size (100%), and try one card first.']],
    ]],
    'employees.*' => [['الموظفون', 'Employees'], ['ملف كل موظف: بياناته وصورته وبطاقته وإجازاته.', 'Each employee’s file: details, photo, card and leave.'], [
        ['hr.manage', ['أضف موظفًا وصورته، وأصدر بطاقته، أو حدد عدة موظفين لطباعة بطاقاتهم.', 'Add an employee and photo, issue the card, or select several to print their cards.']],
        ['hr.payroll', ['سجل الراتب والبدلات من صفحة التعديل.', 'Enter salary and allowances on the edit page.']],
        ['users.manage', ['أنشئ حساب دخول لمن يحتاج إليه من صفحة الموظف.', 'Create a login for those who need one from the employee page.']],
    ]],
    'attendance.setup' => [['الدوام وأجهزة البصمة', 'Shifts and devices'], ['ربط أجهزة البصمة واحتساب الحضور منها.', 'Connect fingerprint devices and calculate attendance from them.'], [
        ['hr.manage', ['أضف الدوام، ثم الجهاز برقمه التسلسلي، ثم رقم كل موظف كما هو في الجهاز.', 'Add the shift, then the device by serial number, then each employee’s number on the device.']],
        [null, ['ارفع ملف البصمات إن كان الجهاز لا يرسل، ثم اضغط «احتساب الحضور». ما سجلته بيدك لا يتغير.', 'Upload the punches file if the device cannot send, then press “Calculate attendance”. Manual records do not change.']],
    ]],
    'attendance.*' => [['الحضور', 'Attendance'], ['الكل حاضر ما لم تسجل غير ذلك.', 'Everyone is present unless you record otherwise.'], [
        [null, ['اختر اليوم، واكتب الغياب والتأخير والإضافي فقط، ثم احفظ.', 'Choose the day, enter only absence, lateness and overtime, then save.']],
        [null, ['الغياب بلا عذر يُخصم من الراتب، وبعذر لا يُخصم.', 'Unexcused absence is deducted from salary. Excused absence is not.']],
        [null, ['«ملخص الشهر» يجمع حضور كل موظف.', '“Month summary” totals each employee’s attendance.']],
    ]],
    'leaves.*' => [['الإجازات', 'Leave'], ['تسجيل الإجازات والبت فيها.', 'Record leave and decide on it.'], [
        [null, ['اختر الموظف والنوع والتاريخين ثم سجّل. الإجازة المقبولة لا تُحسب غيابًا.', 'Choose the employee, type and dates, then record. Approved leave is not absence.']],
    ]],
    'advances.*' => [['السلف', 'Advances'], ['السلف المصروفة للموظفين وما بقي منها.', 'Advances paid to employees and what remains.'], [
        [null, ['اصرف السلفة وحدد القسط الشهري، فيُخصم من المسير تلقائيًا.', 'Pay an advance and set the monthly instalment. Payroll deducts it automatically.']],
        [null, ['سجل السداد النقدي خارج الراتب من صفحة السلفة.', 'Record a cash repayment outside payroll from the advance page.']],
    ]],
    'payrolls.*' => [['الرواتب', 'Payroll'], ['مسير كل شهر لكل فرع.', 'Payroll of each month for each branch.'], [
        [null, ['راجع حضور الشهر أولًا، ثم أعد المسير وراجع المكافآت والخصومات.', 'Check the month’s attendance first, then prepare payroll and review bonuses and deductions.']],
        [null, ['إن عدّلت الحضور بعد إعداده فاضغط «إعادة الحساب».', 'If you change attendance afterwards, press “Recalculate”.']],
        ['hr.payroll_post', ['رحّل المسير ثم سجل صرفه. يمكنك التراجع خطوة واحدة في كل مرة.', 'Post the payroll, then record payment. You can undo one step at a time.']],
    ]],
    // المحاسبة
    'journal.*' => [['القيود اليومية', 'Journal'], ['كل قيود الفرع، ما سجله النظام تلقائيًا وما كُتب باليد.', 'All entries of the branch, automatic and manual.'], [
        ['journal.view', ['ابحث عن قيد وافتحه لترى سطوره ومستنده.', 'Search for an entry and open it to see its lines and document.']],
        ['journal.create', ['اكتب السطور حتى يتساوى المدين والدائن، ثم احفظ مسودة.', 'Enter lines until debit equals credit, then save a draft.']],
        ['journal.post', ['رحّل المسودة. القيد المرحّل لا يُعدل، بل يُعكس.', 'Post the draft. A posted entry is reversed, not edited.']],
    ]],
    'accounts.*' => [['دليل الحسابات', 'Chart of accounts'], ['دليل واحد لكل الفروع. تُسجل القيود على الحسابات الفرعية فقط.', 'One chart for all branches. Entries go to detail accounts only.'], [
        ['accounts.manage', ['أضف حسابًا تحت حسابه الرئيسي، أو أوقف ما لا تحتاج إليه.', 'Add an account under its parent, or stop one you do not need.']],
    ]],
    'taxes.*' => [['نسب الضريبة', 'Tax rates'], ['نسبة الضريبة وتاريخ سريانها لكل فرع.', 'The tax rate of each branch and when it starts.'], [
        [null, ['أضف النسبة الجديدة بتاريخها. الفواتير السابقة لا تتغير.', 'Add the new rate with its date. Earlier invoices do not change.']],
    ]],
    'rates.*' => [['أسعار الصرف', 'Exchange rates'], ['أسعار العملات التي تُستخدم في المستندات والتقارير المجمعة.', 'Currency rates used in documents and combined reports.'], [
        [null, ['اكتب السعر وتاريخ سريانه. يُستخدم حتى تسجل سعرًا أحدث.', 'Enter the rate and its start date. It is used until you record a newer one.']],
    ]],
    'periods.*' => [['إقفال الفترات', 'Period closing'], ['منع التسجيل أو التعديل في مدة انتهت مراجعتها.', 'Stop changes in a period that has been reviewed.'], [
        [null, ['حدد تاريخ الإقفال لكل فرع. لإعادة الفتح اختر تاريخًا أقدم أو امسحه.', 'Set a closing date for each branch. To reopen, choose an earlier date or clear it.']],
    ]],
    // التقارير
    'reports.income reports.balance' => [['القوائم المالية', 'Financial statements'], ['قائمة الدخل والمركز المالي للفرع أو مجمعة.', 'Income statement and balance sheet, by branch or combined.'], [
        [null, ['اختر فرعًا من أعلى الصفحة لقوائمه وحده، أو «كل الفروع» للمجمعة.', 'Choose a branch at the top for its own statements, or “All branches” for combined ones.']],
    ]],
    'reports.profit' => [['أرباح المبيعات', 'Sales profit'], ['ربح البيع بعد المرتجعات، وقبل الضريبة والمصروفات التشغيلية.', 'Sales profit after returns, before tax and operating expenses.'], [
        [null, ['اختر المدة وطريقة التجميع ثم اضغط «عرض».', 'Choose the period and grouping, then press “Show”.']],
    ]],
    'reports.aging' => [['أعمار الديون', 'Aged balances'], ['المبالغ المستحقة على العملاء أو للموردين، حسب مدة تأخرها.', 'Amounts due from customers or to suppliers, by how late they are.'], [
        [null, ['ابدأ بالمتأخر الأقدم، واطبع الكشف للمتابعة.', 'Start with the oldest overdue amounts, and print the report for follow-up.']],
    ]],
    'reports.tax' => [['تقرير الضريبة', 'Tax report'], ['ضريبة المبيعات والمشتريات في مدة تحددها.', 'Tax on sales and purchases for a period you choose.'], [
        [null, ['اختر الفرع والمدة، وراجع الأرقام مع محاسبك قبل تقديم الإقرار.', 'Choose the branch and period, and check the figures with your accountant before filing.']],
    ]],
    'reports.trial-balance reports.statement' => [['ميزان المراجعة وكشف الحساب', 'Trial balance and statement'], ['أرصدة الحسابات، وحركة كل حساب في مدة تحددها.', 'Account balances, and each account’s movements for a period.'], [
        [null, ['اختر المدة ثم «عرض»، ويمكنك طباعة النتيجة.', 'Choose the period, then “Show”. You can print the result.']],
    ]],
    // الإعدادات
    'settings.*' => [['بيانات الشركة', 'Company details'], ['الهوية التي تظهر في القائمة والتطبيق والفواتير والخطابات والبطاقات.', 'The identity shown in the menu, app, invoices, letters and cards.'], [
        [null, ['ارفع الشعار بخلفية شفافة إن وجد، واكتب السجل التجاري والرقم الضريبي والعنوان.', 'Upload the logo, transparent if possible, and enter the registration, tax number and address.']],
        [null, ['«لون الخطابات» هو لون البطاقات أيضًا.', '“Letter color” is used on employee cards too.']],
    ]],
    'integrations*' => [['التكاملات', 'Integrations'], ['البريد، ومكان حفظ المرفقات، وطريقة عمل المساعد.', 'Email, where attachments are kept, and how the assistant works.'], [
        [null, ['احفظ كل قسم ثم جرّب الاتصال قبل الاعتماد عليه.', 'Save each section, then test the connection before relying on it.']],
    ]],
    'templates.* skills.*' => [['قوالب ومهارات المساعد', 'Templates and skills'], ['نصوص الخطابات الجاهزة، وما تعلّمه للمساعد عن شركتك.', 'Ready letter texts, and what you teach the assistant about your company.'], [
        [null, ['أضف مهارة: اسمها، والكلمات الدالة عليها، والجواب. يراها كل من يسأل، فلا تكتب فيها سرًا.', 'Add a skill: its name, the words that point to it and the answer. Everyone who asks sees it, so keep secrets out.']],
    ]],
    'branches.*' => [['الفروع', 'Branches'], ['فروع الشركة، ولكل منها عملته وضريبته وبياناته.', 'Company branches, each with its currency, tax and details.'], [
        ['branches.manage', ['أضف فرعًا أو عدّل هاتفه وعنوانه ورقمه الضريبي.', 'Add a branch, or edit its phone, address and tax number.']],
    ]],
    'users.*' => [['المستخدمون', 'Users'], ['حسابات الدخول. لكل مستخدم ملف موظف، عدا مدير النظام.', 'Logins. Every user has an employee file except the system admin.'], [
        ['users.manage', ['اختر الدور والفروع لكل حساب، وأوقف الحساب بدل حذفه.', 'Choose the role and branches of each account, and stop an account instead of deleting it.']],
        ['users.manage', ['عيّن كلمة مؤقتة لمن نسي كلمته، ويغيرها عند أول دخول.', 'Set a temporary password for someone who forgot theirs. They change it on first login.']],
    ]],
    'roles.*' => [['الأدوار والصلاحيات', 'Roles and permissions'], ['ما يراه كل دور وما يستطيع عمله.', 'What each role can see and do.'], [
        [null, ['علّم صلاحيات الدور وأقصى خصم له. يسري التغيير على كل أصحابه فورًا.', 'Tick the role’s permissions and its maximum discount. Changes apply to everyone in it at once.']],
    ]],
    'import.*' => [['استيراد البيانات', 'Import'], ['إدخال الأصناف والعملاء والموردين من ملف Excel دفعة واحدة.', 'Bring in items, customers and suppliers from Excel at once.'], [
        [null, ['نزّل النموذج واملأه دون تغيير عناوينه، ثم ارفعه.', 'Download the template, fill it without changing its headings, then upload it.']],
    ]],
    'backup.*' => [['النسخ الاحتياطي', 'Backup'], ['حماية بيانات الشركة من الضياع.', 'Protect company data from loss.'], [
        [null, ['اختر مجلدًا على هذا الكمبيوتر أو نسخًا ليليًا إلى خادم، أو نزّل نسخة بيدك.', 'Choose a folder on this computer or a nightly copy to a server, or download a copy yourself.']],
        [null, ['احفظ النسخة في مكان آمن، ففيها كل بيانات الشركة. المحادثات داخلها مشفرة.', 'Keep copies somewhere safe, since they hold all company data. Chats inside them are encrypted.']],
    ]],
    'audit.*' => [['سجل العمليات', 'Activity log'], ['من فعل ماذا ومتى. لا يُسجل فيه نص المحادثات ولا أسئلة المساعد.', 'Who did what and when. Chat text and assistant questions are not recorded.'], [
        [null, ['صفِّ السجل لتصل إلى مستخدم أو مدة.', 'Filter the log to find a user or period.']],
    ]],
    'subscription' => [['اشتراكنا', 'Our subscription'], ['حالة اشتراك الشركة وطلباتها من مزود النظام.', 'The company subscription and its requests to the provider.'], [
        [null, ['اطلب تجديدًا أو ترقية من هنا، ويصل الطلب إلى المزود.', 'Request a renewal or upgrade here, and it reaches the provider.']],
    ]],
];
