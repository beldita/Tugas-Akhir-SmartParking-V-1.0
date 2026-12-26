<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SensorTelemetryTest extends TestCase
{
    use RefreshDatabase;

    public function test_sensor_event_is_idempotent_and_keeps_newest_active_period(): void
    {
        $event = [
            'event_id' => '11111111-1111-4111-8111-111111111111',
            'sensor_code' => 'OBS-L1-J1',
            'status' => 'BLOCKED',
            'blocked_edge_codes' => ['J1-RAMP'],
            'observed_at' => '2026-11-08T10:00:00Z',
        ];

        $this->postJson('/api/telemetry/sensors', $event)->assertAccepted();
        $this->postJson('/api/telemetry/sensors', $event)->assertOk()->assertJsonPath('status', 'duplicate');
        $this->assertDatabaseCount('sensor_events', 1);

        $older = $event;
        $older['event_id'] = '22222222-2222-4222-8222-222222222222';
        $older['status'] = 'CLEAR';
        $older['observed_at'] = '2026-11-08T09:00:00Z';
        $this->postJson('/api/telemetry/sensors', $older)->assertAccepted();

        $this->assertDatabaseHas('sensor_state_periods', [
            'sensor_code' => 'OBS-L1-J1',
            'status' => 'BLOCKED',
            'ended_at' => null,
        ]);
    }

    public function test_invalid_sensor_payload_is_rejected(): void
    {
        $this->postJson('/api/telemetry/sensors', [])->assertUnprocessable();
    }
}
