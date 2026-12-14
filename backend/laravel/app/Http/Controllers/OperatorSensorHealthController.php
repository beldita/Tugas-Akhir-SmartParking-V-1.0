<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class OperatorSensorHealthController extends Controller
{
    public function index(): View
    {
        return view('operator.sensors-health', $this->buildSnapshot());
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
