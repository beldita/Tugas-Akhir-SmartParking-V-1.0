<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SensorTelemetry;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ManualSensorSimulatorController extends Controller
{
    public function index(): JsonResponse
    {
        abort_unless(config('parking.manual_sensor_panel'), 404);

        $activeStatuses = DB::table('sensor_state_periods')
            ->whereNull('valid_until')
            ->pluck('status', 'sensor_id');

        $slotStatuses = DB::table('parking_slots')->pluck('status', 'id');

        $sensors = DB::table('sensors')
            ->leftJoin('parking_nodes', 'sensors.node_id', '=', 'parking_nodes.id')
            ->leftJoin('parking_slots', 'sensors.slot_id', '=', 'parking_slots.id')
            ->orderBy('sensors.type')
            ->orderBy('sensors.code')
            ->get([
                'sensors.id',
                'sensors.code',
                'sensors.type',
                'sensors.mapped_edge_codes',
                'sensors.slot_id',
                'parking_nodes.code as node_code',
                'parking_slots.code as slot_code',
            ])
            ->map(function ($sensor) use ($activeStatuses, $slotStatuses) {
                $status = $activeStatuses[$sensor->id]
                    ?? ($sensor->slot_id ? ($slotStatuses[$sensor->slot_id] ?? 'AVAILABLE') : 'CLEAR');

                return [
                    'code' => $sensor->code,
                    'type' => $sensor->type,
                    'node_code' => $sensor->node_code,
                    'slot_code' => $sensor->slot_code,
                    'mapped_edge_codes' => json_decode($sensor->mapped_edge_codes ?: '[]', true) ?: [],
                    'status' => $status,
                ];
            })
            ->values();

        return response()->json([
            'enabled' => true,
            'sensors' => $sensors,
        ]);
    }

    public function trigger(Request $request, SensorTelemetry $telemetry): JsonResponse
    {
        abort_unless(config('parking.manual_sensor_panel'), 404);

        $data = $request->validate([
            'sensor_code' => ['required', 'string', 'max:100', 'exists:sensors,code'],
            'status' => ['required', 'string', Rule::in(['MEASURED', 'CLEAR', 'BLOCKED', 'PASSING', 'AVAILABLE', 'OCCUPIED'])],
            'length_m' => ['nullable', 'numeric', 'min:0.1', 'max:20'],
        ]);

        if ($data['status'] === 'MEASURED' && empty($data['length_m'])) {
            return response()->json(['message' => 'Panjang kendaraan wajib diisi untuk status MEASURED.'], 422);
        }

        $payload = [
            'event_id' => (string) Str::uuid(),
            'sensor_code' => $data['sensor_code'],
            'status' => $data['status'],
            'observed_at' => CarbonImmutable::now()->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'source' => 'manual_ui',
        ];

        if ($data['status'] === 'MEASURED') {
            $payload['length_m'] = (float) $data['length_m'];
        }

        $result = $telemetry->ingest($payload, $payload);

        // Drain the parking route queue once so manual UI testing shows updated routes immediately
        // even if the user has not started `make route-worker` in another terminal.
        if (config('queue.default') !== 'sync') {
            Artisan::call('queue:work', [
                'connection' => 'database',
                '--queue' => 'parking',
                '--stop-when-empty' => true,
                '--tries' => 1,
                '--quiet' => true,
            ]);
        }

        return response()->json([
            'ok' => true,
            'sensor_code' => $data['sensor_code'],
            'status' => $data['status'],
            'length_m' => $payload['length_m'] ?? null,
            'ingest' => $result,
        ], 201);
    }
}
