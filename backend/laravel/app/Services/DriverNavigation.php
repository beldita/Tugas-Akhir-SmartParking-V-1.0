<?php

namespace App\Services;

use App\Jobs\PlanDriverRoute;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DriverNavigation
{
    public function __construct(private ParkingRoutePlanner $planner) {}

    public function lockTopology(): object
    {
        $topology = DB::table('topology_revisions')->whereNotNull('activated_at')
            ->orderByDesc('activated_at')->orderBy('id')->lockForUpdate()->first();
        abort_unless($topology, 409, 'No active parking topology.');

        return $topology;
    }

    public function open(string $gateCode): array
    {
        return DB::transaction(function () use ($gateCode) {
            $topology = $this->lockTopology();
            $gate = DB::table('parking_nodes')->where('code', $gateCode)->where('type', 'ENTRY')->first();
            abort_unless($gate, 422, 'Unknown entry gate.');
            $this->expireSessions();
            abort_if(DB::table('route_sessions')->where('gate_node_id', $gate->id)
                ->whereNull('vehicle_length_m')->whereNull('ended_at')->exists(), 409, 'Gate is waiting for a measurement.');

            $id = (string) Str::uuid();
            $token = (string) Str::uuid();
            $sessionMinutes = (int) \App\Http\Controllers\OperatorSettingsController::currentSettings()['session_minutes'];
            DB::table('route_sessions')->insert([
                'id' => $id, 'public_token' => $token, 'topology_revision_id' => $topology->id,
                'gate_node_id' => $gate->id, 'current_node_id' => $gate->id,
                'expires_at' => now()->addMinutes($sessionMinutes),
                'created_at' => CarbonImmutable::now()->utc()->format('Y-m-d H:i:s.uP'), 'updated_at' => now(),
            ]);

            return [...$this->describe($this->authorize($id, $token)), 'token' => $token];
        });
    }

    public function authorize(string $id, ?string $token): object
    {
        $session = DB::table('route_sessions')->where('id', $id)->first();
        abort_unless($session && $token && hash_equals($session->public_token, $token), 404);

        return $session;
    }

    public function confirm(string $id, ?string $token, string $nodeCode): array
    {
        return DB::transaction(function () use ($id, $token, $nodeCode) {
            $this->lockTopology();
            $session = $this->authorize($id, $token);
            abort_unless($this->isActive($session), 409, 'Session has ended or expired.');
            $revision = $this->latestRevision($id);
            $route = json_decode($revision?->route_node_codes ?? '[]', true);
            $current = DB::table('parking_nodes')->where('id', $session->current_node_id)->value('code');
            $offset = array_search($current, $route, true);
            abort_unless($nodeCode === $current || ($offset !== false && ($route[$offset + 1] ?? null) === $nodeCode),
                422, 'Confirm the next route node.');
            $nodeId = DB::table('parking_nodes')->where('code', $nodeCode)->value('id');
            DB::table('route_sessions')->where('id', $id)->update(['current_node_id' => $nodeId, 'updated_at' => now()]);

            return $this->describe($this->authorize($id, $token));
        });
    }

    public function end(string $id, ?string $token): void
    {
        DB::transaction(function () use ($id, $token) {
            $this->lockTopology();
            $this->authorize($id, $token);
            DB::table('route_sessions')->where('id', $id)->whereNull('ended_at')->update([
                'ended_at' => now(), 'selected_slot_id' => null, 'updated_at' => now(),
            ]);
        });
    }

    public function measure(string $gateId, float $length, CarbonImmutable $observedAt): void
    {
        $this->expireSessions();
        $session = DB::table('route_sessions')->where('gate_node_id', $gateId)
            ->whereNull('vehicle_length_m')->whereNull('ended_at')->first();
        if (!$session || $observedAt->lessThanOrEqualTo(CarbonImmutable::parse($session->created_at))) {
            return;
        }

        $classification = ParkingRoutePlanner::classifyLength($length);
        if ($classification === null) {
            return;
        }
        [$type, $width] = $classification;
        $sessionMinutes = (int) \App\Http\Controllers\OperatorSettingsController::currentSettings()['session_minutes'];
        DB::table('route_sessions')->where('id', $session->id)->update([
            'vehicle_type' => $type, 'vehicle_length_m' => $length, 'vehicle_width_m' => $width,
            'planning_status' => 'PENDING', 'expires_at' => now()->addMinutes($sessionMinutes),
            'updated_at' => now(),
        ]);
        PlanDriverRoute::dispatch($session->id, 'VEHICLE_MEASURED');
    }

    public function scheduleAffected(?string $slotId, array $blockedCodes, bool $recover): void
    {
        $this->expireSessions();
        $sessions = DB::table('route_sessions')->whereNull('ended_at')->whereNotNull('vehicle_length_m')->get();
        foreach ($sessions as $session) {
            $revision = $this->latestRevision($session->id);
            $edges = json_decode($revision?->route_edge_codes ?? '[]', true);
            if (($slotId && $slotId === $session->selected_slot_id)
                || array_intersect($edges, $blockedCodes)
                || ($recover && $session->planning_status === 'NO_ROUTE')) {
                PlanDriverRoute::dispatch($session->id, 'SENSOR_CHANGED');
            }
        }
    }

    /**
     * Live vehicle tracking from ceiling-mounted ultrasonic sensors (e.g. US-N2, US-N4).
     * Advances the active driver's map position automatically when they pass under a sensor.
     */
    public function trackVehiclePass(?string $nodeId): ?string
    {
        if (!$nodeId) {
            return null;
        }
        $nodeCode = DB::table('parking_nodes')->where('id', $nodeId)->value('code');
        if (!$nodeCode) {
            return null;
        }

        $this->expireSessions();
        $sessions = DB::table('route_sessions')
            ->whereNull('ended_at')
            ->whereNotNull('vehicle_length_m')
            ->orderBy('created_at')
            ->get();

        foreach ($sessions as $session) {
            $revision = $this->latestRevision($session->id);
            $route = json_decode($revision?->route_node_codes ?? '[]', true);
            if (in_array($nodeCode, $route, true) && $session->current_node_id !== $nodeId) {
                DB::table('route_sessions')->where('id', $session->id)->update([
                    'current_node_id' => $nodeId,
                    'updated_at' => now(),
                ]);

                return $session->id;
            }
        }

        // Fallback: if only one active session exists, move its marker to the detected node
        if ($sessions->count() === 1) {
            $only = $sessions->first();
            if ($only->current_node_id !== $nodeId) {
                DB::table('route_sessions')->where('id', $only->id)->update([
                    'current_node_id' => $nodeId,
                    'updated_at' => now(),
                ]);

                return $only->id;
            }
        }

        return null;
    }

    public function plan(string $id, string $reason): void
    {
        $error = DB::transaction(function () use ($id, $reason) {
            $topology = $this->lockTopology();
            $this->expireSessions();
            $session = DB::table('route_sessions')->where('id', $id)->whereNull('ended_at')->first();
            if (!$session || !$session->vehicle_length_m || $session->topology_revision_id !== $topology->id) {
                return null;
            }

            try {
                $result = $this->requestPlan($session, $session->selected_slot_id);
                if ($session->selected_slot_id && $result['status'] === 'NO_ROUTE') {
                    $result = $this->requestPlan($session, null);
                }
            } catch (RuntimeException | HttpClientException $error) {
                DB::table('route_sessions')->where('id', $id)->update(['planning_status' => 'PLANNER_UNAVAILABLE']);

                return $error;
            }

            $slotId = $result['selected_slot_id'] ?? null;
            $slotCode = $slotId ? DB::table('parking_slots')->where('id', $slotId)->value('code') : null;
            $latest = $this->latestRevision($id);
            $nodes = $this->codes('parking_nodes', $result['route']['nodes'] ?? []);
            $edges = $this->codes('parking_edges', $result['route']['edge_ids'] ?? []);
            $blocked = $this->codes('parking_edges', $result['blocked_edge_ids'] ?? []);
            $distance = $result['route']['total_cost_m'] ?? null;
            DB::table('route_sessions')->where('id', $id)->update([
                'selected_slot_id' => $slotId, 'planning_status' => $result['status'], 'updated_at' => now(),
            ]);

            if (!$latest || $latest->status !== $result['status'] || $latest->selected_slot_code !== $slotCode
                || json_decode($latest->route_node_codes, true) !== $nodes
                || json_decode($latest->route_edge_codes, true) !== $edges
                || json_decode($latest->blocked_edge_codes, true) !== $blocked
                || ($latest->total_cost_m === null ? null : (float) $latest->total_cost_m) !== ($distance === null ? null : (float) $distance)) {
                DB::table('route_revisions')->insert([
                    'id' => (string) Str::uuid(), 'route_session_id' => $id, 'revision_no' => ($latest?->revision_no ?? 0) + 1,
                    'status' => $result['status'], 'reason' => $reason, 'topology_revision_id' => $topology->id,
                    'selected_slot_code' => $slotCode, 'total_cost_m' => $distance, 'sensor_state_at' => now(),
                    'route_node_codes' => json_encode($nodes), 'route_edge_codes' => json_encode($edges),
                    'blocked_edge_codes' => json_encode($blocked), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            return null;
        });
        if ($error) {
            throw $error;
        }
    }

    public function describe(object $session): array
    {
        $revision = $this->latestRevision($session->id);
        $plan = null;
        if ($revision) {
            $codes = json_decode($revision->route_node_codes, true);
            $nodes = DB::table('parking_nodes')->join('parking_floors', 'parking_nodes.floor_id', '=', 'parking_floors.id')
                ->whereIn('parking_nodes.code', $codes)
                ->get(['parking_nodes.code', 'parking_nodes.type', 'x', 'y', 'parking_floors.code as floor_code'])->keyBy('code');
            $steps = array_values(array_filter(array_map(fn ($code) => $nodes->get($code), $codes)));
            $edgeCodes = json_decode($revision->route_edge_codes, true);
            $transitions = [];
            foreach ($steps as $index => $step) {
                $next = $steps[$index + 1] ?? null;
                if ($next && $step->floor_code !== $next->floor_code) {
                    $transitions[] = [
                        'edge_code' => $edgeCodes[$index] ?? null,
                        'from_floor_code' => $step->floor_code,
                        'to_floor_code' => $next->floor_code,
                    ];
                }
            }
            $plan = [
                'number' => $revision->revision_no, 'status' => $revision->status, 'reason' => $revision->reason,
                'slot_code' => $revision->selected_slot_code,
                'total_cost_m' => $revision->total_cost_m === null ? null : (float) $revision->total_cost_m,
                'steps' => $steps,
                'edge_codes' => $edgeCodes,
                'floor_transitions' => $transitions,
                'blocked_edge_codes' => json_decode($revision->blocked_edge_codes, true),
            ];
        }

        return [
            'id' => $session->id,
            'status' => $session->ended_at
                ? ($session->planning_status === 'EXPIRED' ? 'EXPIRED' : 'ENDED')
                : ($this->isActive($session) ? $session->planning_status : 'EXPIRED'),
            'current_node_code' => DB::table('parking_nodes')->where('id', $session->current_node_id)->value('code'),
            'vehicle_type' => $session->vehicle_type,
            'length_m' => $session->vehicle_length_m === null ? null : (float) $session->vehicle_length_m,
            'expires_at' => $session->expires_at ? CarbonImmutable::parse($session->expires_at)->toIso8601String() : null,
            'revision' => $plan,
        ];
    }

    private function requestPlan(object $session, ?string $target): array
    {
        return $this->planner->plan($session->current_node_id, $session->vehicle_type, (float) $session->vehicle_length_m,
            (float) $session->vehicle_width_m, $target, $session->id);
    }

    private function latestRevision(string $id): ?object
    {
        return DB::table('route_revisions')->where('route_session_id', $id)->orderByDesc('revision_no')->first();
    }

    private function codes(string $table, array $ids): array
    {
        $codes = DB::table($table)->whereIn('id', $ids)->pluck('code', 'id');

        return array_map(fn ($id) => $codes[$id], $ids);
    }

    private function isActive(object $session): bool
    {
        return !$session->ended_at && (!$session->expires_at || CarbonImmutable::parse($session->expires_at)->isFuture());
    }

    private function expireSessions(): void
    {
        DB::table('route_sessions')->whereNull('ended_at')->where('expires_at', '<=', now())->update([
            'ended_at' => now(), 'selected_slot_id' => null, 'planning_status' => 'EXPIRED', 'updated_at' => now(),
        ]);
    }
}
