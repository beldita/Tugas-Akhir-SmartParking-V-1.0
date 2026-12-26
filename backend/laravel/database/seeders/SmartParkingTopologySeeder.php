<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SmartParkingTopologySeeder extends Seeder
{
    public function run(): void
    {
        DB::table('parking_topology_revisions')->updateOrInsert(['code' => 'demo-two-floor-v1'], ['is_active' => true, 'updated_at' => now(), 'created_at' => now()]);
        $revisionId = DB::table('parking_topology_revisions')->where('code', 'demo-two-floor-v1')->value('id');
        foreach ([['L1', 'Lantai 1', 1], ['L2', 'Lantai 2', 2]] as [$code, $name, $level]) {
            DB::table('parking_floors')->updateOrInsert(['topology_revision_id' => $revisionId, 'code' => $code], ['name' => $name, 'level' => $level, 'updated_at' => now(), 'created_at' => now()]);
        }
        $nodes = [['L1-ENTRY', 'L1', 0, 0], ['L1-J1', 'L1', 2, 0], ['L1-RAMP', 'L1', 4, 0], ['L2-RAMP', 'L2', 4, 4], ['L2-J1', 'L2', 2, 4], ['L1-A1', 'L1', 2, 1], ['L1-A2', 'L1', 2, -1], ['L2-B1', 'L2', 2, 5], ['L2-B2', 'L2', 0, 4]];
        foreach ($nodes as [$code,$floor,$x,$y]) {
            DB::table('parking_nodes')->updateOrInsert(['topology_revision_id' => $revisionId, 'code' => $code], ['floor_code' => $floor, 'x' => $x, 'y' => $y, 'updated_at' => now(), 'created_at' => now()]);
        }
        $roads = [['ENTRY-J1', 'L1-ENTRY', 'L1-J1', 2], ['J1-RAMP', 'L1-J1', 'L1-RAMP', 2], ['RAMP', 'L1-RAMP', 'L2-RAMP', 5], ['RAMP-J1', 'L2-RAMP', 'L2-J1', 2], ['J1-A1', 'L1-J1', 'L1-A1', 1], ['J1-A2', 'L1-J1', 'L1-A2', 1], ['L2-J1-B1', 'L2-J1', 'L2-B1', 1], ['L2-J1-B2', 'L2-J1', 'L2-B2', 2]];
        foreach ($roads as [$code,$from,$to,$distance]) {
            foreach ([[$code, $from, $to], [$code.'-REV', $to, $from]] as [$edge,$source,$target]) {
                DB::table('parking_edges')->updateOrInsert(['topology_revision_id' => $revisionId, 'code' => $edge], ['source_code' => $source, 'target_code' => $target, 'distance_m' => $distance, 'is_active' => true, 'updated_at' => now(), 'created_at' => now()]);
            }
        }
        foreach ([['L1-A1', 'L1'], ['L1-A2', 'L1'], ['L2-B1', 'L2'], ['L2-B2', 'L2']] as [$code,$floor]) {
            DB::table('parking_slots')->updateOrInsert(['topology_revision_id' => $revisionId, 'code' => $code], ['floor_code' => $floor, 'anchor_node_code' => $code, 'status' => 'AVAILABLE', 'vehicle_types' => json_encode(['CAR']), 'length_m' => 5.5, 'width_m' => 2.5, 'updated_at' => now(), 'created_at' => now()]);
        }
    }
}
