<?php

use App\Http\Controllers\Api\SensorTelemetryController;
use App\Http\Controllers\Api\OperationalMemoryController;
use App\Http\Controllers\Api\DriverSessionController;
use App\Http\Controllers\Api\LedIndicatorController;
use App\Http\Controllers\Api\ManualSensorSimulatorController;
use App\Http\Controllers\Api\ParkingTopologyController;
use App\Http\Controllers\Api\SystemCheckController;
use Illuminate\Support\Facades\Route;

Route::get('/system/health', [SystemCheckController::class, 'health']);
Route::get('/system/mqtt-config', [SystemCheckController::class, 'mqttConfig']);
Route::post('/system/simulate', [SystemCheckController::class, 'simulate']);
Route::post('/system/simulate/reset-gate', [SystemCheckController::class, 'resetGate']);
Route::get('/leds/slots', [LedIndicatorController::class, 'index']);
Route::get('/leds/slots/{code}', [LedIndicatorController::class, 'show']);
Route::post('/leds/slots/{code}/command', [LedIndicatorController::class, 'command']);
Route::post('/telemetry/sensors', [SensorTelemetryController::class, 'store']);
Route::get('/parking/topology', [ParkingTopologyController::class, 'show']);
Route::get('/parking/manual-sensors', [ManualSensorSimulatorController::class, 'index']);
Route::post('/parking/manual-sensors/trigger', [ManualSensorSimulatorController::class, 'trigger']);
Route::post('/parking/sessions', [DriverSessionController::class, 'store']);
Route::get('/parking/sessions/{session}', [DriverSessionController::class, 'show'])->whereUuid('session');
Route::post('/parking/sessions/{session}/position', [DriverSessionController::class, 'confirm'])->whereUuid('session');
Route::delete('/parking/sessions/{session}', [DriverSessionController::class, 'destroy'])->whereUuid('session');
Route::middleware('auth')->get('/copilot/operational-summary', [OperationalMemoryController::class, 'summary']);
