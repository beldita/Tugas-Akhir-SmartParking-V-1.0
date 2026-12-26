<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\SmartParkingTopologySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperatorAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_dashboard_requires_login(): void
    {
        $this->get('/operator')->assertRedirect('/login');
    }

    public function test_authenticated_operator_can_open_dashboard(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);

        $this->actingAs(User::factory()->create())
            ->get('/operator')
            ->assertOk()
            ->assertSee('Denah slot')
            ->assertSee('Telemetry sensor terbaru');
    }
}
