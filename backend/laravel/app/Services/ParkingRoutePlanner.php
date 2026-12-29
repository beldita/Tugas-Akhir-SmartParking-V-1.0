<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use InvalidArgumentException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ParkingRoutePlanner
{
    public function planForLength(string $originNodeId, float $lengthM): array
    {
        $classification = self::classifyLength($lengthM);
        if ($classification === null) {
            throw new InvalidArgumentException('Panjang kendaraan berada di luar rentang kelas yang valid.');
        }
        [$vehicleType, $widthM] = $classification;

        return $this->plan($originNodeId, $vehicleType, $lengthM, $widthM);
    }

    public static function classifyLength(float $lengthM): ?array
    {
        $settings = \App\Http\Controllers\OperatorSettingsController::currentSettings();
        $threshold = (float) $settings['vehicle_large_min_length_m'];
        if ($lengthM < $settings['vehicle_min_length_m'] || $lengthM > $settings['vehicle_max_length_m']) {
            return null;
        }

        $smallWidth = (float) $settings['vehicle_small_width_m'];
        $largeWidth = (float) $settings['vehicle_large_width_m'];

        return $lengthM > $threshold ? ['LARGE', $largeWidth] : ['SMALL', $smallWidth];
    }

    /**
     * Builds a point-in-time snapshot. FastAPI receives no database credential
     * and owns no durable state.
     */
    public function plan(string $originNodeId, string $vehicleType, float $lengthM, float $widthM, ?string $targetSlotId = null, ?string $sessionId = null): array
    {
        $revision = DB::table('topology_revisions')->whereNotNull('activated_at')->orderByDesc('activated_at')->orderBy('id')->first();
        if (! $revision) {
            throw new RuntimeException('No active topology revision is available.');
        }

        $nodes = DB::table('parking_nodes')->get(['id', 'x', 'y'])->map(fn ($node) => [
            'id' => $node->id, 'x' => (float) $node->x, 'y' => (float) $node->y,
        ])->all();
        $edges = DB::table('parking_edges')->get(['id', 'from_node_id', 'to_node_id', 'distance_m', 'is_active'])
            ->map(fn ($edge) => [
                'id' => $edge->id, 'source' => $edge->from_node_id, 'target' => $edge->to_node_id,
                'distance_m' => (float) $edge->distance_m, 'active' => (bool) $edge->is_active,
            ])->all();
        $held = DB::table('route_sessions')->whereNull('ended_at')->whereNotNull('selected_slot_id')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->pluck('id', 'selected_slot_id');
        $slots = DB::table('parking_slots')->get(['id', 'anchor_node_id', 'status', 'vehicle_types', 'slot_type', 'length_m', 'width_m'])
            ->map(fn ($slot) => [
                'id' => $slot->id, 'anchor_node_id' => $slot->anchor_node_id,
                'status' => $held->has($slot->id) && $held[$slot->id] !== $sessionId ? 'RESERVED' : $slot->status,
                'reserved_for_vehicle' => $held->has($slot->id) && $held[$slot->id] === $sessionId,
                'vehicle_types' => json_decode($slot->vehicle_types ?: '[]', true),
                'slot_type' => in_array($slot->slot_type, ['SMALL', 'MEDIUM', 'LARGE'], true) ? $slot->slot_type : null,
                'length_m' => (float) $slot->length_m, 'width_m' => (float) $slot->width_m,
            ])->all();
        $blockedEdgeCodes = DB::table('sensor_state_periods')
            ->whereNull('valid_until')->where('status', 'BLOCKED')->pluck('blocked_edge_codes')
            ->flatMap(fn ($encoded) => json_decode($encoded ?: '[]', true))->unique()->values()->all();
        $blockedEdgeIds = DB::table('parking_edges')->whereIn('code', $blockedEdgeCodes)->pluck('id')->all();

        try {
            $result = Http::timeout(3)->post(rtrim(config('parking.algorithm_url'), '/').'/route-plans', [
                'topology_revision' => $revision->version,
                'origin_node_id' => $originNodeId,
                'nodes' => $nodes,
                'edges' => $edges,
                'slots' => $slots,
                'blocked_edge_ids' => $blockedEdgeIds,
                'vehicle' => ['vehicle_type' => $vehicleType, 'length_m' => $lengthM, 'width_m' => $widthM],
                'target_slot_id' => $targetSlotId,
                'algorithm_params' => \App\Http\Controllers\OperatorAlgorithmController::currentParams(),
            ])->throw()->json();
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Route planner is unavailable.', previous: $exception);
        }

        if (!is_array($result) || !in_array($result['status'] ?? null, ['SUCCESS', 'NO_ROUTE'], true)) {
            throw new RuntimeException('Route planner returned an invalid result.');
        }

        return $result;
    }
}
