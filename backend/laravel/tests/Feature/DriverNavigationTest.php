<?php

namespace Tests\Feature;

use App\Jobs\PlanDriverRoute;
use App\Services\DriverNavigation;
use Database\Seeders\SmartParkingTopologySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class DriverNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_session_accepts_only_a_new_gate_measurement_and_persists_its_route(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);
        Queue::fake();
        $session = $this->postJson('/api/parking/sessions', ['gate_code' => 'L1-ENTRY'])
            ->assertCreated()->assertJsonPath('status', 'WAITING_FOR_MEASUREMENT')->json();
        $url = '/api/parking/sessions/'.$session['id'];
        $this->withToken('wrong-token')->getJson($url)->assertNotFound();
        $this->postJson('/api/parking/sessions', ['gate_code' => 'L1-ENTRY'])->assertConflict();

        $event = [
            'event_id' => (string) Str::uuid(), 'sensor_code' => 'US-L1-ENTRY',
            'status' => 'MEASURED', 'length_m' => 4.5, 'source' => 'test',
            'observed_at' => now()->subMinute()->toIso8601String(),
        ];
        $this->postJson('/api/telemetry/sensors', $event)->assertCreated();
        Queue::assertNothingPushed();
        $this->travel(2)->seconds();
        $event['event_id'] = (string) Str::uuid();
        $event['observed_at'] = now()->toIso8601String();
        $this->postJson('/api/telemetry/sensors', $event)->assertCreated();
        $this->postJson('/api/telemetry/sensors', $event)->assertOk()->assertJsonPath('duplicate', true);
        Queue::assertPushed(PlanDriverRoute::class, 1);

        $nodes = DB::table('parking_nodes')->pluck('id', 'code');
        $slot = DB::table('parking_slots')->where('code', 'L1-B01')->value('id');
        $edges = DB::table('parking_edges')->pluck('id', 'code');
        $planned = [
            'status' => 'SUCCESS', 'selected_slot_id' => $slot,
            'route' => ['nodes' => [$nodes['L1-ENTRY'], $nodes['L1-J1'], $nodes['L1-SLOT-B']],
                'edge_ids' => [$edges['L1-ENTRY-J1'], $edges['L1-J1-SLOT-B']], 'total_cost_m' => 10],
        ];
        Http::fake(['*/route-plans' => Http::sequence()->push($planned)->push($planned)->push([], 503)]);
        $navigation = app(DriverNavigation::class);
        $navigation->plan($session['id'], 'VEHICLE_MEASURED');
        $navigation->plan($session['id'], 'VEHICLE_MEASURED');
        $this->assertDatabaseCount('route_revisions', 1);
        $this->withToken($session['token'])->getJson($url)->assertOk()
            ->assertJsonPath('revision.slot_code', 'L1-B01')->assertJsonPath('revision.steps.1.floor_code', 'L1');
        $this->withToken($session['token'])->postJson($url.'/position', ['node_code' => 'L1-SLOT-B'])->assertUnprocessable();
        $this->withToken($session['token'])->postJson($url.'/position', ['node_code' => 'L1-J1'])
            ->assertOk()->assertJsonPath('current_node_code', 'L1-J1');

        try {
            $navigation->plan($session['id'], 'SENSOR_CHANGED');
            throw new RuntimeException('Expected FastAPI error to be retried.');
        } catch (\Illuminate\Http\Client\RequestException) {
            $this->withToken($session['token'])->getJson($url)->assertJsonPath('status', 'PLANNER_UNAVAILABLE');
        }
        $this->withToken($session['token'])->deleteJson($url)->assertNoContent();
        $this->assertDatabaseHas('route_sessions', ['id' => $session['id'], 'selected_slot_id' => null]);
    }

    public function test_late_slot_reading_cannot_replace_occupancy(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);
        config(['parking.telemetry_token' => 'fixture-token']);
        $event = [
            'event_id' => (string) Str::uuid(), 'sensor_code' => 'LDR-L1-B01',
            'status' => 'OCCUPIED', 'source' => 'test', 'observed_at' => now()->toIso8601String(),
        ];
        $this->postJson('/api/telemetry/sensors', $event)->assertForbidden();
        $this->withHeader('X-Parking-Telemetry-Token', 'fixture-token')
            ->postJson('/api/telemetry/sensors', $event)->assertCreated();
        $this->postJson('/api/telemetry/sensors', [
            ...$event, 'event_id' => (string) Str::uuid(), 'status' => 'AVAILABLE',
            'observed_at' => now()->subSecond()->toIso8601String(),
        ])->assertCreated()->assertJsonPath('late', true);
        $this->assertDatabaseHas('parking_slots', ['code' => 'L1-B01', 'status' => 'OCCUPIED']);
        $this->assertDatabaseCount('sensor_events', 2);
    }

    public function test_a_second_sensor_keeps_a_shared_edge_blocked(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);
        $edge = DB::table('parking_edges')->where('code', 'L1-RAMP-L2-RAMP')->sole();
        DB::table('sensors')->insert([
            'id' => (string) Str::uuid(), 'code' => 'US-RAMP-SECOND',
            'type' => 'INTERSECTION_OBSTACLE', 'mapped_edge_codes' => json_encode([$edge->code]),
        ]);
        foreach ([
            ['US-L1-J1', 'BLOCKED'],
            ['US-RAMP-SECOND', 'BLOCKED'],
            ['US-L1-J1', 'CLEAR'],
        ] as [$sensor, $status]) {
            $this->postJson('/api/telemetry/sensors', [
                'event_id' => (string) Str::uuid(), 'sensor_code' => $sensor,
                'status' => $status, 'source' => 'test', 'observed_at' => now()->toIso8601String(),
            ])->assertCreated();
            $this->travel(1)->seconds();
        }

        Http::fake(['*/route-plans' => Http::response(['status' => 'NO_ROUTE'])]);
        $origin = DB::table('parking_nodes')->where('code', 'L1-ENTRY')->value('id');
        app(\App\Services\ParkingRoutePlanner::class)->plan($origin, 'LARGE', 5.2, 3.0);
        Http::assertSent(fn ($request) => $request['blocked_edge_ids'] === [$edge->id]);
    }

    public function test_ceiling_ultrasonic_passing_tracks_vehicle_without_blocking_edge(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);
        Http::fake(['*/route-plans' => Http::response([
            'status' => 'SUCCESS',
            'selected_slot_id' => DB::table('parking_slots')->where('code', 'L1-B01')->value('id'),
            'total_cost_m' => 10,
            'route_node_codes' => ['L1-ENTRY', 'L1-J1', 'L1-SLOT-B'],
            'route_edge_codes' => ['L1-ENTRY-J1', 'L1-J1-SLOT-B'],
        ])]);

        $session = $this->postJson('/api/parking/sessions', ['gate_code' => 'L1-ENTRY'])
            ->assertCreated()->json();

        $this->travel(1)->seconds();
        $this->postJson('/api/telemetry/sensors', [
            'event_id' => (string) Str::uuid(),
            'sensor_code' => 'US-L1-ENTRY',
            'status' => 'MEASURED',
            'length_m' => 4.5,
            'source' => 'test',
            'observed_at' => now()->toIso8601String(),
        ])->assertCreated();

        app(DriverNavigation::class)->plan($session['id'], 'VEHICLE_MEASURED');

        $this->travel(1)->seconds();
        $this->postJson('/api/telemetry/sensors', [
            'event_id' => (string) Str::uuid(),
            'sensor_code' => 'US-L1-J1',
            'status' => 'PASSING',
            'source' => 'esp32-ceiling',
            'observed_at' => now()->toIso8601String(),
        ])->assertCreated()->assertJsonPath('tracked_session_id', $session['id']);

        $this->withToken($session['token'])
            ->getJson("/api/parking/sessions/{$session['id']}")
            ->assertOk()
            ->assertJsonPath('current_node_code', 'L1-J1');

        // Ensure PASSING did NOT mark any edge as BLOCKED
        $this->getJson('/api/parking/topology')
            ->assertOk()
            ->assertJsonPath('blocked_edge_codes', []);
    }
}
