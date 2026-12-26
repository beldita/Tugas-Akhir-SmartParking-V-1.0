<?php

use App\Http\Controllers\ParkingSessionController;
use App\Http\Controllers\SensorTelemetryController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::post('/telemetry/sensors', [SensorTelemetryController::class, 'store']);
Route::post('/parking-sessions', [ParkingSessionController::class, 'store']);
Route::get('/parking-sessions/{token}', [ParkingSessionController::class, 'show']);
Route::get('/copilot/operational-summary', function () {
    return response()->json(['active_routes' => DB::table('route_sessions')->where('status', 'ACTIVE')->count(), 'available_slots' => DB::table('parking_slots')->where('status', 'AVAILABLE')->count()]);
})->middleware('auth');
Route::get('/operational-state', function () {
    return response()->json(['slots' => DB::table('parking_slots')->get(), 'events' => DB::table('sensor_events')->latest('observed_at')->limit(10)->get()]);
})->middleware('auth');
