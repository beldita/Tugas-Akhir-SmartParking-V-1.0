<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ParkingTopologyController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(self::snapshot());
    }

    /**
     * Build a public, read-only snapshot of the active parking topology
     * combined with live slot availability and blocked edge codes.
     */
    public static function snapshot(): array
    {
        $empty = [
            'topology_revision_id' => null,
            'version' => null,
            'floors' => [],
            'nodes' => [],
            'edges' => [],
            'slots' => [],
            'blocked_edge_codes' => [],
            'generated_at' => now()->toIso8601String(),
        ];

        if (!Schema::hasTable('topology_revisions')) {
            return $empty;
        }

        $topology = DB::table('topology_revisions')
            ->whereNotNull('activated_at')
            ->orderByDesc('activated_at')
            ->orderBy('id')
            ->first(['id', 'version', 'activated_at']);

        if (!$topology) {
            return $empty;
        }

        $loadGeometry = function () {
            $floors = DB::table('parking_floors')
                ->orderBy('level')
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'level'])
                ->map(fn ($floor) => [
                    'code' => $floor->code,
                    'name' => $floor->name,
                    'level' => (int) $floor->level,
                ])
                ->values()
                ->all();

            $nodes = DB::table('parking_nodes')
                ->join('parking_floors', 'parking_nodes.floor_id', '=', 'parking_floors.id')
                ->orderBy('parking_floors.level')
                ->orderBy('parking_nodes.code')
                ->get([
                    'parking_nodes.id',
                    'parking_nodes.code',
                    'parking_nodes.type',
                    'parking_nodes.x',
                    'parking_nodes.y',
                    'parking_floors.code as floor_code',
                ]);

            $nodeCodeById = $nodes->pluck('code', 'id');

            $edges = DB::table('parking_edges')
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['code', 'from_node_id', 'to_node_id', 'distance_m'])
                ->map(fn ($edge) => [
                    'code' => $edge->code,
                    'from_node_code' => $nodeCodeById[$edge->from_node_id] ?? null,
                    'to_node_code' => $nodeCodeById[$edge->to_node_id] ?? null,
                    'distance_m' => (float) $edge->distance_m,
                ])
                ->filter(fn ($edge) => $edge['from_node_code'] && $edge['to_node_code'])
                ->values()
                ->all();

            $slotMeta = DB::table('parking_slots')
                ->orderBy('code')
                ->get(['id', 'code', 'anchor_node_id', 'slot_type', 'length_m', 'width_m'])
                ->map(fn ($slot) => [
                    'id' => $slot->id,
                    'code' => $slot->code,
                    'anchor_node_code' => $nodeCodeById[$slot->anchor_node_id] ?? null,
                    'slot_type' => $slot->slot_type,
                    'length_m' => $slot->length_m === null ? null : (float) $slot->length_m,
                    'width_m' => $slot->width_m === null ? null : (float) $slot->width_m,
                ])
                ->values()
                ->all();

            return [
                'floors' => $floors,
                'nodes' => $nodes->map(fn ($node) => [
                    'code' => $node->code,
                    'type' => $node->type,
                    'x' => (float) $node->x,
                    'y' => (float) $node->y,
                    'floor_code' => $node->floor_code,
                ])->values()->all(),
                'edges' => $edges,
                'slot_meta' => $slotMeta,
            ];
        };

        // Cache static geometry briefly so high concurrent traffic does not repeatedly scan graph tables.
        // Fall back directly to DB if cache store is unavailable.
        $cacheKey = 'parking:topology:geometry:' . $topology->id;
        try {
            $geometry = Cache::remember($cacheKey, 60, $loadGeometry);
        } catch (Throwable) {
            $geometry = $loadGeometry();
        }

        $slotStatuses = DB::table('parking_slots')->pluck('status', 'id');

        $reservedSlotIds = DB::table('route_sessions')
            ->whereNull('ended_at')
            ->whereNotNull('selected_slot_id')
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->pluck('selected_slot_id')
            ->flip();

        $slots = array_map(function (array $slot) use ($slotStatuses, $reservedSlotIds) {
            $physicalStatus = $slotStatuses[$slot['id']] ?? 'AVAILABLE';
            $effectiveStatus = $physicalStatus;
            if ($physicalStatus === 'AVAILABLE' && isset($reservedSlotIds[$slot['id']])) {
                $effectiveStatus = 'RESERVED';
            }

            return [
                'code' => $slot['code'],
                'anchor_node_code' => $slot['anchor_node_code'],
                'slot_type' => $slot['slot_type'],
                'length_m' => $slot['length_m'],
                'width_m' => $slot['width_m'],
                'physical_status' => $physicalStatus,
                'status' => $effectiveStatus,
            ];
        }, $geometry['slot_meta']);

        $blockedEdgeCodes = DB::table('sensor_state_periods')
            ->whereNull('valid_until')
            ->where('status', 'BLOCKED')
            ->pluck('blocked_edge_codes')
            ->flatMap(fn ($json) => json_decode($json ?: '[]', true) ?: [])
            ->filter()
            ->unique()
            ->values()
            ->all();

        return [
            'topology_revision_id' => $topology->id,
            'version' => $topology->version,
            'floors' => $geometry['floors'],
            'nodes' => $geometry['nodes'],
            'edges' => $geometry['edges'],
            'slots' => $slots,
            'blocked_edge_codes' => $blockedEdgeCodes,
            'generated_at' => now()->toIso8601String(),
        ];
    }
}
