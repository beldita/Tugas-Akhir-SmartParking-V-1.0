<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Loads the exact single-floor layout from `algorithm/prototypes/single_floor/engine/parking_state.py`
 * (`2026-08-29-layout-v1`) as the active parking topology in PostgreSQL.
 *
 * Kept separate from SmartParkingTopologySeeder so existing automated tests for the
 * two-floor demo topology continue to pass unchanged.
 */
class SingleFloorPrototypeTopologySeeder extends Seeder
{
    public const VERSION = '2026-08-29-layout-v1';

    public function run(): void
    {
        $now = now();

        DB::transaction(function () use ($now) {
            // Clear existing active demo sessions/sensor records/topology so the single-floor map
            // is the sole active layout cleanly.
            DB::table('route_revisions')->delete();
            DB::table('route_sessions')->delete();
            DB::table('sensor_state_periods')->delete();
            DB::table('sensor_events')->delete();
            DB::table('sensors')->delete();
            DB::table('parking_slots')->delete();
            DB::table('parking_edges')->delete();
            DB::table('parking_nodes')->delete();
            DB::table('parking_floors')->delete();
            DB::table('topology_revisions')->delete();

            $revisionId = (string) Str::uuid();
            DB::table('topology_revisions')->insert([
                'id' => $revisionId,
                'version' => self::VERSION,
                'metadata' => json_encode([
                    'source' => 'algorithm/prototypes/single_floor/engine/parking_state.py',
                    'name' => 'Smart Parking Layout (Single Floor)',
                ]),
                'activated_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $floorId = (string) Str::uuid();
            DB::table('parking_floors')->insert([
                'id' => $floorId,
                'code' => 'L1',
                'name' => 'Lantai 1',
                'level' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // Exact ROAD_NODE_COORDS from algorithm/prototypes/single_floor/engine/parking_state.py
            $nodesSpec = [
                ['Entrance', 'ENTRY', 4, 0],
                ['N2', 'INTERSECTION', 1, 2],
                ['N3', 'INTERSECTION', 6, 2],
                ['N4', 'INTERSECTION', 1, 5],
                ['N5', 'INTERSECTION', 6, 5],
                ['N6', 'INTERSECTION', 1, 8],
                ['N7', 'INTERSECTION', 6, 8],
                ['A', 'SLOT', 1, 6],
                ['B', 'SLOT', 4, 6],
                ['C', 'SLOT', 6, 6],
                ['D', 'SLOT', 8, 6],
                ['E', 'SLOT', 1, 1],
                ['F', 'SLOT', 4, 1],
                ['G', 'SLOT', 6, 1],
                ['H', 'SLOT', 8, 1],
            ];

            $nodeIds = [];
            foreach ($nodesSpec as [$code, $type, $x, $y]) {
                $id = (string) Str::uuid();
                $nodeIds[$code] = $id;
                DB::table('parking_nodes')->insert([
                    'id' => $id,
                    'floor_id' => $floorId,
                    'code' => $code,
                    'type' => $type,
                    'x' => $x,
                    'y' => $y,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // Exact GRAPH_AUDIT_SPEC corridors (TWO_WAY -> stored as directed pair for FastAPI)
            $corridors = [
                ['Entrance', 'N2', 5],
                ['Entrance', 'N3', 7],
                ['N2', 'N4', 6],
                ['N3', 'N5', 8],
                ['N4', 'N5', 8],
                ['N4', 'N6', 7],
                ['N5', 'N7', 8],
                ['N4', 'A', 1],
                ['N5', 'B', 1],
                ['N5', 'C', 1],
                ['N5', 'D', 1],
                ['N2', 'E', 1],
                ['N3', 'F', 1],
                ['N3', 'G', 1],
                ['N3', 'H', 1],
            ];

            foreach ($corridors as [$from, $to, $distance]) {
                foreach ([[$from, $to], [$to, $from]] as [$src, $dst]) {
                    DB::table('parking_edges')->insert([
                        'id' => (string) Str::uuid(),
                        'code' => "{$src}-{$dst}",
                        'from_node_id' => $nodeIds[$src],
                        'to_node_id' => $nodeIds[$dst],
                        'distance_m' => $distance,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            // Exact DEFAULT_MAP slots A-H from prototype parking_state.py
            $slotsSpec = [
                ['A', 'N4', 'AVAILABLE', 'LARGE', ['LARGE', 'CAR'], 5.5, 3.0],
                ['B', 'N5', 'OCCUPIED', 'MEDIUM', ['SMALL', 'MEDIUM'], 4.8, 2.8],
                ['C', 'N5', 'AVAILABLE', 'LARGE', ['LARGE', 'CAR'], 5.5, 3.0],
                ['D', 'N5', 'OCCUPIED', 'MEDIUM', ['SMALL', 'MEDIUM'], 4.8, 2.8],
                ['E', 'N2', 'AVAILABLE', 'MEDIUM', ['SMALL', 'MEDIUM'], 4.8, 2.8],
                ['F', 'N3', 'AVAILABLE', 'LARGE', ['LARGE', 'CAR'], 5.5, 3.0],
                ['G', 'N3', 'OCCUPIED', 'MEDIUM', ['SMALL', 'MEDIUM'], 4.8, 2.8],
                ['H', 'N3', 'OCCUPIED', 'LARGE', ['LARGE', 'CAR'], 5.5, 3.0],
            ];

            $slotIds = [];
            foreach ($slotsSpec as [$code, $anchor, $status, $slotType, $vehicleTypes, $length, $width]) {
                $id = (string) Str::uuid();
                $slotIds[$code] = $id;
                DB::table('parking_slots')->insert([
                    'id' => $id,
                    'code' => $code,
                    'anchor_node_id' => $nodeIds[$anchor],
                    'status' => $status,
                    'slot_type' => $slotType,
                    'vehicle_types' => json_encode($vehicleTypes),
                    'length_m' => $length,
                    'width_m' => $width,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // Gate length sensor
            DB::table('sensors')->insert([
                'id' => (string) Str::uuid(),
                'code' => 'US-ENTRANCE',
                'type' => 'GATE_LENGTH',
                'node_id' => $nodeIds['Entrance'],
                'slot_id' => null,
                'mapped_edge_codes' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // Intersection obstacle sensors mapped to bidirectional road corridors
            $obstacleSensors = [
                ['US-N2', 'N2', ['N2-N4', 'N4-N2']],
                ['US-N3', 'N3', ['N3-N5', 'N5-N3']],
                ['US-N4', 'N4', ['N4-N5', 'N5-N4', 'N4-N6', 'N6-N4']],
                ['US-N5', 'N5', ['N4-N5', 'N5-N4', 'N5-N7', 'N7-N5']],
            ];
            foreach ($obstacleSensors as [$code, $nodeCode, $edgeCodes]) {
                DB::table('sensors')->insert([
                    'id' => (string) Str::uuid(),
                    'code' => $code,
                    'type' => 'INTERSECTION_OBSTACLE',
                    'node_id' => $nodeIds[$nodeCode],
                    'slot_id' => null,
                    'mapped_edge_codes' => json_encode($edgeCodes),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // Slot occupancy LDR sensors for A-H
            foreach ($slotIds as $slotCode => $slotId) {
                DB::table('sensors')->insert([
                    'id' => (string) Str::uuid(),
                    'code' => "LDR-{$slotCode}",
                    'type' => 'SLOT_OCCUPANCY',
                    'node_id' => null,
                    'slot_id' => $slotId,
                    'mapped_edge_codes' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        try {
            Cache::flush();
        } catch (Throwable) {
            // Ignore cache errors if Redis is temporarily unavailable.
        }
    }
}
