<?php

namespace Tests\Feature;

use Database\Seeders\SmartParkingTopologySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DriverWebUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_driver_navigation_home_page_renders_gates_and_topology(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);

        $this->get('/')
            ->assertOk()
            ->assertSee('data-driver-app', false)
            ->assertSee('L1-ENTRY')
            ->assertSee('Mulai Sesi Parkir');

        $this->get('/?gate=L1-ENTRY')
            ->assertOk()
            ->assertSee('data-default-gate="L1-ENTRY"', false);
    }

    public function test_preview_form_page_renders(): void
    {
        $this->get('/preview')
            ->assertOk()
            ->assertSee('Panjang kendaraan')
            ->assertSee('Cari rute parkir');
    }

    public function test_topology_endpoint_returns_floors_nodes_edges_slots_and_blocked_edges(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);

        $sensorId = DB::table('sensors')->where('code', 'US-L1-J1')->value('id');
        DB::table('sensor_state_periods')->insert([
            'id' => (string) Str::uuid(),
            'sensor_id' => $sensorId,
            'status' => 'BLOCKED',
            'blocked_edge_codes' => json_encode(['L1-RAMP-L2-RAMP']),
            'valid_from' => now(),
            'valid_until' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->getJson('/api/parking/topology')->assertOk();

        $response->assertJsonStructure([
            'topology_revision_id',
            'version',
            'floors',
            'nodes',
            'edges',
            'slots',
            'blocked_edge_codes',
            'generated_at',
        ]);

        $this->assertContains('L1-RAMP-L2-RAMP', $response->json('blocked_edge_codes'));
        $this->assertCount(2, $response->json('floors'));
        $this->assertNotEmpty($response->json('nodes'));
        $this->assertNotEmpty($response->json('edges'));
        $this->assertNotEmpty($response->json('slots'));
    }
}
