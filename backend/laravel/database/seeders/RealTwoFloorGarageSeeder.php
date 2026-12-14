<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Real two-floor parking garage topology extracted directly from the uploaded floor plan:
 * - Lantai 1 (L1): Slots A-H (yellow), ENTRY + speed bump + ultrasonic sensor, central aisle, EXIT, Ramp Up/Down
 * - Lantai 2 (L2): Slots I-P (cyan), mirrored aisle, Ramp Up/Down, EXIT
 */
class RealTwoFloorGarageSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $version = 'real-two-floor-garage-v1';

        // 1. Deactivate older topology revisions and activate this real 2-floor layout
        DB::transaction(function () use ($now, $version) {
            // Clear old runtime references inside the dev DB so the new real layout is clean
            DB::table('sensor_state_periods')->delete();
            DB::table('sensor_events')->delete();
            DB::table('route_revisions')->delete();
            DB::table('route_sessions')->delete();
            DB::table('sensors')->delete();
            DB::table('parking_slots')->delete();
            DB::table('parking_edges')->delete();
            DB::table('parking_nodes')->delete();
            DB::table('parking_floors')->delete();

            $rev = DB::table('topology_revisions')->where('version', $version)->first();
            if ($rev) {
                $revId = $rev->id;
                DB::table('topology_revisions')->where('id', $revId)->update([
                    'activated_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $revId = (string) Str::uuid();
                DB::table('topology_revisions')->insert([
                    'id' => $revId,
                    'version' => $version,
                    'metadata' => json_encode([
                        'source' => 'uploaded-2-floor-garage-blueprint',
                        'floors' => 2,
                        'slots' => 16,
                    ]),
                    'activated_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // 2. Two floors: Lantai 1 & Lantai 2
            $floorIds = [];
            foreach ([
                ['L1', 'Lantai 1', 1],
                ['L2', 'Lantai 2', 2],
            ] as [$code, $name, $level]) {
                $id = (string) Str::uuid();
                $floorIds[$code] = $id;
                DB::table('parking_floors')->insert([
                    'id' => $id,
                    'code' => $code,
                    'name' => $name,
                    'level' => $level,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // 3. Nodes matching the exact coordinates of the uploaded drawing (0..10 X, 0..10 Y)
            // Lantai 1: central vertical aisle around x=3.6, lower aisle y=3.0, upper aisle y=5.5, top exit y=8.2
            // Lantai 2: vertical aisle around x=6.4, lower aisle y=3.0, upper aisle y=5.5, top exit y=8.2
            $nodes = [
                // --- Lantai 1 structural nodes ---
                ['ENTRY',       'L1', 'ENTRY',        3.6, 0.4],
                ['N1',          'L1', 'INTERSECTION', 3.6, 1.5],
                ['N2',          'L1', 'INTERSECTION', 1.8, 3.3],
                ['N3',          'L1', 'INTERSECTION', 5.2, 3.3],
                ['N4',          'L1', 'INTERSECTION', 1.8, 5.5],
                ['N5',          'L1', 'INTERSECTION', 5.2, 5.5],
                ['N6',          'L1', 'INTERSECTION', 1.8, 8.2],
                ['N7',          'L1', 'INTERSECTION', 5.2, 8.2],
                ['L1-RAMP-UP',  'L1', 'RAMP',         9.2, 1.5],

                // --- Lantai 1 slot nodes (A-H) ---
                // Top row: left bay [A], right bay [B, C, D]
                ['A', 'L1', 'SLOT', 1.8, 6.9],
                ['B', 'L1', 'SLOT', 5.0, 6.9],
                ['C', 'L1', 'SLOT', 6.3, 6.9],
                ['D', 'L1', 'SLOT', 7.6, 6.9],
                // Bottom row: left bay [E], right bay [F, G, H]
                ['E', 'L1', 'SLOT', 1.8, 2.0],
                ['F', 'L1', 'SLOT', 5.0, 2.0],
                ['G', 'L1', 'SLOT', 6.3, 2.0],
                ['H', 'L1', 'SLOT', 7.6, 2.0],

                // --- Lantai 2 structural nodes ---
                ['L2-RAMP-UP',  'L2', 'RAMP',         9.2, 1.5],
                ['N8',          'L2', 'INTERSECTION', 6.4, 1.5],
                ['N9',          'L2', 'INTERSECTION', 2.4, 3.3],
                ['N10',         'L2', 'INTERSECTION', 7.6, 3.3],
                ['N11',         'L2', 'INTERSECTION', 2.4, 5.5],
                ['N12',         'L2', 'INTERSECTION', 7.6, 5.5],
                ['N13',         'L2', 'INTERSECTION', 2.4, 8.2],
                ['N14',         'L2', 'INTERSECTION', 7.6, 8.2],

                // --- Lantai 2 slot nodes (I-P) ---
                // Top row: left bay [I, J, K], right bay [L]
                ['I', 'L2', 'SLOT', 1.8, 6.9],
                ['J', 'L2', 'SLOT', 3.1, 6.9],
                ['K', 'L2', 'SLOT', 4.4, 6.9],
                ['L', 'L2', 'SLOT', 7.6, 6.9],
                // Bottom row: left bay [M, N, O], right bay [P]
                ['M', 'L2', 'SLOT', 1.8, 2.0],
                ['N', 'L2', 'SLOT', 3.1, 2.0],
                ['O', 'L2', 'SLOT', 4.4, 2.0],
                ['P', 'L2', 'SLOT', 7.6, 2.0],
            ];

            $nodeIds = [];
            foreach ($nodes as [$code, $floor, $type, $x, $y]) {
                $id = (string) Str::uuid();
                $nodeIds[$code] = $id;
                DB::table('parking_nodes')->insert([
                    'id' => $id,
                    'floor_id' => $floorIds[$floor],
                    'code' => $code,
                    'type' => $type,
                    'x' => $x,
                    'y' => $y,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // 4. Edges with exact distances from the uploaded blueprint
            $edges = [
                // Lantai 1 driving aisles
                ['ENTRY', 'N1', 5, true],
                ['N1', 'N2', 5, true],
                ['N1', 'N3', 7, true],
                ['N1', 'L1-RAMP-UP', 10, true],
                ['N2', 'N4', 6, true],
                ['N3', 'N5', 8, true],
                ['N4', 'N5', 8, true],
                ['N4', 'N6', 7, true],
                ['N5', 'N7', 8, true],
                ['N6', 'N7', 8, true],

                // Lantai 1 slot spurs
                ['N4', 'A', 1, true],
                ['N5', 'B', 1, true],
                ['N5', 'C', 1, true],
                ['N5', 'D', 1, true],
                ['N2', 'E', 1, true],
                ['N3', 'F', 1, true],
                ['N3', 'G', 1, true],
                ['N3', 'H', 1, true],

                // Inter-floor ramp connector (L1 -> L2)
                ['L1-RAMP-UP', 'L2-RAMP-UP', 12, true],

                // Lantai 2 driving aisles
                ['L2-RAMP-UP', 'N8', 10, true],
                ['N8', 'N9', 7, true],
                ['N8', 'N10', 5, true],
                ['N9', 'N11', 6, true],
                ['N10', 'N12', 6, true],
                ['N11', 'N12', 8, true],
                ['N11', 'N13', 7, true],
                ['N12', 'N14', 6, true],
                ['N13', 'N14', 8, true],

                // Lantai 2 slot spurs
                ['N11', 'I', 1, true],
                ['N11', 'J', 1, true],
                ['N11', 'K', 1, true],
                ['N12', 'L', 1, true],
                ['N9', 'M', 1, true],
                ['N9', 'N', 1, true],
                ['N9', 'O', 1, true],
                ['N10', 'P', 1, true],
            ];

            foreach ($edges as [$from, $to, $dist, $bidir]) {
                DB::table('parking_edges')->insert([
                    'id' => (string) Str::uuid(),
                    'code' => "{$from}-{$to}",
                    'from_node_id' => $nodeIds[$from],
                    'to_node_id' => $nodeIds[$to],
                    'distance_m' => $dist,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                if ($bidir) {
                    DB::table('parking_edges')->insert([
                        'id' => (string) Str::uuid(),
                        'code' => "{$to}-{$from}",
                        'from_node_id' => $nodeIds[$to],
                        'to_node_id' => $nodeIds[$from],
                        'distance_m' => $dist,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            // 5. All 16 Slots with EXACT dimensions & initial occupancy status matching the table on the image
            $slots = [
                // [code, anchor, slot_type, length_m, width_m, status, vehicle_types]
                // Lantai 1 (A-H)
                ['A', 'N4', 'LARGE',  5.5, 3.0, 'AVAILABLE', ['LARGE', 'CAR']],
                ['B', 'N5', 'MEDIUM', 4.8, 2.8, 'AVAILABLE', ['SMALL', 'MEDIUM']],
                ['C', 'N5', 'LARGE',  5.5, 3.0, 'OCCUPIED',  ['LARGE', 'CAR']],
                ['D', 'N5', 'MEDIUM', 4.8, 2.8, 'OCCUPIED',  ['SMALL', 'MEDIUM']],
                ['E', 'N2', 'MEDIUM', 4.8, 2.8, 'AVAILABLE', ['SMALL', 'MEDIUM']],
                ['F', 'N3', 'LARGE',  5.5, 3.0, 'OCCUPIED',  ['LARGE', 'CAR']],
                ['G', 'N3', 'MEDIUM', 4.8, 2.8, 'AVAILABLE', ['SMALL', 'MEDIUM']],
                ['H', 'N3', 'LARGE',  5.5, 3.0, 'AVAILABLE', ['LARGE', 'CAR']],

                // Lantai 2 (I-P)
                ['I', 'N11', 'LARGE',  5.5, 3.0, 'AVAILABLE', ['LARGE', 'CAR']],
                ['J', 'N11', 'MEDIUM', 4.8, 2.8, 'OCCUPIED',  ['SMALL', 'MEDIUM']],
                ['K', 'N11', 'LARGE',  5.5, 3.0, 'AVAILABLE', ['LARGE', 'CAR']],
                ['L', 'N12', 'MEDIUM', 4.8, 2.8, 'AVAILABLE', ['SMALL', 'MEDIUM']],
                ['M', 'N9',  'MEDIUM', 4.8, 2.8, 'AVAILABLE', ['SMALL', 'MEDIUM']],
                ['N', 'N9',  'LARGE',  5.5, 3.0, 'OCCUPIED',  ['LARGE', 'CAR']],
                ['O', 'N9',  'MEDIUM', 4.8, 2.8, 'AVAILABLE', ['SMALL', 'MEDIUM']],
                ['P', 'N10', 'LARGE',  5.5, 3.0, 'AVAILABLE', ['LARGE', 'CAR']],
            ];

            $slotIds = [];
            foreach ($slots as [$code, $anchor, $type, $len, $wid, $status, $vtypes]) {
                $id = (string) Str::uuid();
                $slotIds[$code] = $id;
                DB::table('parking_slots')->insert([
                    'id' => $id,
                    'code' => $code,
                    'anchor_node_id' => $nodeIds[$anchor],
                    'status' => $status,
                    'slot_type' => $type,
                    'vehicle_types' => json_encode($vtypes),
                    'length_m' => $len,
                    'width_m' => $wid,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // 6. IoT Sensors: Gate ultrasonic, Ramp obstacle ultrasonic, and LDR per slot
            DB::table('sensors')->insert([
                'id' => (string) Str::uuid(),
                'code' => 'US-ENTRY',
                'type' => 'GATE_LENGTH',
                'node_id' => $nodeIds['ENTRY'],
                'slot_id' => null,
                'mapped_edge_codes' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('sensors')->insert([
                'id' => (string) Str::uuid(),
                'code' => 'US-RAMP-L1-L2',
                'type' => 'INTERSECTION_OBSTACLE',
                'node_id' => $nodeIds['L1-RAMP-UP'],
                'slot_id' => null,
                'mapped_edge_codes' => json_encode(['L1-RAMP-UP-L2-RAMP-UP', 'L2-RAMP-UP-L1-RAMP-UP']),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // Ceiling-mounted Ultrasonic Sensors for BOTH live vehicle tracking (PASSING)
            // and automatic congestion rerouting (BLOCKED / CLEAR) on corridor nodes
            $ceilingSensors = [
                'N1'  => ['N1-N2', 'N2-N1', 'N1-N3', 'N3-N1'],
                'N2'  => ['N1-N2', 'N2-N1', 'N2-N4', 'N4-N2'],
                'N3'  => ['N1-N3', 'N3-N1', 'N3-N5', 'N5-N3'],
                'N4'  => ['N2-N4', 'N4-N2', 'N4-N5', 'N5-N4'],
                'N5'  => ['N3-N5', 'N5-N3', 'N4-N5', 'N5-N4'],
                'N6'  => ['N4-N6', 'N6-N4', 'N6-N7', 'N7-N6'],
                'N7'  => ['N5-N7', 'N7-N5', 'N6-N7', 'N7-N6'],
                'N8'  => ['N8-N9', 'N9-N8', 'N8-N10', 'N10-N8'],
                'N9'  => ['N8-N9', 'N9-N8', 'N9-N11', 'N11-N9'],
                'N10' => ['N8-N10', 'N10-N8', 'N10-N12', 'N12-N10'],
                'N11' => ['N9-N11', 'N11-N9', 'N11-N12', 'N12-N11'],
                'N12' => ['N10-N12', 'N12-N10', 'N11-N12', 'N12-N11'],
                'N13' => ['N11-N13', 'N13-N11', 'N13-N14', 'N14-N13'],
                'N14' => ['N12-N14', 'N14-N12', 'N13-N14', 'N14-N13'],
            ];
            foreach ($ceilingSensors as $nodeCode => $edgeList) {
                DB::table('sensors')->insert([
                    'id' => (string) Str::uuid(),
                    'code' => "US-{$nodeCode}",
                    'type' => 'INTERSECTION_OBSTACLE',
                    'node_id' => $nodeIds[$nodeCode],
                    'slot_id' => null,
                    'mapped_edge_codes' => json_encode($edgeList),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($slotIds as $code => $sId) {
                DB::table('sensors')->insert([
                    'id' => (string) Str::uuid(),
                    'code' => "LDR-{$code}",
                    'type' => 'SLOT_OCCUPANCY',
                    'node_id' => null,
                    'slot_id' => $sId,
                    'mapped_edge_codes' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        // Clear all cached topology geometry in Redis
        try {
            $ids = DB::table('topology_revisions')->pluck('id');
            foreach ($ids as $id) {
                Cache::forget('parking:topology:geometry:' . $id);
            }
        } catch (\Throwable) {
            // Ignore cache errors
        }
    }
}
