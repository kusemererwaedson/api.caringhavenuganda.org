<?php

use App\Http\Controllers\PaymentNotificationController;
use Illuminate\Support\Facades\Route;

Route::match(['get', 'post'], '/ipn', [PaymentNotificationController::class, 'ipn'])
    ->middleware('throttle:60,1');
