<?php

namespace App\Http\Controllers;

use App\Events\ParkingStateUpdated;
use App\Services\ParkingRoutePlanner;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SensorTelemetryController extends Controller
{
    public function store(Request $request, ParkingRoutePlanner $planner)
    {
        $data = $request->validate(['event_id' => 'required|uuid', 'sensor_code' => 'required|string', 'status' => 'required|in:AVAILABLE,OCCUPIED,CLEAR,BLOCKED', 'observed_at' => 'required|date', 'blocked_edge_codes' => 'array']);
        if (DB::table('sensor_events')->where('event_id', $data['event_id'])->exists()) {
            return response()->json(['status' => 'duplicate']);
        }
        $stateChanged = DB::transaction(function () use ($data) {
            DB::table('sensor_events')->insert(['event_id' => $data['event_id'], 'sensor_code' => $data['sensor_code'], 'status' => $data['status'], 'blocked_edge_codes' => json_encode($data['blocked_edge_codes'] ?? []), 'observed_at' => $data['observed_at'], 'received_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $current = DB::table('sensor_state_periods')->where('sensor_code', $data['sensor_code'])->whereNull('ended_at')->latest('observed_at')->first();
            if ($current && Carbon::parse($data['observed_at'])->lte(Carbon::parse($current->observed_at))) {
                return false;
            }

            if ($current) {
                DB::table('sensor_state_periods')->where('id', $current->id)->update(['ended_at' => now()]);
            }
            DB::table('sensor_state_periods')->insert(['sensor_code' => $data['sensor_code'], 'status' => $data['status'], 'blocked_edge_codes' => json_encode($data['blocked_edge_codes'] ?? []), 'observed_at' => $data['observed_at'], 'created_at' => now(), 'updated_at' => now()]);

            return true;
        });
        if ($stateChanged && ($data['status'] ?? '') === 'BLOCKED') {
            $planner->rerouteAffected($data['blocked_edge_codes'] ?? []);
        }
        if ($stateChanged) {
            ParkingStateUpdated::dispatch(['sensor_code' => $data['sensor_code'], 'status' => $data['status'], 'blocked_edge_codes' => $data['blocked_edge_codes'] ?? []]);
        }

        return response()->json(['status' => 'accepted'], 202);
    }
}
