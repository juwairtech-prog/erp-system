<?php

use App\Modules\HR\Http\Controllers\DeviceController;
use Illuminate\Support\Facades\Route;

// أجهزة البصمة: بلا جلسة ولا رمز حماية نماذج، لأنها ليست متصفحًا
Route::match(['get', 'post'], 'iclock/{action}', DeviceController::class)->whereIn('action', ['cdata', 'getrequest', 'devicecmd', 'ping', 'registry'])->middleware('throttle:devices');
