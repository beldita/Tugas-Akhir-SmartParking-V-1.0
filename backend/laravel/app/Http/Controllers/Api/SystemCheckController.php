<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SensorTelemetry;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class SystemCheckController extends Controller
{
    public function mqttConfig(Request $request): JsonResponse
    {
        $token = config('parking.telemetry_token');
        abort_if($token && !hash_equals($token, (string) $request->header('X-Parking-Telemetry-Token')), 403);

        $settings = \App\Http\Controllers\OperatorMqttController::currentSettings();
        $prefix = trim($settings['mqtt_topic_prefix'], '/');
        $site = trim($settings['mqtt_site'], '/');

        return response()->json([
            'mqtt_host' => $settings['mqtt_host'],
            'mqtt_port' => (int) $settings['mqtt_port'],
            'mqtt_site' => $site,
            'mqtt_topic_prefix' => $prefix,
            'topic' => "{$prefix}/{$site}/sensors/+/telemetry",
            'ingest_url' => url('/api/telemetry/sensors'),
        ]);
    }

    public function health(): JsonResponse
    {
        // 1. PostgreSQL + active topology summary
        $db = $this->measure(function () {
            DB::select('select 1');
            $topology = ParkingTopologyController::snapshot();

            return [
                'version' => $topology['version'],
                'floors' => count($topology['floors'] ?? []),
                'nodes' => count($topology['nodes'] ?? []),
                'edges' => count($topology['edges'] ?? []),
                'slots' => count($topology['slots'] ?? []),
                'sensors' => DB::table('sensors')->count(),
                'blocked_edges' => count($topology['blocked_edge_codes'] ?? []),
            ];
        });

        // 2. Redis cache
        $redis = $this->measure(function () {
            $key = 'system:health:ping';
            Cache::put($key, 'ok', 10);
            $val = Cache::get($key);
            if ($val !== 'ok') {
                throw new \RuntimeException('Cache read-back mismatch');
            }

            return ['driver' => config('cache.default')];
        });

        // 3. FastAPI Route Planner (A* + Dijkstra)
        $plannerUrl = rtrim((string) config('parking.algorithm_url', 'http://algorithm:8001'), '/');
        $planner = $this->measure(function () use ($plannerUrl) {
            $res = Http::timeout(4)->get("{$plannerUrl}/health");
            if (!$res->ok()) {
                throw new \RuntimeException("HTTP {$res->status()}");
            }

            return ['url' => $plannerUrl, 'response' => $res->json()];
        });

        // 4. EMQX MQTT Broker (TCP socket connectivity check using dynamic web settings)
        $mqttSettings = \App\Http\Controllers\OperatorMqttController::currentSettings();
        $mqttHost = (string) $mqttSettings['mqtt_host'];
        $mqttPort = (int) $mqttSettings['mqtt_port'];
        $mqtt = $this->measure(function () use ($mqttHost, $mqttPort) {
            $errno = 0;
            $errstr = '';
            $sock = @fsockopen($mqttHost, $mqttPort, $errno, $errstr, 3);
            if (!$sock) {
                throw new \RuntimeException("Socket {$mqttHost}:{$mqttPort} gagal ({$errstr})");
            }
            fclose($sock);

            return ['host' => $mqttHost, 'port' => $mqttPort];
        });

        $allOk = $db['ok'] && $redis['ok'] && $planner['ok'] && $mqtt['ok'];

        $sensors = DB::table('sensors')
            ->leftJoin('parking_nodes', 'sensors.node_id', '=', 'parking_nodes.id')
            ->leftJoin('parking_slots', 'sensors.slot_id', '=', 'parking_slots.id')
            ->orderBy('sensors.type')
            ->orderBy('sensors.code')
            ->get([
                'sensors.code',
                'sensors.type',
                'parking_nodes.code as node_code',
                'parking_slots.code as slot_code',
            ]);

        return response()->json([
            'ok' => $allOk,
            'checked_at' => now()->toIso8601String(),
            'services' => [
                'database' => $db,
                'redis' => $redis,
                'planner' => $planner,
                'mqtt' => $mqtt,
            ],
            'sensors' => $sensors,
        ], $allOk ? 200 : 503);
    }

    public function simulate(Request $request, SensorTelemetry $telemetry): JsonResponse
    {
        $data = $request->validate([
            'sensor_code' => ['required', 'string', 'max:100', 'exists:sensors,code'],
            'status' => ['required', 'string', Rule::in(['MEASURED', 'CLEAR', 'BLOCKED', 'PASSING', 'AVAILABLE', 'OCCUPIED'])],
            'length_m' => ['nullable', 'numeric', 'min:0.1', 'max:20'],
        ]);

        if ($data['status'] === 'MEASURED' && empty($data['length_m'])) {
            return response()->json(['message' => 'Panjang kendaraan wajib diisi untuk status MEASURED.'], 422);
        }

        $observed = CarbonImmutable::now()->utc();

        // PostgreSQL timestamp(0) rounds microseconds to whole seconds, so rapid back-to-back
        // simulator events (e.g. open session -> MEASURED, or CLEAR -> BLOCKED) can land on
        // the exact same second or 1s behind a rounded-up created_at/valid_from and be ignored.
        $sensorId = DB::table('sensors')->where('code', $data['sensor_code'])->value('id');
        if ($sensorId) {
            $latestValidFrom = DB::table('sensor_state_periods')
                ->where('sensor_id', $sensorId)
                ->whereNull('valid_until')
                ->orderByDesc('valid_from')
                ->value('valid_from');
            if ($latestValidFrom) {
                $minNext = CarbonImmutable::parse($latestValidFrom)->utc()->addSecond();
                if ($observed->lessThan($minNext)) {
                    $observed = $minNext;
                }
            }
        }

        if ($data['status'] === 'MEASURED') {
            $pendingCreatedAt = DB::table('route_sessions')
                ->whereNull('vehicle_length_m')
                ->whereNull('ended_at')
                ->orderByDesc('created_at')
                ->value('created_at');
            if ($pendingCreatedAt) {
                $minAfterOpen = CarbonImmutable::parse($pendingCreatedAt)->utc()->addSecond();
                if ($observed->lessThan($minAfterOpen)) {
                    $observed = $minAfterOpen;
                }
            }
        }

        $payload = [
            'event_id' => (string) Str::uuid(),
            'sensor_code' => $data['sensor_code'],
            'status' => $data['status'],
            'observed_at' => $observed->format('Y-m-d\TH:i:s.u\Z'),
            'source' => 'system_check_ui',
        ];

        if ($data['status'] === 'MEASURED') {
            $payload['length_m'] = (float) $data['length_m'];
        }

        $ingest = $telemetry->ingest($payload, $payload);

        // Only spawn queue:work if there is actually a pending job in the parking queue
        if (config('queue.default') !== 'sync' && DB::table('jobs')->where('queue', 'parking')->exists()) {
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
            'event_id' => $payload['event_id'],
            'sensor_code' => $data['sensor_code'],
            'status' => $data['status'],
            'length_m' => $payload['length_m'] ?? null,
            'ingest' => $ingest,
        ], 201);
    }

    public function resetGate(Request $request): JsonResponse
    {
        $gateCode = trim((string) $request->input('gate_code', ''));
        $includeActive = $request->boolean('include_active', false);
        $query = DB::table('route_sessions')->whereNull('ended_at');

        if (!$includeActive) {
            $query->whereNull('vehicle_length_m');
        }

        if ($gateCode !== '') {
            $gateId = DB::table('parking_nodes')
                ->where('code', $gateCode)
                ->where('type', 'ENTRY')
                ->value('id');
            if ($gateId) {
                $query->where('gate_node_id', $gateId);
            }
        }

        $cleared = $query->update([
            'ended_at' => now(),
            'selected_slot_id' => null,
            'updated_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'cleared_sessions' => $cleared,
        ]);
    }

    private function measure(callable $callback): array
    {
        $start = microtime(true);
        try {
            $meta = $callback();

            return [
                'ok' => true,
                'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                'meta' => $meta,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                'error' => $e->getMessage(),
            ];
        }
    }
}
