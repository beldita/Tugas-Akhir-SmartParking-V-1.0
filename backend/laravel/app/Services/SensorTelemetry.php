<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SensorTelemetry
{
    public function __construct(private DriverNavigation $navigation) {}

    public function ingest(array $data, array $original): array
    {
        return DB::transaction(function () use ($data, $original) {
            $this->navigation->lockTopology();
            $result = ['event_id' => $data['event_id'], 'accepted' => true, 'duplicate' => false];
            if (DB::table('sensor_events')->where('event_id', $data['event_id'])->exists()) {
                return [...$result, 'accepted' => false, 'duplicate' => true];
            }

            $sensor = DB::table('sensors')->where('code', $data['sensor_code'])->first();
            abort_unless($sensor, 422, 'Unknown sensor_code.');
            $status = $data['status'];
            $blocked = $this->validateSensor($sensor, $data);
            $observed = CarbonImmutable::parse($data['observed_at'])->utc();
            $observedStamp = $observed->format('Y-m-d H:i:s.uP');
            $id = (string) Str::uuid();
            DB::table('sensor_events')->insert([
                'id' => $id, 'event_id' => $data['event_id'], 'sensor_id' => $sensor->id,
                'status' => $status, 'blocked_edge_codes' => json_encode($blocked),
                'observed_at' => $observedStamp, 'received_at' => now(), 'source' => $data['source'],
                'payload' => json_encode($original), 'created_at' => now(), 'updated_at' => now(),
            ]);

            $active = DB::table('sensor_state_periods')->where('sensor_id', $sensor->id)
                ->whereNull('valid_until')->orderByDesc('valid_from')->first();

            // Ceiling ultrasonic PASSING event tracks moving vehicles live without closing/blocking the lane
            if ($sensor->type === 'INTERSECTION_OBSTACLE' && $status === 'PASSING') {
                $trackedSessionId = $this->navigation->trackVehiclePass($sensor->node_id);

                return [...$result, 'late' => false, 'tracked_session_id' => $trackedSessionId];
            }

            if ($active && CarbonImmutable::parse($active->valid_from)->greaterThanOrEqualTo($observed)) {
                return [...$result, 'late' => true];
            }
            if ($active) {
                DB::table('sensor_state_periods')->where('id', $active->id)->update([
                    'valid_until' => $observedStamp, 'updated_at' => now(),
                ]);
            }
            DB::table('sensor_state_periods')->insert([
                'id' => (string) Str::uuid(), 'sensor_id' => $sensor->id, 'event_id' => $id,
                'status' => $status, 'blocked_edge_codes' => json_encode($blocked),
                'valid_from' => $observedStamp, 'created_at' => now(), 'updated_at' => now(),
            ]);

            if ($sensor->type === 'GATE_LENGTH') {
                $this->navigation->measure($sensor->node_id, (float) $data['length_m'], $observed);
            } elseif ($sensor->type === 'SLOT_OCCUPANCY') {
                $slot = DB::table('parking_slots')->where('id', $sensor->slot_id);
                if ($slot->value('status') !== $status) {
                    $slot->update(['status' => $status, 'updated_at' => now()]);
                    $this->navigation->scheduleAffected(
                        $status === 'OCCUPIED' ? $sensor->slot_id : null, [], $status === 'AVAILABLE',
                    );
                }
            } else {
                $previous = json_decode($active?->blocked_edge_codes ?? '[]', true);
                $this->navigation->scheduleAffected(null, array_diff($blocked, $previous), (bool) array_diff($previous, $blocked));
            }

            return [...$result, 'late' => false];
        });
    }

    private function validateSensor(object $sensor, array $data): array
    {
        $status = $data['status'];
        if ($sensor->type === 'GATE_LENGTH') {
            abort_unless($sensor->node_id && $status === 'MEASURED' && isset($data['length_m']), 422, 'Gate length requires MEASURED and length_m.');
            abort_if(ParkingRoutePlanner::classifyLength((float) $data['length_m']) === null, 422, 'Panjang kendaraan berada di luar rentang kelas yang valid.');

            return [];
        }
        if ($sensor->type === 'SLOT_OCCUPANCY') {
            abort_unless($sensor->slot_id && in_array($status, ['OCCUPIED', 'AVAILABLE'], true), 422, 'Invalid slot observation.');

            return [];
        }

        abort_unless($sensor->type === 'INTERSECTION_OBSTACLE' && in_array($status, ['CLEAR', 'BLOCKED', 'PASSING'], true), 422, 'Invalid obstruction observation.');
        if ($status === 'CLEAR' || $status === 'PASSING') {
            return [];
        }

        $mapped = json_decode($sensor->mapped_edge_codes ?? '[]', true);
        $blocked = array_values(array_unique($data['blocked_edge_codes'] ?? $mapped));
        abort_if(!$blocked || ($mapped && array_diff($blocked, $mapped)), 422, 'Obstruction requires mapped edge codes.');
        abort_unless(DB::table('parking_edges')->whereIn('code', $blocked)->count() === count($blocked), 422, 'Unknown blocked edge.');

        return $blocked;
    }
}
