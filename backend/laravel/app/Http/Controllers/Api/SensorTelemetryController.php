<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SensorTelemetry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SensorTelemetryController extends Controller
{
    public function store(Request $request, SensorTelemetry $telemetry): JsonResponse
    {
        $token = config('parking.telemetry_token');
        abort_if($token && !hash_equals($token, (string) $request->header('X-Parking-Telemetry-Token')), 403);

        $data = $request->validate([
            'event_id' => ['required', 'uuid'],
            'sensor_code' => ['required', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'detected' => ['sometimes', 'boolean'],
            'occupied' => ['sometimes', 'boolean'],
            'observed_at' => ['required', 'date'],
            'source' => ['required', 'string', 'max:100'],
            'blocked_edge_codes' => ['sometimes', 'array'],
            'blocked_edge_codes.*' => ['string', 'max:100'],
            'length_m' => ['sometimes', 'numeric', 'min:0.01', 'max:9999.99'],
        ]);

        // Map simple ESP32 boolean payloads (true/false) cleanly to canonical sensor statuses
        if (empty($data['status'])) {
            if (array_key_exists('occupied', $data)) {
                $data['status'] = $data['occupied'] ? 'OCCUPIED' : 'AVAILABLE';
            } elseif (array_key_exists('detected', $data)) {
                $sensorType = \Illuminate\Support\Facades\DB::table('sensors')
                    ->where('code', $data['sensor_code'])
                    ->value('type');
                if ($sensorType === 'SLOT_OCCUPANCY') {
                    $data['status'] = $data['detected'] ? 'OCCUPIED' : 'AVAILABLE';
                } elseif ($sensorType === 'INTERSECTION_OBSTACLE') {
                    $data['status'] = $data['detected'] ? 'PASSING' : 'CLEAR';
                }
            } elseif (isset($data['length_m'])) {
                $data['status'] = 'MEASURED';
            }
        }

        abort_if(empty($data['status']), 422, 'Provide status, length_m, occupied (bool), or detected (bool).');

        $result = $telemetry->ingest($data, $request->json()->all());

        return response()->json($result, $result['duplicate'] ? 200 : 201);
    }
}
