<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\SmartParkingTopologySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OperatorDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_pages_and_copilot_require_authentication(): void
    {
        $this->get('/operator')->assertRedirect('/operator/login');
        $this->get('/operator/topology')->assertRedirect('/operator/login');
        $this->getJson('/api/copilot/operational-summary')->assertUnauthorized();
    }

    public function test_operator_can_login_and_view_dashboard_and_copilot_summary(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);
        $user = User::factory()->create(['email' => 'ops@example.com']);

        $this->post('/operator/login', [
            'email' => 'ops@example.com',
            'password' => 'password',
        ])->assertRedirect('/operator');

        $this->get('/operator')
            ->assertOk()
            ->assertSee('Monitoring IoT')
            ->assertSee('Copilot Operasional (Baca Saja)');

        $this->actingAs($user)
            ->getJson('/api/copilot/operational-summary')
            ->assertOk()
            ->assertJsonStructure([
                'generated_at',
                'active_sensor_states',
                'recent_route_revisions',
                'notice',
            ]);
    }

    public function test_operator_can_update_slot_edge_node_sensor_and_create_slot(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);
        $user = User::factory()->create();
        $slotId = DB::table('parking_slots')->where('code', 'L1-B01')->value('id');
        $edgeId = DB::table('parking_edges')->where('code', 'L1-ENTRY-J1')->value('id');
        $nodeId = DB::table('parking_nodes')->where('code', 'L1-J1')->value('id');
        $sensorId = DB::table('sensors')->where('code', 'US-L1-J1')->value('id');

        $this->actingAs($user)
            ->put("/operator/slots/{$slotId}", [
                'length_m' => 6.2,
                'width_m' => 3.1,
                'slot_type' => 'LARGE',
                'status' => 'AVAILABLE',
                'vehicle_types' => 'LARGE, CAR',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('parking_slots', [
            'id' => $slotId,
            'length_m' => 6.2,
            'width_m' => 3.1,
            'slot_type' => 'LARGE',
        ]);

        $this->actingAs($user)
            ->post('/operator/slots', [
                'code' => 'L1-C01',
                'anchor_node_id' => $nodeId,
                'length_m' => 4.8,
                'width_m' => 2.5,
                'slot_type' => 'SMALL',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('parking_slots', ['code' => 'L1-C01', 'slot_type' => 'SMALL']);

        $this->actingAs($user)
            ->put("/operator/edges/{$edgeId}", ['distance_m' => 7.5, 'is_active' => 1])
            ->assertRedirect();

        $this->assertDatabaseHas('parking_edges', ['id' => $edgeId, 'distance_m' => 7.5]);

        $this->actingAs($user)
            ->put("/operator/nodes/{$nodeId}", ['x' => 6.0, 'y' => 1.5, 'type' => 'INTERSECTION'])
            ->assertRedirect();

        $this->assertDatabaseHas('parking_nodes', ['id' => $nodeId, 'x' => 6.0, 'y' => 1.5]);

        $this->actingAs($user)
            ->put("/operator/sensors/{$sensorId}", [
                'mapped_edge_codes' => 'L1-RAMP-L2-RAMP, L1-J1-RAMP',
                'node_id' => $nodeId,
            ])
            ->assertRedirect();

        $mapped = json_decode(DB::table('sensors')->where('id', $sensorId)->value('mapped_edge_codes'), true);
        $this->assertSame(['L1-RAMP-L2-RAMP', 'L1-J1-RAMP'], $mapped);
    }

    public function test_operator_can_create_floor_node_edge_sensor_and_update_via_json(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/operator/floors', ['code' => 'L3', 'name' => 'Lantai 3', 'level' => 3])
            ->assertRedirect();
        $floorId = DB::table('parking_floors')->where('code', 'L3')->value('id');
        $this->assertNotNull($floorId);

        $this->actingAs($user)
            ->post('/operator/nodes', ['code' => 'L3-N1', 'floor_id' => $floorId, 'type' => 'INTERSECTION', 'x' => 2, 'y' => 4])
            ->assertRedirect();
        $this->actingAs($user)
            ->post('/operator/nodes', ['code' => 'L3-N2', 'floor_id' => $floorId, 'type' => 'INTERSECTION', 'x' => 8, 'y' => 4])
            ->assertRedirect();

        $n1 = DB::table('parking_nodes')->where('code', 'L3-N1')->value('id');
        $n2 = DB::table('parking_nodes')->where('code', 'L3-N2')->value('id');

        $this->actingAs($user)
            ->post('/operator/edges', [
                'from_node_id' => $n1,
                'to_node_id' => $n2,
                'distance_m' => 6,
                'bidirectional' => 1,
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('parking_edges', ['code' => 'L3-N1-L3-N2', 'distance_m' => 6]);
        $this->assertDatabaseHas('parking_edges', ['code' => 'L3-N2-L3-N1', 'distance_m' => 6]);

        $this->actingAs($user)
            ->post('/operator/sensors', ['code' => 'US-L3-N1', 'type' => 'INTERSECTION_OBSTACLE', 'node_id' => $n1])
            ->assertRedirect();
        $this->assertDatabaseHas('sensors', ['code' => 'US-L3-N1']);

        $this->actingAs($user)
            ->putJson("/operator/nodes/{$n1}", ['x' => 3.5, 'y' => 5.5, 'type' => 'INTERSECTION'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['ok', 'message', 'topology']);

        $this->assertDatabaseHas('parking_nodes', ['id' => $n1, 'x' => 3.5, 'y' => 5.5]);

        // Full Update (floor) + Delete (sensor, edge, slot, node, floor)
        $this->actingAs($user)
            ->put("/operator/floors/{$floorId}", ['name' => 'Lantai 3 Atap', 'level' => 3])
            ->assertRedirect();
        $this->assertDatabaseHas('parking_floors', ['id' => $floorId, 'name' => 'Lantai 3 Atap']);

        $sensorId = DB::table('sensors')->where('code', 'US-L3-N1')->value('id');
        $edge1 = DB::table('parking_edges')->where('code', 'L3-N1-L3-N2')->value('id');
        $edge2 = DB::table('parking_edges')->where('code', 'L3-N2-L3-N1')->value('id');

        $this->actingAs($user)->delete("/operator/sensors/{$sensorId}")->assertRedirect();
        $this->assertDatabaseMissing('sensors', ['id' => $sensorId]);

        $this->actingAs($user)->delete("/operator/edges/{$edge1}")->assertRedirect();
        $this->actingAs($user)->delete("/operator/edges/{$edge2}")->assertRedirect();
        $this->actingAs($user)->delete("/operator/nodes/{$n1}")->assertRedirect();
        $this->actingAs($user)->delete("/operator/nodes/{$n2}")->assertRedirect();
        $this->actingAs($user)->delete("/operator/floors/{$floorId}")->assertRedirect();
        $this->assertDatabaseMissing('parking_floors', ['id' => $floorId]);
    }

    public function test_operator_can_update_global_classification_parameters(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/operator/settings')
            ->assertOk()
            ->assertSee('Parameter Global Sistem');

        $this->actingAs($user)
            ->put('/operator/settings', [
                'vehicle_min_length_m' => 0.5,
                'vehicle_large_min_length_m' => 10.0,
                'vehicle_max_length_m' => 20.0,
                'vehicle_small_width_m' => 2.1,
                'vehicle_large_width_m' => 3.2,
                'slot_small_length_m' => 4.2,
                'slot_small_width_m' => 2.2,
                'slot_large_length_m' => 6.0,
                'slot_large_width_m' => 3.4,
                'apply_slot_dims' => 1,
                'session_minutes' => 25,
                'queue_retry_seconds' => 6,
                'manual_sensor_panel' => 1,
            ])
            ->assertRedirect();

        $this->assertSame(['SMALL', 2.1], \App\Services\ParkingRoutePlanner::classifyLength(8.0));
        $this->assertSame(['LARGE', 3.2], \App\Services\ParkingRoutePlanner::classifyLength(12.0));
        $this->assertDatabaseHas('parking_slots', ['code' => 'L1-B01', 'length_m' => 4.2, 'width_m' => 2.2]);
        $this->assertDatabaseHas('parking_slots', ['code' => 'L2-A01', 'length_m' => 6.0, 'width_m' => 3.4]);

        // Dynamic custom slot type CRUD
        $this->actingAs($user)
            ->post('/operator/settings/slot-types', [
                'code' => 'ev',
                'label' => 'Mobil Listrik',
                'length_m' => 5.4,
                'width_m' => 3.0,
            ])
            ->assertRedirect();

        $this->assertContains('EV', \App\Http\Controllers\OperatorSettingsController::slotTypeCodes());

        $this->actingAs($user)
            ->delete('/operator/settings/slot-types/EV')
            ->assertRedirect();

        $this->assertNotContains('EV', \App\Http\Controllers\OperatorSettingsController::slotTypeCodes());
    }

    public function test_reset_standards_converts_medium_slots_and_enforces_vehicle_boundaries(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);
        $user = User::factory()->create();
        DB::table('parking_slots')->where('code', 'L1-B01')->update([
            'slot_type' => 'MEDIUM', 'vehicle_types' => json_encode(['SMALL', 'MEDIUM']),
        ]);

        $this->actingAs($user)->post('/operator/settings/reset-defaults')->assertRedirect();

        $this->assertSame(['SMALL', 'LARGE'], \App\Http\Controllers\OperatorSettingsController::slotTypeCodes());
        $this->assertDatabaseHas('parking_slots', [
            'code' => 'L1-B01', 'slot_type' => 'SMALL', 'length_m' => 10, 'width_m' => 5,
        ]);
        $this->assertDatabaseHas('parking_slots', [
            'code' => 'L2-A01', 'slot_type' => 'LARGE', 'length_m' => 20, 'width_m' => 5,
        ]);
        $this->assertSame(['SMALL', 5.0], \App\Services\ParkingRoutePlanner::classifyLength(9.99));
        $this->assertSame(['SMALL', 5.0], \App\Services\ParkingRoutePlanner::classifyLength(10));
        $this->assertSame(['LARGE', 5.0], \App\Services\ParkingRoutePlanner::classifyLength(10.01));
        $this->assertSame(['LARGE', 5.0], \App\Services\ParkingRoutePlanner::classifyLength(20));
        $this->assertNull(\App\Services\ParkingRoutePlanner::classifyLength(20.01));
    }

    public function test_maintenance_mode_blocks_public_users_but_allows_operators(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/operator/settings', [
                'vehicle_min_length_m' => 0.5,
                'vehicle_large_min_length_m' => 5.0,
                'vehicle_max_length_m' => 20.0,
                'vehicle_small_width_m' => 2.0,
                'vehicle_large_width_m' => 3.0,
                'session_minutes' => 15,
                'queue_retry_seconds' => 5,
                'maintenance_mode' => 1,
                'maintenance_message' => 'Sedang kalibrasi sensor ultrasonik.',
            ])
            ->assertRedirect();

        $this->get('/')
            ->assertStatus(503)
            ->assertSee('Sedang kalibrasi sensor ultrasonik.');

        $this->postJson('/api/parking/sessions', ['gate_code' => 'L1-ENTRY'])
            ->assertStatus(503)
            ->assertJson(['maintenance' => true]);

        // Operator & health endpoints remain accessible
        $this->actingAs($user)->get('/operator/settings')->assertOk();
        $this->actingAs($user)->get('/operator/sensors-health')->assertOk()->assertSee('Sensor Health Check');
        $this->actingAs($user)->getJson('/operator/sensors-health/data')->assertOk()->assertJsonStructure(['summary', 'sensors', 'recent_events']);
        auth()->logout();
        $this->get('/operator/login')->assertOk();
    }

    public function test_operator_profile_update_password_change_and_logout(): void
    {
        $user = User::factory()->create(['email' => 'old-ops@example.com']);

        $this->actingAs($user)->get('/operator/profile')->assertOk()->assertSee('Informasi Akun');

        $this->actingAs($user)
            ->put('/operator/profile', ['name' => 'Admin Parkir', 'email' => 'new-ops@example.com'])
            ->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Admin Parkir', 'email' => 'new-ops@example.com']);

        $this->actingAs($user)
            ->put('/operator/profile/password', [
                'current_password' => 'password',
                'password' => 'secret1234',
                'password_confirmation' => 'secret1234',
            ])
            ->assertRedirect();

        $this->actingAs($user)->post('/operator/logout')->assertRedirect('/operator/login');
        $this->assertGuest();

        $this->post('/operator/login', ['email' => 'new-ops@example.com', 'password' => 'secret1234'])
            ->assertRedirect('/operator');
        $this->assertAuthenticatedAs($user->fresh());
    }
}
