<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class OperationalMemoryController extends Controller
{
    /** Read-only source for a future authenticated operator copilot. */
    public function summary(): JsonResponse
    {
        $activeSensors = DB::table('sensor_state_periods as periods')
            ->join('sensors', 'sensors.id', '=', 'periods.sensor_id')
            ->whereNull('periods.valid_until')
            ->orderBy('sensors.code')
            ->get(['sensors.code', 'sensors.type', 'periods.status', 'periods.blocked_edge_codes', 'periods.valid_from']);

        $recentReroutes = DB::table('route_revisions')
            ->whereNotNull('reason')
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['route_session_id', 'revision_no', 'status', 'reason', 'sensor_state_at', 'created_at']);

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'active_sensor_states' => $activeSensors,
            'recent_route_revisions' => $recentReroutes,
            'notice' => 'Read-only operational memory. Verify stale or missing sensor data before action.',
        ]);
    }
}
