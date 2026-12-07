<?php

use App\Http\Controllers\BookingPaymentController;
use App\Http\Controllers\GivingController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/response-page', [GivingController::class, 'callback']);
Route::get('/payment/cancelled', [GivingController::class, 'cancelled']);
Route::get('/response-page/counselling', [BookingPaymentController::class, 'callback']);
Route::get('/payment/cancelled/counselling', [BookingPaymentController::class, 'cancelled']);
