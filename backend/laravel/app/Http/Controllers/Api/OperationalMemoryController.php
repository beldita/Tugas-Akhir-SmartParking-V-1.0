<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OperationalMemoryController extends Controller
{
    /** Read-only source for a future authenticated operator copilot. */
    public function summary(): JsonResponse
    {
        $topology = ParkingTopologyController::snapshot();
        $slots = collect($topology['slots'] ?? []);
        $totalSlots = $slots->count();
        $availableSlots = $slots->where('status', 'AVAILABLE')->count();
        $reservedSlots = $slots->where('status', 'RESERVED')->count();
        $occupiedSlots = $slots->where('status', 'OCCUPIED')->count();
        $usedSlots = $occupiedSlots + $reservedSlots;
        $occupancyPct = $totalSlots > 0 ? (int) round(($usedSlots / $totalSlots) * 100) : 0;

        $activeSessions = Schema::hasTable('route_sessions')
            ? DB::table('route_sessions')
                ->whereNull('ended_at')
                ->where(function ($query) {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->count()
            : 0;

        $blockedEdges = count($topology['blocked_edge_codes'] ?? []);

        $activeSensors = DB::table('sensor_state_periods as periods')
            ->join('sensors', 'sensors.id', '=', 'periods.sensor_id')
            ->whereNull('periods.valid_until')
            ->orderBy('sensors.code')
            ->get(['sensors.code', 'sensors.type', 'periods.status', 'periods.blocked_edge_codes', 'periods.valid_from']);

        $recentReroutes = DB::table('route_revisions')
            ->whereNotNull('reason')
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['route_session_id', 'revision_no', 'status', 'reason', 'selected_slot_code', 'total_cost_m', 'sensor_state_at', 'created_at']);

        $copilotSummary = "Tersedia {$availableSlots} dari {$totalSlots} slot ({$occupancyPct}% terpakai: {$occupiedSlots} terisi fisik, {$reservedSlots} dipesan) · {$activeSessions} sesi kendaraan aktif · "
            .($blockedEdges > 0
                ? "PERHATIAN: {$blockedEdges} ruas terhalang, periksa kondisi lapangan."
                : 'seluruh koridor terpantau lancar.');

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'stats' => [
                'total_slots' => $totalSlots,
                'available_slots' => $availableSlots,
                'reserved_slots' => $reservedSlots,
                'occupied_slots' => $occupiedSlots,
                'occupancy_pct' => $occupancyPct,
                'active_sessions' => $activeSessions,
                'blocked_edges' => $blockedEdges,
                'floors_count' => count($topology['floors'] ?? []),
                'sensors_count' => Schema::hasTable('sensors') ? DB::table('sensors')->count() : 0,
            ],
            'copilot_summary' => $copilotSummary,
            'active_sensor_states' => $activeSensors,
            'recent_route_revisions' => $recentReroutes,
            'notice' => 'Read-only operational memory. Verify stale or missing sensor data before action.',
        ]);
    }
}
