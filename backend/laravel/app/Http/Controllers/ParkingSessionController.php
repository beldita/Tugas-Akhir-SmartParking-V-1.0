<?php

namespace App\Http\Controllers;

use App\Services\ParkingRoutePlanner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ParkingSessionController extends Controller
{
    public function store(Request $request, ParkingRoutePlanner $planner)
    {
        $data = $request->validate(['vehicle_type' => 'required|string|max:30', 'length_m' => 'required|numeric|min:0.1', 'width_m' => 'required|numeric|min:0.1', 'origin_node_id' => 'nullable|string']);
        $result = $planner->create($data);

        return $request->expectsJson() ? response()->json($result, 201) : redirect()->route('driver.session', $result['session']->public_token);
    }

    public function show(string $token)
    {
        $session = DB::table('route_sessions')->where('public_token', $token)->first();
        abort_unless($session, 404);
        $route = DB::table('route_revisions')->where('route_session_id', $session->id)->latest('revision_number')->first();
        $nodes = DB::table('parking_nodes')->where('topology_revision_id', $session->topology_revision_id)->get();
        $edges = DB::table('parking_edges')->where('topology_revision_id', $session->topology_revision_id)->get();
        $slots = DB::table('parking_slots')->where('topology_revision_id', $session->topology_revision_id)->get();
        $revisions = DB::table('route_revisions')->where('route_session_id', $session->id)->latest('revision_number')->get();

        return request()->expectsJson() ? response()->json(compact('session', 'route', 'nodes', 'edges', 'slots', 'revisions')) : view('driver.session', compact('session', 'route', 'nodes', 'edges', 'slots', 'revisions'));
    }
}
