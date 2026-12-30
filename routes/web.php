<?php

use App\Modules\Accounting\Http\Controllers\AccountController;
use App\Modules\Accounting\Http\Controllers\JournalController;
use App\Modules\Accounting\Http\Controllers\PeriodController;
use App\Modules\Accounting\Http\Controllers\RateController;
use App\Modules\Accounting\Http\Controllers\ReportController;
use App\Modules\Accounting\Http\Controllers\TaxController;
use App\Modules\Core\Http\Controllers\AuditLogController;
use App\Modules\Core\Http\Controllers\AuthController;
use App\Modules\Core\Http\Controllers\BranchController;
use App\Modules\Core\Http\Controllers\HomeController;
use App\Modules\Core\Http\Controllers\RoleController;
use App\Modules\Core\Http\Controllers\SettingController;
use App\Modules\Core\Http\Controllers\SetupController;
use App\Modules\Core\Http\Controllers\UserController;
use App\Modules\Core\Http\Controllers\LocaleController;
use App\Modules\Core\Http\Controllers\IntegrationController;
use App\Modules\Core\Http\Controllers\AppIdentityController;
use App\Modules\HR\Http\Controllers\AttendanceSetupController;
use App\Modules\Office\Http\Controllers\AssistantController;
use App\Modules\Office\Http\Controllers\ChatController;
use App\Modules\Office\Http\Controllers\EmailController;
use App\Modules\Office\Http\Controllers\LetterController;
use App\Modules\Office\Http\Controllers\MeController;
use App\Modules\Office\Http\Controllers\MessageController;
use App\Modules\Office\Http\Controllers\RequestsController;
use App\Modules\Office\Http\Controllers\SkillController;
use App\Modules\Office\Http\Controllers\TemplateController;
use App\Modules\Platform\Http\Controllers\DesignController;
use App\Modules\Platform\Http\Controllers\OffsiteController;
use App\Modules\Platform\Http\Controllers\RequestController;
use App\Modules\Platform\Http\Controllers\TwoFactorController;
use App\Modules\Platform\Http\Controllers\UpdateController;
use App\Modules\HR\Http\Controllers\AdvanceController;
use App\Modules\HR\Http\Controllers\AttendanceController;
use App\Modules\HR\Http\Controllers\CardController;
use App\Modules\HR\Http\Controllers\PhotoController;
use App\Modules\HR\Http\Controllers\EmployeeController;
use App\Modules\HR\Http\Controllers\LeaveController;
use App\Modules\HR\Http\Controllers\PayrollController;
use App\Modules\Inventory\Http\Controllers\AdjustmentController;
use App\Modules\Inventory\Http\Controllers\CountController;
use App\Modules\Inventory\Http\Controllers\ItemController;
use App\Modules\Inventory\Http\Controllers\StockController;
use App\Modules\Inventory\Http\Controllers\TransferController;
use App\Modules\Inventory\Http\Controllers\WarehouseController;
use App\Modules\Platform\Http\Controllers\AccountController as PlatformAccountController;
use App\Modules\Platform\Http\Controllers\CompanyController;
use App\Modules\Platform\Http\Controllers\CompanyLinkController;
use App\Modules\Purchasing\Http\Controllers\InvoiceController;
use App\Modules\Purchasing\Http\Controllers\OrderController;
use App\Modules\Purchasing\Http\Controllers\PaymentController;
use App\Modules\Purchasing\Http\Controllers\ReceiptController;
use App\Modules\Purchasing\Http\Controllers\ReturnController;
use App\Modules\Purchasing\Http\Controllers\SupplierController;
use App\Modules\Core\Http\Controllers\BackupController;
use App\Modules\Reports\Http\Controllers\DashboardController;
use App\Modules\Reports\Http\Controllers\ImportController;
use App\Modules\Reports\Http\Controllers\StatementController;
use App\Modules\Sales\Http\Controllers\CollectionController;
use App\Modules\Sales\Http\Controllers\CustomerController;
use App\Modules\Sales\Http\Controllers\DeliveryController;
use App\Modules\Sales\Http\Controllers\InvoiceController as SalesInvoiceController;
use App\Modules\Sales\Http\Controllers\OfflineController;
use App\Modules\Sales\Http\Controllers\OrderController as SalesOrderController;
use App\Modules\Sales\Http\Controllers\PriceController;
use App\Modules\Sales\Http\Controllers\ProfitController;
use App\Modules\Sales\Http\Controllers\ReturnController as SalesReturnController;
use Illuminate\Support\Facades\Route;

Route::post('locale', LocaleController::class)->name('locale');

// دخول كل شركة من رابطها، ثم لوحة مزود النظام بحساب منفصل
Route::get('company', [CompanyLinkController::class, 'select'])->name('company.select');
Route::post('company', [CompanyLinkController::class, 'choose'])->middleware('throttle:15,1')->name('company.choose');
Route::get('c/{code}', [CompanyLinkController::class, 'enter'])->middleware('throttle:30,1')->name('company.enter');
// عامة بلا دخول: المتصفح يطلب اسم التطبيق وأيقونته دون جلسة المستخدم
Route::get('c/{code}/app.webmanifest', [AppIdentityController::class, 'manifest'])->middleware('throttle:120,1')->name('company.manifest');
Route::get('c/{code}/icon/{kind}', [AppIdentityController::class, 'icon'])->whereIn('kind', ['logo', '180', '192', '512', 'maskable'])->middleware('throttle:240,1')->name('company.icon');
// التحقق من بطاقة موظف: لمن يمسح رمزها، بلا دخول
Route::get('c/{code}/card/{token}', [CardController::class, 'verify'])->where('token', '[A-Za-z0-9]{20}')->middleware('throttle:30,1')->name('card.verify');
Route::get('c/{code}/card/{token}/photo', [CardController::class, 'photo'])->where('token', '[A-Za-z0-9]{20}')->middleware('throttle:60,1')->name('card.photo');
// هيكل شاشة العمل دون اتصال، بلا بيانات
Route::get('c/{code}/offline', [OfflineController::class, 'shell'])->middleware('throttle:60,1')->name('offline.app');
Route::get('fonts/own/{font}-{weight}', [DesignController::class, 'font'])->whereNumber('font')->whereIn('weight', ['regular', 'bold'])->name('font');
Route::get('version.json', [UpdateController::class, 'version'])->middleware('throttle:60,1')->name('version');
Route::prefix('platform')->name('platform.')->group(function () {
    Route::get('setup', [PlatformAccountController::class, 'setup'])->name('setup');
    Route::post('setup', [PlatformAccountController::class, 'saveSetup'])->middleware('throttle:5,1');
    Route::middleware('guest:platform')->group(function () {
        Route::get('login', [PlatformAccountController::class, 'show'])->name('login');
        Route::post('login', [PlatformAccountController::class, 'login'])->middleware('throttle:login');
        Route::get('verify', [TwoFactorController::class, 'show'])->name('verify');
        Route::post('verify', [TwoFactorController::class, 'verify'])->middleware('throttle:two-factor');
    });
    Route::middleware('auth:platform')->group(function () {
        Route::get('/', [CompanyController::class, 'index'])->name('home');
        Route::post('logout', [PlatformAccountController::class, 'logout'])->name('logout');
        Route::put('support', [PlatformAccountController::class, 'support'])->name('support');
        Route::get('account', [PlatformAccountController::class, 'edit'])->name('account');
        Route::put('account', [PlatformAccountController::class, 'update'])->middleware('throttle:10,1');
        Route::post('two-factor', [TwoFactorController::class, 'start'])->middleware('throttle:10,1')->name('two-factor');
        Route::put('two-factor', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1');
        Route::delete('two-factor', [TwoFactorController::class, 'disable'])->middleware('throttle:10,1');
        Route::get('designs', [DesignController::class, 'index'])->name('designs');
        Route::delete('designs/{design}', [DesignController::class, 'destroy'])->whereNumber('design')->name('designs.destroy');
        Route::post('fonts', [DesignController::class, 'storeFont'])->name('fonts.store');
        Route::delete('fonts/{font}', [DesignController::class, 'destroyFont'])->whereNumber('font')->name('fonts.destroy');
        Route::get('companies/{company}/design', [DesignController::class, 'edit'])->name('companies.design');
        Route::put('companies/{company}/design', [DesignController::class, 'update']);
        Route::get('offsite', [OffsiteController::class, 'show'])->name('offsite');
        Route::put('offsite', [OffsiteController::class, 'update'])->middleware('throttle:20,1');
        Route::post('offsite/test', [OffsiteController::class, 'test'])->middleware('throttle:10,1')->name('offsite.test');
        Route::post('offsite/run', [OffsiteController::class, 'run'])->middleware('throttle:5,1')->name('offsite.run');
        Route::post('offsite/export', [OffsiteController::class, 'export'])->middleware('throttle:5,10')->name('offsite.export');
        Route::get('requests', [RequestController::class, 'index'])->name('requests');
        Route::post('requests/{companyRequest}/reply', [RequestController::class, 'reply'])->name('requests.reply');
        Route::resource('companies', CompanyController::class)->only(['create', 'store', 'show', 'edit', 'update']);
        foreach (['renew', 'suspend', 'resume', 'password'] as $action) {
            Route::post("companies/{company}/$action", [CompanyController::class, $action])->name("companies.$action");
        }
    });
});

Route::get('setup', [SetupController::class, 'show'])->name('setup');
Route::post('setup', [SetupController::class, 'store'])->middleware('throttle:10,1');

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'show'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
});

Route::middleware(['auth', 'account'])->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('password', [AuthController::class, 'editPassword'])->name('password.edit');
    Route::put('password', [AuthController::class, 'updatePassword'])->middleware('throttle:10,1')->name('password.update');

    Route::get('/', HomeController::class)->name('home');
    Route::get('updates', [UpdateController::class, 'show'])->name('updates');
    Route::post('updates/check', [UpdateController::class, 'check'])->middleware('throttle:10,1')->name('updates.check');
    Route::post('updates', [UpdateController::class, 'start'])->middleware('throttle:10,1')->name('updates.start');
    Route::post('current-branch', [BranchController::class, 'switch'])->name('branches.switch');

    Route::get('branches', [BranchController::class, 'index'])->middleware('can:branches.view')->name('branches.index');
    Route::resource('branches', BranchController::class)->only(['create', 'store', 'edit', 'update'])->middleware('can:branches.manage');

    Route::get('users', [UserController::class, 'index'])->middleware('can:users.view')->name('users.index');
    Route::resource('users', UserController::class)->only(['create', 'store', 'edit', 'update'])->middleware('can:users.manage');

    Route::resource('roles', RoleController::class)->except('show')->middleware('can:roles.manage');

    Route::get('settings', [SettingController::class, 'edit'])->middleware('can:settings.manage')->name('settings.edit');
    Route::put('settings', [SettingController::class, 'update'])->middleware('can:settings.manage')->name('settings.update');
    Route::get('brand/{kind}', [SettingController::class, 'image'])->whereIn('kind', ['logo', 'stamp'])->name('brand');
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('integrations', [IntegrationController::class, 'edit'])->name('integrations');
        Route::put('integrations/{part}', [IntegrationController::class, 'update'])->whereIn('part', ['mail', 'storage', 'assistant'])->name('integrations.update');
        Route::post('integrations/test/{part}', [IntegrationController::class, 'test'])->whereIn('part', ['mail', 'storage', 'assistant'])->middleware('throttle:10,1')->name('integrations.test');
        Route::post('integrations/move', [IntegrationController::class, 'move'])->name('integrations.move');
        Route::resource('templates', TemplateController::class)->only(['index', 'store', 'edit', 'update', 'destroy']);
        Route::resource('skills', SkillController::class)->only(['store', 'edit', 'update', 'destroy']);
        Route::get('subscription', [RequestController::class, 'mine'])->name('subscription');
        Route::post('subscription', [RequestController::class, 'store'])->middleware('throttle:10,1');
    });

    // المكتب: لكل مستخدم
    Route::get('me', [MeController::class, 'show'])->name('me');
    Route::put('me', [MeController::class, 'update'])->name('me.update');
    Route::post('me/photo', [PhotoController::class, 'mine'])->middleware('throttle:20,1')->name('me.photo');
    Route::get('me/card', [CardController::class, 'mine'])->name('me.card');
    Route::get('photos/{employee}', [PhotoController::class, 'show'])->whereNumber('employee')->name('photo');
    Route::get('me/payslips/{line}', [MeController::class, 'slip'])->name('me.slip');
    Route::get('requests', [RequestsController::class, 'index'])->name('requests.index');
    Route::get('requests/create/{type}', [RequestsController::class, 'create'])->name('requests.create');
    Route::post('requests/{type}', [RequestsController::class, 'store'])->middleware('throttle:30,1')->name('requests.store');
    Route::get('requests/{employeeRequest}', [RequestsController::class, 'show'])->name('requests.show');
    Route::post('requests/{employeeRequest}/cancel', [RequestsController::class, 'cancel'])->name('requests.cancel');
    Route::get('requests/{employeeRequest}/{format}', [RequestsController::class, 'export'])->whereIn('format', ['pdf', 'docx'])->name('requests.export');
    Route::get('review', [RequestsController::class, 'review'])->middleware('can:hr.requests')->name('requests.review');
    Route::post('requests/{employeeRequest}/decide', [RequestsController::class, 'decide'])->middleware('can:hr.requests')->name('requests.decide');
    Route::get('messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('messages/create', [MessageController::class, 'create'])->name('messages.create');
    Route::post('messages', [MessageController::class, 'store'])->middleware('throttle:30,1')->name('messages.store');
    Route::get('messages/{message}', [MessageController::class, 'show'])->name('messages.show');
    Route::get('messages/{message}/files/{file}', [MessageController::class, 'file'])->name('messages.file');
    Route::get('chat', [ChatController::class, 'index'])->name('chat.index');
    Route::post('chat', [ChatController::class, 'start'])->middleware('throttle:30,1')->name('chat.start');
    Route::get('chat/unread', [ChatController::class, 'unread'])->name('chat.unread');
    Route::prefix('chat/{room}')->whereNumber(['room', 'message'])->name('chat.')->group(function () {
        Route::get('/', [ChatController::class, 'show'])->name('show');
        Route::get('messages', [ChatController::class, 'messages'])->name('messages');
        Route::post('messages', [ChatController::class, 'store'])->middleware('throttle:60,1')->name('store');
        Route::delete('messages/{message}', [ChatController::class, 'destroy'])->name('destroy');
        Route::get('files/{message}', [ChatController::class, 'file'])->name('file');
        Route::post('mute', [ChatController::class, 'mute'])->name('mute');
    });
    Route::middleware('can:mail.send')->group(function () {
        Route::get('emails', [EmailController::class, 'index'])->name('emails.index');
        Route::post('emails', [EmailController::class, 'store'])->middleware('throttle:20,1')->name('emails.store');
    });
    Route::middleware('can:letters.manage')->group(function () {
        Route::resource('letters', LetterController::class);
        Route::get('letters/{letter}/{format}', [LetterController::class, 'export'])->whereIn('format', ['pdf', 'docx'])->name('letters.export');
    });
    Route::get('assistant', [AssistantController::class, 'show'])->name('assistant');
    Route::post('assistant', [AssistantController::class, 'ask'])->middleware('throttle:40,1')->name('assistant.ask');
    Route::post('assistant/write', [AssistantController::class, 'write'])->middleware('throttle:20,1')->name('assistant.write');

    Route::post('items/barcode', [ItemController::class, 'barcode'])->middleware(['can:items.manage', 'throttle:60,1'])->name('items.barcode');
    Route::get('items/{item}/photo', [ItemController::class, 'photo'])->whereNumber('item')->name('items.photo');
    Route::resource('items', ItemController::class)->only(['create', 'store', 'edit', 'update'])->middleware('can:items.manage');
    // يفحص المتحكم الصلاحية: يحتاج إليه البائع والمشتري أيضًا
    Route::get('items/search', [ItemController::class, 'search'])->name('items.search');
    Route::middleware('can:inventory.view')->group(function () {
        Route::get('items', [ItemController::class, 'index'])->name('items.index');
        Route::get('items/{item}', [ItemController::class, 'show'])->name('items.show');
        Route::get('stock', StockController::class)->name('stock.index');
    });
    Route::resource('warehouses', WarehouseController::class)->only(['index', 'create', 'store', 'edit', 'update'])->middleware('can:warehouses.manage');
    Route::resource('adjustments', AdjustmentController::class)->only(['index', 'create', 'store', 'show'])->middleware('can:stock.adjust');
    Route::middleware('can:stock.transfer')->group(function () {
        Route::resource('transfers', TransferController::class)->only(['index', 'create', 'store', 'show']);
        Route::post('transfers/{transfer}/receive', [TransferController::class, 'receive'])->name('transfers.receive');
        Route::post('transfers/{transfer}/cancel', [TransferController::class, 'cancel'])->name('transfers.cancel');
    });
    Route::middleware('can:stock.count')->group(function () {
        Route::resource('counts', CountController::class)->except('edit');
        Route::get('counts/{count}/sheet', [CountController::class, 'sheet'])->name('counts.sheet');
        Route::post('counts/{count}/refresh', [CountController::class, 'refresh'])->name('counts.refresh');
        Route::post('counts/{count}/post', [CountController::class, 'post'])->middleware('can:stock.count_post')->name('counts.post');
    });

    Route::resource('suppliers', SupplierController::class)->only(['create', 'store', 'edit', 'update'])->middleware('can:suppliers.manage');
    Route::resource('suppliers', SupplierController::class)->only(['index', 'show'])->middleware('can:suppliers.view');
    Route::resource('purchase-orders', OrderController::class)->only(['create', 'store', 'edit', 'update'])->middleware('can:purchases.order');
    Route::post('purchase-orders/{purchase_order}/status', [OrderController::class, 'status'])->middleware('can:purchases.approve')->name('purchase-orders.status');
    Route::resource('receipts', ReceiptController::class)->only(['create', 'store'])->middleware('can:purchases.receive');
    Route::resource('receipts', ReceiptController::class)->only(['index', 'show'])->middleware('can:receipts.see');
    Route::post('receipts/{receipt}/costs', [ReceiptController::class, 'cost'])->middleware('can:purchases.invoice')->name('receipts.cost');
    Route::resource('purchase-invoices', InvoiceController::class)->only(['create', 'store'])->middleware('can:purchases.invoice');
    Route::resource('purchase-returns', ReturnController::class)->only(['create', 'store'])->middleware('can:purchases.return');
    Route::middleware('can:purchases.view')->group(function () {
        Route::resource('purchase-orders', OrderController::class)->only(['index', 'show']);
        Route::resource('purchase-invoices', InvoiceController::class)->only(['index', 'show']);
        Route::resource('purchase-returns', ReturnController::class)->only(['index', 'show']);
    });
    Route::middleware('can:payments.manage')->group(function () {
        Route::resource('payments', PaymentController::class)->only(['index', 'create', 'store', 'show']);
        Route::post('payments/{payment}/cancel', [PaymentController::class, 'cancel'])->name('payments.cancel');
        Route::post('payments/{payment}/allocate', [PaymentController::class, 'allocate'])->name('payments.allocate');
    });
    Route::resource('customers', CustomerController::class)->only(['create', 'store', 'edit', 'update'])->middleware('can:customers.manage');
    Route::resource('customers', CustomerController::class)->only(['index', 'show'])->middleware('can:customers.view');
    Route::middleware('can:prices.manage')->group(function () {
        Route::get('prices', [PriceController::class, 'index'])->name('prices.index');
        Route::put('prices', [PriceController::class, 'update'])->name('prices.update');
        Route::post('prices/suggest', [PriceController::class, 'suggest'])->middleware('can:inventory.cost')->name('prices.suggest');
        Route::post('prices/copy', [PriceController::class, 'copy'])->name('prices.copy');
    });
    Route::resource('sales-orders', SalesOrderController::class)->only(['create', 'store', 'edit', 'update'])->middleware('can:sales.order');
    Route::post('sales-orders/{sales_order}/status', [SalesOrderController::class, 'status'])->middleware('can:sales.approve')->name('sales-orders.status');
    Route::resource('deliveries', DeliveryController::class)->only(['create', 'store'])->middleware('can:sales.deliver');
    Route::resource('deliveries', DeliveryController::class)->only(['index', 'show'])->middleware('can:deliveries.see');
    Route::resource('sales-invoices', SalesInvoiceController::class)->only(['create', 'store'])->middleware('can:sales.invoice');
    Route::resource('sales-returns', SalesReturnController::class)->only(['create', 'store'])->middleware('can:sales.return');
    Route::middleware('can:sales.view')->group(function () {
        Route::resource('sales-orders', SalesOrderController::class)->only(['index', 'show']);
        Route::resource('sales-invoices', SalesInvoiceController::class)->only(['index', 'show']);
        Route::resource('sales-returns', SalesReturnController::class)->only(['index', 'show']);
    });
    Route::middleware('can:collections.manage')->group(function () {
        Route::resource('collections', CollectionController::class)->only(['index', 'create', 'store', 'show'])->parameters(['collections' => 'receipt']);
        foreach (['cancel', 'allocate', 'refund'] as $action) {
            Route::post("collections/{receipt}/$action", [CollectionController::class, $action])->name("collections.$action");
        }
    });
    Route::middleware('can:work.offline')->group(function () {
        Route::get('offline/token', [OfflineController::class, 'token'])->name('offline.token');
        Route::get('offline/data', [OfflineController::class, 'data'])->middleware('throttle:20,1')->name('offline.data');
        Route::post('offline/sync', [OfflineController::class, 'store'])->middleware('throttle:60,1')->name('offline.sync');
        Route::get('offline', [OfflineController::class, 'index'])->name('offline.index');
        Route::post('offline/{entry}/apply', [OfflineController::class, 'apply'])->name('offline.apply');
        Route::post('offline/{entry}/drop', [OfflineController::class, 'drop'])->name('offline.drop');
    });
    Route::get('profit', ProfitController::class)->middleware('can:sales.profit')->name('reports.profit');
    Route::middleware('can:hr.manage')->group(function () {
        Route::get('employees/cards', [CardController::class, 'index'])->name('employees.cards');
        Route::post('employees/cards', [CardController::class, 'store'])->name('employees.cards.issue');
        Route::post('employees/{employee}/photo', [PhotoController::class, 'update'])->name('employees.photo');
        Route::delete('employees/{employee}/photo', [PhotoController::class, 'destroy']);
    });
    Route::resource('employees', EmployeeController::class)->only(['create', 'store', 'edit', 'update'])->middleware('can:hr.manage');
    Route::resource('employees', EmployeeController::class)->only(['index', 'show'])->middleware('can:hr.view');
    Route::resource('attendance', AttendanceController::class)->only(['index', 'store'])->middleware('can:hr.attendance');
    Route::middleware('can:hr.attendance')->group(function () {
        Route::get('attendance/summary', [AttendanceSetupController::class, 'summary'])->name('attendance.summary');
        Route::get('attendance/setup', [AttendanceSetupController::class, 'show'])->name('attendance.setup');
        Route::post('attendance/calculate', [AttendanceSetupController::class, 'calculate'])->name('attendance.calculate');
        Route::post('attendance/import', [AttendanceSetupController::class, 'import'])->name('attendance.import');
        Route::middleware('can:hr.manage')->group(function () {
            Route::post('attendance/shifts', [AttendanceSetupController::class, 'shift'])->name('attendance.shift');
            Route::delete('attendance/shifts/{shift}', [AttendanceSetupController::class, 'deleteShift'])->name('attendance.shift.delete');
            Route::post('attendance/holidays', [AttendanceSetupController::class, 'holiday'])->name('attendance.holiday');
            Route::delete('attendance/holidays/{holiday}', [AttendanceSetupController::class, 'deleteHoliday'])->name('attendance.holiday.delete');
            Route::post('attendance/devices', [AttendanceSetupController::class, 'device'])->name('attendance.device');
            Route::delete('attendance/devices/{device}', [AttendanceSetupController::class, 'deleteDevice'])->name('attendance.device.delete');
            Route::post('attendance/people', [AttendanceSetupController::class, 'people'])->name('attendance.people');
        });
    });
    Route::middleware('can:hr.leaves')->group(function () {
        Route::resource('leaves', LeaveController::class)->only(['index', 'store']);
        Route::post('leaves/{leave}/decide', [LeaveController::class, 'decide'])->name('leaves.decide');
    });
    Route::middleware('can:hr.advances')->group(function () {
        Route::resource('advances', AdvanceController::class)->only(['index', 'store', 'show']);
        Route::post('advances/{advance}/repay', [AdvanceController::class, 'repay'])->name('advances.repay');
        Route::post('advances/{advance}/cancel', [AdvanceController::class, 'cancel'])->name('advances.cancel');
    });
    Route::middleware('can:hr.payroll')->group(function () {
        Route::resource('payrolls', PayrollController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
        Route::post('payrolls/{payroll}/refresh', [PayrollController::class, 'refresh'])->name('payrolls.refresh');
        Route::get('payslips/{line}', [PayrollController::class, 'slip'])->name('payrolls.slip');
        foreach (['post', 'pay', 'undo'] as $action) {
            Route::post("payrolls/{payroll}/$action", [PayrollController::class, $action])->middleware('can:hr.payroll_post')->name("payrolls.$action");
        }
    });
    Route::resource('taxes', TaxController::class)->only(['index', 'store', 'destroy'])->middleware('can:taxes.manage');

    Route::get('accounts', [AccountController::class, 'index'])->middleware('can:accounts.view')->name('accounts.index');
    Route::resource('accounts', AccountController::class)->only(['create', 'store', 'edit', 'update'])->middleware('can:accounts.manage');

    Route::middleware('can:journal.create')->group(function () {
        Route::get('journal/create', [JournalController::class, 'create'])->name('journal.create');
        Route::post('journal', [JournalController::class, 'store'])->name('journal.store');
        Route::get('journal/{entry}/edit', [JournalController::class, 'edit'])->name('journal.edit');
        Route::put('journal/{entry}', [JournalController::class, 'update'])->name('journal.update');
        Route::delete('journal/{entry}', [JournalController::class, 'destroy'])->name('journal.destroy');
    });
    Route::middleware('can:journal.post')->group(function () {
        Route::post('journal/{entry}/post', [JournalController::class, 'post'])->name('journal.post');
        Route::post('journal/{entry}/reverse', [JournalController::class, 'reverse'])->name('journal.reverse');
    });
    Route::middleware('can:journal.view')->group(function () {
        Route::get('journal', [JournalController::class, 'index'])->name('journal.index');
        Route::get('journal/{entry}', [JournalController::class, 'show'])->name('journal.show');
    });

    Route::middleware('can:rates.manage')->group(function () {
        Route::get('rates', [RateController::class, 'index'])->name('rates.index');
        Route::post('rates', [RateController::class, 'store'])->name('rates.store');
    });
    Route::middleware('can:periods.manage')->group(function () {
        Route::get('periods', [PeriodController::class, 'index'])->name('periods.index');
        Route::put('periods', [PeriodController::class, 'update'])->name('periods.update');
    });
    Route::middleware('can:reports.view')->group(function () {
        Route::get('trial-balance', [ReportController::class, 'trialBalance'])->name('reports.trial-balance');
        Route::get('statement', [ReportController::class, 'statement'])->name('reports.statement');
    });

    Route::middleware('can:reports.owner')->group(function () {
        Route::get('dashboards/owner', [DashboardController::class, 'owner'])->name('dashboards.owner');
        Route::post('dashboards/owner', [DashboardController::class, 'move'])->middleware('can:journal.post')->name('dashboards.owner.move');
    });
    Route::get('dashboards/{section}', [DashboardController::class, 'show'])->whereIn('section', array_keys(\App\Modules\Reports\Services\Dashboards::ALL))->name('dashboards.show');

    Route::middleware('can:reports.financial')->group(function () {
        Route::get('income-statement', [StatementController::class, 'income'])->name('reports.income');
        Route::get('balance-sheet', [StatementController::class, 'balance'])->name('reports.balance');
        Route::get('tax-report', [StatementController::class, 'tax'])->name('reports.tax');
        Route::get('aging/{party}', [StatementController::class, 'aging'])->whereIn('party', ['customers', 'suppliers'])->name('reports.aging');
    });
    Route::middleware('can:import.manage')->group(function () {
        Route::get('import', [ImportController::class, 'show'])->name('import.show');
        Route::get('import/template/{type}', [ImportController::class, 'template'])->whereIn('type', ['items', 'customers', 'suppliers'])->name('import.template');
        Route::post('import', [ImportController::class, 'store'])->name('import.store');
    });
    Route::middleware('can:backup.manage')->group(function () {
        Route::get('backup', [BackupController::class, 'show'])->name('backup.show');
        Route::post('backup', [BackupController::class, 'download'])->middleware('throttle:10,1')->name('backup.download');
        Route::put('backup', [BackupController::class, 'update'])->name('backup.update');
        Route::post('backup/run', [BackupController::class, 'run'])->middleware('throttle:5,1')->name('backup.run');
        Route::post('backup/runs/{run}', [BackupController::class, 'stored'])->middleware('throttle:10,1')->name('backup.stored');
        Route::post('backup/device', [BackupController::class, 'device'])->middleware('throttle:10,1')->name('backup.device');
        Route::post('backup/device/file', [BackupController::class, 'deviceFile'])->middleware('throttle:10,1')->name('backup.device.file');
    });

    Route::get('audit', AuditLogController::class)->middleware('can:audit.view')->name('audit.index');
});
