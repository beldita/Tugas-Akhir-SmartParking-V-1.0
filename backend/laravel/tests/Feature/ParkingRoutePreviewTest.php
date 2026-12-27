<?php

namespace Tests\Feature;

use Database\Seeders\SmartParkingTopologySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ParkingRoutePreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_sends_vehicle_class_and_renders_selected_slot(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);
        $nodes = DB::table('parking_nodes')->pluck('id', 'code');
        $slot = DB::table('parking_slots')->where('code', 'L2-A01')->value('id');
        Http::fake([
            '*/route-plans' => Http::response([
                'status' => 'SUCCESS',
                'selected_slot_id' => $slot,
                'route' => [
                    'total_cost_m' => 32,
                    'nodes' => [$nodes['L1-ENTRY'], $nodes['L2-RAMP'], $nodes['L2-SLOT-A']],
                ],
            ]),
        ]);

        $this->post(route('parking.preview'), ['length_m' => 11.0])
            ->assertOk()
            ->assertSee('Slot L2-A01')
            ->assertSee('Lantai 2')
            ->assertSee('32 m');
        Http::assertSent(fn ($request) => $request['vehicle']['vehicle_type'] === 'LARGE'
            && (float) $request['vehicle']['width_m'] === 5.0);
    }

    public function test_preview_shows_when_no_route_is_available(): void
    {
        $this->seed(SmartParkingTopologySeeder::class);
        Http::fake(['*/route-plans' => Http::response(['status' => 'NO_ROUTE'])]);

        $this->post(route('parking.preview'), ['length_m' => 4.5])
            ->assertOk()
            ->assertSee('Belum ada slot yang cocok dan dapat dijangkau.');
        Http::assertSent(fn ($request) => $request['vehicle']['vehicle_type'] === 'SMALL'
            && (float) $request['vehicle']['width_m'] === 5.0);
    }
}
