<?php

use App\Http\Controllers\OperatorAuthController;
use App\Http\Controllers\OperatorDashboardController;
use App\Http\Controllers\ParkingSessionController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('driver.start');
})->name('driver.start');
Route::post('/parking-sessions', [ParkingSessionController::class, 'store'])->name('driver.session.store');
Route::get('/parking-sessions/{token}', [ParkingSessionController::class, 'show'])->name('driver.session');
Route::get('/operator', OperatorDashboardController::class)->middleware('auth')->name('operator.dashboard');
Route::get('/login', [OperatorAuthController::class, 'form'])->name('login');
Route::post('/login', [OperatorAuthController::class, 'login'])->name('operator.login');
Route::post('/logout', [OperatorAuthController::class, 'logout'])->middleware('auth')->name('operator.logout');
