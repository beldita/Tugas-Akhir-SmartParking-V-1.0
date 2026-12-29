<?php

use App\Http\Controllers\OperatorAlgorithmController;
use App\Http\Controllers\OperatorAuthController;
use App\Http\Controllers\OperatorDashboardController;
use App\Http\Controllers\OperatorMqttController;
use App\Http\Controllers\OperatorProfileController;
use App\Http\Controllers\OperatorSensorHealthController;
use App\Http\Controllers\OperatorSettingsController;
use App\Http\Controllers\ParkingRouteController;
use Illuminate\Support\Facades\Route;

// Public Driver Navigation & Preview
Route::get('/', [ParkingRouteController::class, 'navigate'])->name('parking.navigate');
Route::get('/preview', [ParkingRouteController::class, 'show'])->name('parking.show');
Route::post('/parking/preview', [ParkingRouteController::class, 'plan'])->name('parking.preview');

// Operator Authentication
Route::get('/operator/login', [OperatorAuthController::class, 'showLogin'])->name('login');
Route::post('/operator/login', [OperatorAuthController::class, 'login'])->name('operator.login.submit');
Route::post('/operator/logout', [OperatorAuthController::class, 'logout'])->name('operator.logout');

// Authenticated Operator Dashboard & Parameter Editor
Route::middleware('auth')->prefix('operator')->name('operator.')->group(function () {
    Route::get('/', [OperatorDashboardController::class, 'index'])->name('dashboard');
    Route::get('/topology', [OperatorDashboardController::class, 'topology'])->name('topology');
    Route::get('/mqtt', [OperatorMqttController::class, 'index'])->name('mqtt');
    Route::put('/mqtt', [OperatorMqttController::class, 'update'])->name('mqtt.update');
    Route::post('/mqtt/test', [OperatorMqttController::class, 'testConnection'])->name('mqtt.test');
    Route::get('/settings', [OperatorSettingsController::class, 'index'])->name('settings');
    Route::put('/settings', [OperatorSettingsController::class, 'update'])->name('settings.update');
    Route::get('/algorithm', [OperatorAlgorithmController::class, 'index'])->name('algorithm');
    Route::put('/algorithm/params', [OperatorAlgorithmController::class, 'updateParams'])->name('algorithm.params.update');
    Route::post('/algorithm/params/reset', [OperatorAlgorithmController::class, 'resetParams'])->name('algorithm.params.reset');
    Route::put('/algorithm/edges', [OperatorAlgorithmController::class, 'updateEdgesBulk'])->name('algorithm.edges.update');
    Route::put('/algorithm/nodes', [OperatorAlgorithmController::class, 'updateNodesBulk'])->name('algorithm.nodes.update');
    Route::get('/sensors-health', [OperatorSensorHealthController::class, 'index'])->name('sensors-health');
    Route::get('/sensors-health/data', [OperatorSensorHealthController::class, 'data'])->name('sensors-health.data');
    Route::put('/sensors-health/led-config', [OperatorSensorHealthController::class, 'saveLedConfig'])->name('sensors-health.led-config');
    Route::get('/profile', [OperatorProfileController::class, 'show'])->name('profile');
    Route::put('/profile', [OperatorProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [OperatorProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/settings/slot-types', [OperatorSettingsController::class, 'storeSlotType'])->name('settings.slot-types.store');
    Route::put('/settings/slot-types/{code}', [OperatorSettingsController::class, 'updateSlotType'])->name('settings.slot-types.update');
    Route::delete('/settings/slot-types/{code}', [OperatorSettingsController::class, 'deleteSlotType'])->name('settings.slot-types.delete');
    Route::post('/settings/reset-defaults', [OperatorSettingsController::class, 'resetDefaults'])->name('settings.reset-defaults');

    Route::post('/floors', [OperatorDashboardController::class, 'storeFloor'])->name('floors.store');
    Route::put('/floors/{floor}', [OperatorDashboardController::class, 'updateFloor'])->whereUuid('floor')->name('floors.update');
    Route::delete('/floors/{floor}', [OperatorDashboardController::class, 'deleteFloor'])->whereUuid('floor')->name('floors.delete');
    Route::post('/nodes', [OperatorDashboardController::class, 'storeNode'])->name('nodes.store');
    Route::post('/edges', [OperatorDashboardController::class, 'storeEdge'])->name('edges.store');
    Route::post('/slots', [OperatorDashboardController::class, 'storeSlot'])->name('slots.store');
    Route::post('/sensors', [OperatorDashboardController::class, 'storeSensor'])->name('sensors.store');

    Route::put('/slots/{slot}', [OperatorDashboardController::class, 'updateSlot'])->whereUuid('slot')->name('slots.update');
    Route::delete('/slots/{slot}', [OperatorDashboardController::class, 'deleteSlot'])->whereUuid('slot')->name('slots.delete');
    Route::put('/edges/{edge}', [OperatorDashboardController::class, 'updateEdge'])->whereUuid('edge')->name('edges.update');
    Route::delete('/edges/{edge}', [OperatorDashboardController::class, 'deleteEdge'])->whereUuid('edge')->name('edges.delete');
    Route::put('/nodes/{node}', [OperatorDashboardController::class, 'updateNode'])->whereUuid('node')->name('nodes.update');
    Route::delete('/nodes/{node}', [OperatorDashboardController::class, 'deleteNode'])->whereUuid('node')->name('nodes.delete');
    Route::put('/sensors/{sensor}', [OperatorDashboardController::class, 'updateSensor'])->whereUuid('sensor')->name('sensors.update');
    Route::delete('/sensors/{sensor}', [OperatorDashboardController::class, 'deleteSensor'])->whereUuid('sensor')->name('sensors.delete');
});
