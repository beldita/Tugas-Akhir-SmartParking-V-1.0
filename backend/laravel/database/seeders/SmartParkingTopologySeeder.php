<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SmartParkingTopologySeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $revision = DB::table('topology_revisions')->where('version', 'demo-two-floor-v1')->first();
        if (! $revision) {
            $revision = (object) ['id' => (string) Str::uuid()];
            DB::table('topology_revisions')->insert([
                'id' => $revision->id, 'version' => 'demo-two-floor-v1',
                'metadata' => json_encode(['purpose' => 'replace with physical map']),
                'activated_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        foreach ([['L1', 'Lantai 1', 1], ['L2', 'Lantai 2', 2]] as [$code, $name, $level]) {
            if (! DB::table('parking_floors')->where('code', $code)->exists()) {
                DB::table('parking_floors')->insert([
                    'id' => (string) Str::uuid(), 'code' => $code, 'name' => $name,
                    'level' => $level, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
        $floorIds = DB::table('parking_floors')->pluck('id', 'code');
        foreach ([
            ['L1-ENTRY', 'L1', 'ENTRY', 0, 0], ['L1-J1', 'L1', 'INTERSECTION', 5, 0],
            ['L1-SLOT-B', 'L1', 'SLOT', 5, 5],
            ['L1-RAMP', 'L1', 'RAMP', 10, 0], ['L2-RAMP', 'L2', 'RAMP', 10, 10],
            ['L2-J1', 'L2', 'INTERSECTION', 5, 10], ['L2-SLOT-A', 'L2', 'SLOT', 0, 10],
        ] as [$code, $floor, $type, $x, $y]) {
            if (! DB::table('parking_nodes')->where('code', $code)->exists()) {
                DB::table('parking_nodes')->insert([
                    'id' => (string) Str::uuid(), 'floor_id' => $floorIds[$floor], 'code' => $code,
                    'type' => $type, 'x' => $x, 'y' => $y, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
        $nodeIds = DB::table('parking_nodes')->pluck('id', 'code');
        foreach ([
            ['L1-ENTRY-J1', 'L1-ENTRY', 'L1-J1', 5], ['L1-J1-RAMP', 'L1-J1', 'L1-RAMP', 5],
            ['L1-J1-SLOT-B', 'L1-J1', 'L1-SLOT-B', 5],
            ['L1-RAMP-L2-RAMP', 'L1-RAMP', 'L2-RAMP', 12], ['L2-RAMP-J1', 'L2-RAMP', 'L2-J1', 5],
            ['L2-J1-SLOT-A', 'L2-J1', 'L2-SLOT-A', 5],
        ] as [$code, $from, $to, $distance]) {
            if (! DB::table('parking_edges')->where('code', $code)->exists()) {
                DB::table('parking_edges')->insert([
                    'id' => (string) Str::uuid(), 'code' => $code, 'from_node_id' => $nodeIds[$from],
                    'to_node_id' => $nodeIds[$to], 'distance_m' => $distance, 'is_active' => true,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
        if (! DB::table('parking_slots')->where('code', 'L2-A01')->exists()) {
            DB::table('parking_slots')->insert([
                'id' => (string) Str::uuid(), 'code' => 'L2-A01', 'anchor_node_id' => $nodeIds['L2-SLOT-A'],
                'status' => 'AVAILABLE', 'vehicle_types' => json_encode(['CAR', 'LARGE']), 'length_m' => 20.0,
                'width_m' => 5.0, 'slot_type' => 'LARGE', 'created_at' => $now, 'updated_at' => $now,
            ]);
        } else {
            $legacySlot = DB::table('parking_slots')->where('code', 'L2-A01')
                ->where('anchor_node_id', $nodeIds['L2-SLOT-A'])
                ->where('length_m', 5.5)->where('width_m', 2.7)->whereNull('slot_type')->first();

            if ($legacySlot && json_decode($legacySlot->vehicle_types ?: '[]', true) === ['CAR']) {
                DB::table('parking_slots')->where('id', $legacySlot->id)->whereNull('slot_type')->update([
                    'vehicle_types' => json_encode(['CAR', 'LARGE']), 'slot_type' => 'LARGE',
                    'length_m' => 20.0, 'width_m' => 5.0, 'updated_at' => $now,
                ]);
            }
        }
        if (! DB::table('parking_slots')->where('code', 'L1-B01')->exists()) {
            DB::table('parking_slots')->insert([
                'id' => (string) Str::uuid(), 'code' => 'L1-B01', 'anchor_node_id' => $nodeIds['L1-SLOT-B'],
                'status' => 'AVAILABLE', 'vehicle_types' => json_encode(['SMALL']),
                'slot_type' => 'SMALL', 'length_m' => 10.0, 'width_m' => 5.0,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        if (! DB::table('sensors')->where('code', 'US-L1-J1')->exists()) {
            DB::table('sensors')->insert([
                'id' => (string) Str::uuid(), 'code' => 'US-L1-J1', 'type' => 'INTERSECTION_OBSTACLE',
                'node_id' => $nodeIds['L1-J1'], 'slot_id' => null, 'created_at' => $now, 'updated_at' => $now,
                'mapped_edge_codes' => json_encode(['L1-RAMP-L2-RAMP']),
            ]);
        }
        DB::table('sensors')->where('code', 'US-L1-J1')->whereNull('mapped_edge_codes')->update([
            'mapped_edge_codes' => json_encode(['L1-RAMP-L2-RAMP']), 'updated_at' => $now,
        ]);
        $slots = DB::table('parking_slots')->pluck('id', 'code');
        foreach ([
            ['US-L1-ENTRY', 'GATE_LENGTH', $nodeIds['L1-ENTRY'], null],
            ['LDR-L1-B01', 'SLOT_OCCUPANCY', null, $slots['L1-B01']],
            ['LDR-L2-A01', 'SLOT_OCCUPANCY', null, $slots['L2-A01']],
        ] as [$code, $type, $nodeId, $slotId]) {
            DB::table('sensors')->insertOrIgnore([
                'id' => (string) Str::uuid(), 'code' => $code, 'type' => $type,
                'node_id' => $nodeId, 'slot_id' => $slotId, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}
