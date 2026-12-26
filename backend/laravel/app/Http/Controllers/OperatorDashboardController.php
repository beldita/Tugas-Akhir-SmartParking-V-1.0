<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OperatorDashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $revision = DB::table('parking_topology_revisions')->where('is_active', true)->first();
        abort_unless($revision, 503, 'Topologi parkir aktif belum tersedia.');

        $floor = $request->string('floor')->toString();
        $status = $request->string('status')->toString();
        $floors = DB::table('parking_floors')->where('topology_revision_id', $revision->id)->orderBy('level')->get();
        $slotQuery = DB::table('parking_slots')->where('topology_revision_id', $revision->id);
        if (in_array($floor, $floors->pluck('code')->all(), true)) {
            $slotQuery->where('floor_code', $floor);
        } else {
            $floor = '';
        }
        if (in_array($status, ['AVAILABLE', 'RESERVED', 'OCCUPIED', 'UNAVAILABLE'], true)) {
            $slotQuery->where('status', $status);
        } else {
            $status = '';
        }

        $slotSummary = DB::table('parking_slots')
            ->where('topology_revision_id', $revision->id)
            ->selectRaw("count(*) as total, sum(case when status = 'AVAILABLE' then 1 else 0 end) as available, sum(case when status = 'RESERVED' then 1 else 0 end) as reserved, sum(case when status not in ('AVAILABLE', 'RESERVED') then 1 else 0 end) as unavailable")
            ->first();

        $latestRevision = DB::table('route_revisions as rr')
            ->selectRaw('rr.route_session_id, max(rr.revision_number) as revision_number')
            ->groupBy('rr.route_session_id');

        return view('operator.dashboard', [
            'revision' => $revision,
            'floors' => $floors,
            'floor' => $floor,
            'status' => $status,
            'slots' => $slotQuery->orderBy('floor_code')->orderBy('code')->get(),
            'nodes' => DB::table('parking_nodes')->where('topology_revision_id', $revision->id)->get(),
            'edges' => DB::table('parking_edges')->where('topology_revision_id', $revision->id)->get(),
            'slotSummary' => $slotSummary,
            'activeSessions' => DB::table('route_sessions as rs')
                ->leftJoinSub($latestRevision, 'latest', fn ($join) => $join->on('latest.route_session_id', '=', 'rs.id'))
                ->leftJoin('route_revisions as rr', fn ($join) => $join->on('rr.route_session_id', '=', 'rs.id')->on('rr.revision_number', '=', 'latest.revision_number'))
                ->where('rs.topology_revision_id', $revision->id)
                ->where('rs.status', 'ACTIVE')
                ->orderByDesc('rs.updated_at')
                ->limit(8)
                ->get(['rs.public_token', 'rs.vehicle_type', 'rs.origin_node_code', 'rs.selected_slot_code', 'rs.updated_at', 'rr.revision_number', 'rr.total_cost_m']),
            'events' => DB::table('sensor_events')->latest('observed_at')->limit(12)->get(),
            'blockedPeriods' => DB::table('sensor_state_periods')->whereNull('ended_at')->where('status', 'BLOCKED')->latest('observed_at')->get(),
        ]);
    }
}
