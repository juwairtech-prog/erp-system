<?php

use App\Modules\Accounting\Http\Controllers\AccountController;
use App\Modules\Accounting\Http\Controllers\JournalController;
use App\Modules\Accounting\Http\Controllers\PeriodController;
use App\Modules\Accounting\Http\Controllers\RateController;
use App\Modules\Accounting\Http\Controllers\ReportController;
use App\Modules\Core\Http\Controllers\AuditLogController;
use App\Modules\Core\Http\Controllers\AuthController;
use App\Modules\Core\Http\Controllers\BranchController;
use App\Modules\Core\Http\Controllers\HomeController;
use App\Modules\Core\Http\Controllers\RoleController;
use App\Modules\Core\Http\Controllers\SettingController;
use App\Modules\Core\Http\Controllers\SetupController;
use App\Modules\Core\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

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
    Route::post('current-branch', [BranchController::class, 'switch'])->name('branches.switch');

    Route::get('branches', [BranchController::class, 'index'])->middleware('can:branches.view')->name('branches.index');
    Route::resource('branches', BranchController::class)->only(['create', 'store', 'edit', 'update'])->middleware('can:branches.manage');

    Route::get('users', [UserController::class, 'index'])->middleware('can:users.view')->name('users.index');
    Route::resource('users', UserController::class)->only(['create', 'store', 'edit', 'update'])->middleware('can:users.manage');

    Route::resource('roles', RoleController::class)->except('show')->middleware('can:roles.manage');

    Route::get('settings', [SettingController::class, 'edit'])->middleware('can:settings.manage')->name('settings.edit');
    Route::put('settings', [SettingController::class, 'update'])->middleware('can:settings.manage')->name('settings.update');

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

    Route::get('audit', AuditLogController::class)->middleware('can:audit.view')->name('audit.index');
});
