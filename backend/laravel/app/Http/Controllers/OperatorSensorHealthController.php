<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class OperatorSensorHealthController extends Controller
{
    public static function ledPushConfig(): array
    {
        $defaults = [
            'mqtt_enabled' => true,
            'mqtt_retain' => true,
            'enabled' => false,
            'url' => '',
            'method' => 'POST',
            'timeout_s' => 3,
            'slot_endpoints' => [],
        ];

        if (!Schema::hasTable('system_settings')) {
            return $defaults;
        }

        $rows = DB::table('system_settings')
            ->whereIn('key', ['led_mqtt_enabled', 'led_mqtt_retain', 'led_push_enabled', 'led_push_url', 'led_push_method', 'led_push_timeout_s', 'led_slot_endpoints'])
            ->pluck('value', 'key')
            ->all();

        if (array_key_exists('led_mqtt_enabled', $rows) && $rows['led_mqtt_enabled'] !== null) {
            $defaults['mqtt_enabled'] = filter_var($rows['led_mqtt_enabled'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('led_mqtt_retain', $rows) && $rows['led_mqtt_retain'] !== null) {
            $defaults['mqtt_retain'] = filter_var($rows['led_mqtt_retain'], FILTER_VALIDATE_BOOLEAN);
        }
        $defaults['enabled'] = filter_var($rows['led_push_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $defaults['url'] = (string) ($rows['led_push_url'] ?? '');
        $method = strtoupper((string) ($rows['led_push_method'] ?? 'POST'));
        $defaults['method'] = in_array($method, ['POST', 'PUT'], true) ? $method : 'POST';
        $defaults['timeout_s'] = max(1, min(15, (int) ($rows['led_push_timeout_s'] ?? 3)));
        $decoded = isset($rows['led_slot_endpoints']) ? json_decode($rows['led_slot_endpoints'], true) : [];
        $defaults['slot_endpoints'] = is_array($decoded) ? $decoded : [];

        return $defaults;
    }

    public function index(): View
    {
        $data = $this->buildSnapshot();
        $data['ledConfig'] = self::ledPushConfig();
        $data['slotCodes'] = DB::table('parking_slots')->orderBy('code')->pluck('code')->all();

        return view('operator.sensors-health', $data);
    }

    public function saveLedConfig(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'led_mqtt_enabled' => ['nullable', 'boolean'],
            'led_mqtt_retain' => ['nullable', 'boolean'],
            'led_push_enabled' => ['nullable', 'boolean'],
            'led_push_url' => ['nullable', 'url', 'max:255'],
            'led_push_method' => ['required', 'string', Rule::in(['POST', 'PUT'])],
            'led_push_timeout_s' => ['required', 'integer', 'between:1,15'],
            'slot_endpoints' => ['nullable', 'array'],
            'slot_endpoints.*' => ['nullable', 'url', 'max:255'],
        ]);

        $slotEndpoints = [];
        foreach (($validated['slot_endpoints'] ?? []) as $code => $url) {
            $trimmed = trim((string) $url);
            if ($trimmed !== '') {
                $slotEndpoints[strtoupper(trim((string) $code))] = $trimmed;
            }
        }

        $now = now();
        $pairs = [
            'led_mqtt_enabled' => $request->boolean('led_mqtt_enabled') ? '1' : '0',
            'led_mqtt_retain' => $request->boolean('led_mqtt_retain') ? '1' : '0',
            'led_push_enabled' => $request->boolean('led_push_enabled') ? '1' : '0',
            'led_push_url' => trim((string) ($validated['led_push_url'] ?? '')),
            'led_push_method' => strtoupper($validated['led_push_method']),
            'led_push_timeout_s' => (string) (int) $validated['led_push_timeout_s'],
            'led_slot_endpoints' => json_encode($slotEndpoints),
        ];

        foreach ($pairs as $key => $val) {
            DB::table('system_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $val, 'updated_at' => $now, 'created_at' => $now],
            );
        }

        return back()->with('status', 'Pengaturan endpoint pengiriman LED ke device berhasil disimpan.');
    }

    public function data(): JsonResponse
    {
        return response()->json($this->buildSnapshot());
    }

    private function buildSnapshot(): array
    {
        $now = CarbonImmutable::now();

        $eventStats = DB::table('sensor_events')
            ->selectRaw('sensor_id, COUNT(*) as total_events, MAX(received_at) as last_received_at')
            ->groupBy('sensor_id')
            ->get()
            ->keyBy('sensor_id');

        $latestEvents = DB::table('sensor_events as e')
            ->joinSub(
                DB::table('sensor_events')
                    ->selectRaw('sensor_id, MAX(received_at) as max_received')
                    ->groupBy('sensor_id'),
                'latest',
                fn ($join) => $join
                    ->on('e.sensor_id', '=', 'latest.sensor_id')
                    ->on('e.received_at', '=', 'latest.max_received')
            )
            ->get(['e.sensor_id', 'e.status', 'e.source', 'e.received_at'])
            ->keyBy('sensor_id');

        $sensors = DB::table('sensors')
            ->leftJoin('parking_nodes', 'sensors.node_id', '=', 'parking_nodes.id')
            ->leftJoin('parking_slots', 'sensors.slot_id', '=', 'parking_slots.id')
            ->orderBy('sensors.type')
            ->orderBy('sensors.code')
            ->get([
                'sensors.id',
                'sensors.code',
                'sensors.type',
                'parking_nodes.code as node_code',
                'parking_slots.code as slot_code',
            ])
            ->map(function ($s) use ($eventStats, $latestEvents, $now) {
                $stat = $eventStats->get($s->id);
                $latest = $latestEvents->get($s->id);

                $health = 'OFFLINE';
                $ageHuman = 'Belum pernah kirim';
                $lastIso = null;
                $minutesAgo = null;

                if ($stat && $stat->last_received_at) {
                    $dt = CarbonImmutable::parse($stat->last_received_at);
                    $lastIso = $dt->toIso8601String();
                    $minutesAgo = (int) $dt->diffInMinutes($now);
                    $ageHuman = $dt->diffForHumans($now);

                    if ($minutesAgo < 5) {
                        $health = 'ONLINE';
                    } elseif ($minutesAgo < 60) {
                        $health = 'STALE';
                    } else {
                        $health = 'OFFLINE';
                    }
                }

                return [
                    'code' => $s->code,
                    'type' => $s->type,
                    'target' => $s->node_code ?: ($s->slot_code ? "Slot {$s->slot_code}" : '—'),
                    'health' => $health,
                    'last_status' => $latest->status ?? '—',
                    'last_source' => $latest->source ?? '—',
                    'last_received_at' => $lastIso,
                    'age_human' => $ageHuman,
                    'minutes_ago' => $minutesAgo,
                    'total_events' => (int) ($stat->total_events ?? 0),
                ];
            })
            ->values();

        $summary = [
            'total' => $sensors->count(),
            'online' => $sensors->where('health', 'ONLINE')->count(),
            'stale' => $sensors->where('health', 'STALE')->count(),
            'offline' => $sensors->where('health', 'OFFLINE')->count(),
            'total_events' => (int) $sensors->sum('total_events'),
        ];

        $recentEvents = DB::table('sensor_events as e')
            ->join('sensors as s', 's.id', '=', 'e.sensor_id')
            ->orderByDesc('e.received_at')
            ->limit(20)
            ->get(['s.code as sensor_code', 's.type as sensor_type', 'e.status', 'e.source', 'e.observed_at', 'e.received_at'])
            ->map(function ($e) {
                $dt = CarbonImmutable::parse($e->received_at);

                return [
                    'sensor_code' => $e->sensor_code,
                    'sensor_type' => $e->sensor_type,
                    'status' => $e->status,
                    'source' => $e->source,
                    'received_time' => $dt->format('d/m H:i:s'),
                    'age_human' => $dt->diffForHumans(),
                ];
            })
            ->values();

        return [
            'checked_at' => $now->toIso8601String(),
            'summary' => $summary,
            'sensors' => $sensors,
            'recent_events' => $recentEvents,
        ];
    }
}
