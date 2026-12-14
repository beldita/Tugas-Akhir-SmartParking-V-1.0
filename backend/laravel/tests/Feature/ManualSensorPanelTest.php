<?php

namespace Tests\Feature;

use Database\Seeders\SmartParkingTopologySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualSensorPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_sensor_panel_is_hidden_and_endpoints_return_404_when_disabled(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);
        config(['parking.manual_sensor_panel' => false]);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('data-manual-sensor-panel', false);

        $this->get('/preview')
            ->assertOk()
            ->assertDontSee('data-manual-sensor-panel', false);

        $this->getJson('/api/parking/manual-sensors')->assertNotFound();
        $this->postJson('/api/parking/manual-sensors/trigger', [
            'sensor_code' => 'US-L1-J1',
            'status' => 'BLOCKED',
        ])->assertNotFound();
    }

    public function test_manual_sensor_panel_lists_and_triggers_real_telemetry_when_enabled(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);
        config(['parking.manual_sensor_panel' => true]);

        // Public driver page stays clean even when manual sensor panel is enabled
        $this->get('/')
            ->assertOk()
            ->assertDontSee('data-manual-sensor-panel', false);

        // Staff / system check page (/preview) hosts the manual sensor panel
        $this->get('/preview')
            ->assertOk()
            ->assertSee('data-manual-sensor-panel', false);

        $this->getJson('/api/parking/manual-sensors')
            ->assertOk()
            ->assertJson(['enabled' => true])
            ->assertJsonStructure(['sensors' => [['code', 'type', 'status']]]);

        $this->postJson('/api/parking/manual-sensors/trigger', [
            'sensor_code' => 'LDR-L1-B01',
            'status' => 'OCCUPIED',
        ])
            ->assertCreated()
            ->assertJson(['ok' => true, 'status' => 'OCCUPIED']);

        $this->assertDatabaseHas('parking_slots', [
            'code' => 'L1-B01',
            'status' => 'OCCUPIED',
        ]);

        $this->assertDatabaseHas('sensor_events', [
            'source' => 'manual_ui',
            'status' => 'OCCUPIED',
        ]);
    }
}
