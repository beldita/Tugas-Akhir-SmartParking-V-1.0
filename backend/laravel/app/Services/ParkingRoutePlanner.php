<?php

namespace App\Services;

use App\Events\RouteUpdated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ParkingRoutePlanner
{
    public function create(array $vehicle): array
    {
        return DB::transaction(function () use ($vehicle) {
            $revision = DB::table('parking_topology_revisions')->where('is_active', true)->first();
            abort_unless($revision, 503, 'No active parking topology.');
            $snapshot = $this->snapshot($revision->id, $revision->code);
            $payload = array_merge($snapshot, ['origin_node_id' => $vehicle['origin_node_id'] ?? 'L1-ENTRY', 'vehicle' => ['vehicle_type' => $vehicle['vehicle_type'], 'length_m' => $vehicle['length_m'], 'width_m' => $vehicle['width_m']]]);
            $plan = Http::timeout(5)->post(config('services.parking_algorithm.url').'/route-plans', $payload)->throw()->json();
            $sessionId = DB::table('route_sessions')->insertGetId(['public_token' => (string) Str::uuid(), 'topology_revision_id' => $revision->id, 'vehicle_type' => $vehicle['vehicle_type'], 'vehicle_length_m' => $vehicle['length_m'], 'vehicle_width_m' => $vehicle['width_m'], 'origin_node_code' => $payload['origin_node_id'], 'selected_slot_code' => $plan['selected_slot_id'] ?? null, 'status' => $plan['status'], 'created_at' => now(), 'updated_at' => now()]);
            DB::table('route_revisions')->insert(['route_session_id' => $sessionId, 'revision_number' => 1, 'selected_slot_code' => $plan['selected_slot_id'] ?? null, 'route_nodes' => isset($plan['route']) ? json_encode($plan['route']['nodes']) : null, 'route_edge_codes' => isset($plan['route']) ? json_encode($plan['route']['edge_ids']) : null, 'total_cost_m' => $plan['route']['total_cost_m'] ?? null, 'blocked_edge_codes' => json_encode($plan['blocked_edge_ids'] ?? []), 'status' => $plan['status'], 'created_at' => now(), 'updated_at' => now()]);
            if (($plan['status'] ?? '') === 'SUCCESS') {
                DB::table('parking_slots')->where('topology_revision_id', $revision->id)->where('code', $plan['selected_slot_id'])->update(['status' => 'RESERVED', 'updated_at' => now()]);
            }

            return $this->session($sessionId);
        });
    }

    public function session(int $id): array
    {
        return ['session' => DB::table('route_sessions')->where('id', $id)->first(), 'route' => DB::table('route_revisions')->where('route_session_id', $id)->latest('revision_number')->first()];
    }

    public function rerouteAffected(array $blockedEdges): void
    {
        if (! $blockedEdges) {
            return;
        }
        foreach (DB::table('route_sessions')->where('status', 'ACTIVE')->get() as $session) {
            $current = DB::table('route_revisions')->where('route_session_id', $session->id)->latest('revision_number')->first();
            $routeEdges = json_decode($current->route_edge_codes ?? '[]', true) ?: [];
            if (! array_intersect($blockedEdges, $routeEdges)) {
                continue;
            }
            $revision = DB::table('parking_topology_revisions')->where('id', $session->topology_revision_id)->first();
            $snapshot = $this->snapshot($revision->id, $revision->code);
            $response = Http::timeout(5)->post(config('services.parking_algorithm.url').'/route-paths', array_merge($snapshot, ['origin_node_id' => $session->origin_node_code, 'target_node_id' => $session->selected_slot_code]))->json();
            $number = $current->revision_number + 1;
            DB::table('route_revisions')->insert(['route_session_id' => $session->id, 'revision_number' => $number, 'selected_slot_code' => $session->selected_slot_code, 'route_nodes' => isset($response['route']) ? json_encode($response['route']['nodes']) : null, 'route_edge_codes' => isset($response['route']) ? json_encode($response['route']['edge_ids']) : null, 'total_cost_m' => $response['route']['total_cost_m'] ?? null, 'blocked_edge_codes' => json_encode($blockedEdges), 'status' => $response['status'] ?? 'NO_ROUTE', 'created_at' => now(), 'updated_at' => now()]);
            if (($response['status'] ?? '') !== 'SUCCESS') {
                $fallback = Http::timeout(5)->post(config('services.parking_algorithm.url').'/route-plans', array_merge($snapshot, ['origin_node_id' => $session->origin_node_code, 'vehicle' => ['vehicle_type' => $session->vehicle_type, 'length_m' => (float) $session->vehicle_length_m, 'width_m' => (float) $session->vehicle_width_m]]))->json();
                if (($fallback['status'] ?? '') === 'SUCCESS') {
                    DB::table('parking_slots')->where('topology_revision_id', $revision->id)->where('code', $session->selected_slot_code)->update(['status' => 'AVAILABLE', 'updated_at' => now()]);
                    DB::table('parking_slots')->where('topology_revision_id', $revision->id)->where('code', $fallback['selected_slot_id'])->update(['status' => 'RESERVED', 'updated_at' => now()]);
                    DB::table('route_sessions')->where('id', $session->id)->update(['selected_slot_code' => $fallback['selected_slot_id'], 'status' => 'ACTIVE', 'updated_at' => now()]);
                    DB::table('route_revisions')->where('route_session_id', $session->id)->where('revision_number', $number)->update(['selected_slot_code' => $fallback['selected_slot_id'], 'route_nodes' => json_encode($fallback['route']['nodes']), 'route_edge_codes' => json_encode($fallback['route']['edge_ids']), 'total_cost_m' => $fallback['route']['total_cost_m'], 'status' => 'SUCCESS', 'updated_at' => now()]);
                } else {
                    DB::table('route_sessions')->where('id', $session->id)->update(['status' => 'NO_ROUTE', 'updated_at' => now()]);
                }
            }
            RouteUpdated::dispatch($session->public_token, $this->session($session->id));
        }
    }

    private function snapshot(int $id, string $code): array
    {
        $blocked = DB::table('sensor_state_periods')->whereNull('ended_at')->where('status', 'BLOCKED')->pluck('blocked_edge_codes')->flatMap(fn ($json) => json_decode($json, true) ?: [])->unique()->values()->all();

        return ['topology_revision' => $code, 'nodes' => DB::table('parking_nodes')->where('topology_revision_id', $id)->get()->map(fn ($n) => ['id' => $n->code, 'x' => (float) $n->x, 'y' => (float) $n->y]), 'edges' => DB::table('parking_edges')->where('topology_revision_id', $id)->get()->map(fn ($e) => ['id' => $e->code, 'source' => $e->source_code, 'target' => $e->target_code, 'distance_m' => (float) $e->distance_m, 'active' => (bool) $e->is_active]), 'slots' => DB::table('parking_slots')->where('topology_revision_id', $id)->get()->map(fn ($s) => ['id' => $s->code, 'anchor_node_id' => $s->anchor_node_code, 'status' => $s->status === 'AVAILABLE' ? 'AVAILABLE' : 'UNAVAILABLE', 'vehicle_types' => json_decode($s->vehicle_types, true) ?: [], 'length_m' => (float) $s->length_m, 'width_m' => (float) $s->width_m]), 'blocked_edge_ids' => $blocked];
    }
}
