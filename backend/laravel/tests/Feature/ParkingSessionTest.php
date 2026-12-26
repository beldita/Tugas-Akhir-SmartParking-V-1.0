<?php

namespace Tests\Feature;

use App\Services\ParkingRoutePlanner;
use Database\Seeders\SmartParkingTopologySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ParkingSessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SmartParkingTopologySeeder::class);
    }

    public function test_driver_session_persists_a_successful_route_plan(): void
    {
        Http::fake(['*/route-plans' => Http::response([
            'status' => 'SUCCESS', 'selected_slot_id' => 'L1-A1', 'blocked_edge_ids' => [],
            'route' => ['nodes' => ['L1-ENTRY', 'L1-J1', 'L1-A1'], 'edge_ids' => ['ENTRY-J1', 'J1-A1'], 'total_cost_m' => 3],
        ])]);

        $response = $this->postJson('/api/parking-sessions', ['vehicle_type' => 'CAR', 'length_m' => 4.5, 'width_m' => 2]);

        $response->assertCreated()->assertJsonPath('session.status', 'SUCCESS');
        $this->assertDatabaseHas('route_sessions', ['selected_slot_code' => 'L1-A1', 'status' => 'SUCCESS']);
        $this->assertDatabaseHas('route_revisions', ['selected_slot_code' => 'L1-A1', 'revision_number' => 1, 'status' => 'SUCCESS']);
    }

    public function test_reroute_falls_back_to_another_slot_when_target_is_unreachable(): void
    {
        $topology = DB::table('parking_topology_revisions')->where('is_active', true)->first();
        $sessionId = DB::table('route_sessions')->insertGetId(['public_token' => '11111111-1111-4111-8111-111111111111', 'topology_revision_id' => $topology->id, 'vehicle_type' => 'CAR', 'vehicle_length_m' => 4.5, 'vehicle_width_m' => 2, 'origin_node_code' => 'L1-ENTRY', 'selected_slot_code' => 'L1-A1', 'status' => 'ACTIVE', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('route_revisions')->insert(['route_session_id' => $sessionId, 'revision_number' => 1, 'selected_slot_code' => 'L1-A1', 'route_nodes' => json_encode(['L1-ENTRY', 'L1-J1', 'L1-A1']), 'route_edge_codes' => json_encode(['ENTRY-J1', 'J1-A1']), 'total_cost_m' => 3, 'blocked_edge_codes' => json_encode([]), 'status' => 'SUCCESS', 'created_at' => now(), 'updated_at' => now()]);
        Http::fake(['*/route-paths' => Http::response(['status' => 'NO_ROUTE']), '*/route-plans' => Http::response(['status' => 'SUCCESS', 'selected_slot_id' => 'L1-A2', 'blocked_edge_ids' => ['J1-A1'], 'route' => ['nodes' => ['L1-ENTRY', 'L1-J1', 'L1-A2'], 'edge_ids' => ['ENTRY-J1', 'J1-A2'], 'total_cost_m' => 3]])]);

        app(ParkingRoutePlanner::class)->rerouteAffected(['J1-A1']);

        $this->assertDatabaseHas('route_sessions', ['id' => $sessionId, 'selected_slot_code' => 'L1-A2', 'status' => 'ACTIVE']);
        $this->assertDatabaseHas('route_revisions', ['route_session_id' => $sessionId, 'revision_number' => 2, 'selected_slot_code' => 'L1-A2', 'status' => 'SUCCESS']);
    }

    public function test_reroute_marks_session_no_route_when_no_fallback_exists(): void
    {
        $topology = DB::table('parking_topology_revisions')->where('is_active', true)->first();
        $sessionId = DB::table('route_sessions')->insertGetId(['public_token' => '33333333-3333-4333-8333-333333333333', 'topology_revision_id' => $topology->id, 'vehicle_type' => 'CAR', 'vehicle_length_m' => 4.5, 'vehicle_width_m' => 2, 'origin_node_code' => 'L1-ENTRY', 'selected_slot_code' => 'L1-A1', 'status' => 'ACTIVE', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('route_revisions')->insert(['route_session_id' => $sessionId, 'revision_number' => 1, 'selected_slot_code' => 'L1-A1', 'route_nodes' => json_encode(['L1-ENTRY', 'L1-A1']), 'route_edge_codes' => json_encode(['J1-A1']), 'total_cost_m' => 3, 'blocked_edge_codes' => json_encode([]), 'status' => 'SUCCESS', 'created_at' => now(), 'updated_at' => now()]);
        Http::fake(['*/route-paths' => Http::response(['status' => 'NO_ROUTE']), '*/route-plans' => Http::response(['status' => 'NO_ROUTE'])]);

        app(ParkingRoutePlanner::class)->rerouteAffected(['J1-A1']);

        $this->assertDatabaseHas('route_sessions', ['id' => $sessionId, 'status' => 'NO_ROUTE']);
        $this->assertDatabaseHas('route_revisions', ['route_session_id' => $sessionId, 'revision_number' => 2, 'status' => 'NO_ROUTE']);
    }
}
