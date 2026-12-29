<?php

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

    Route::get('audit', AuditLogController::class)->middleware('can:audit.view')->name('audit.index');
});
