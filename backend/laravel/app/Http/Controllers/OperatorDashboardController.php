<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\ParkingTopologyController;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class OperatorDashboardController extends Controller
{
    public function index(): View
    {
        $topology = ParkingTopologyController::snapshot();

        $activeSensors = DB::table('sensor_state_periods as periods')
            ->join('sensors', 'sensors.id', '=', 'periods.sensor_id')
            ->whereNull('periods.valid_until')
            ->orderBy('sensors.code')
            ->get(['sensors.code', 'sensors.type', 'periods.status', 'periods.blocked_edge_codes', 'periods.valid_from'])
            ->map(function ($row) {
                $observed = CarbonImmutable::parse($row->valid_from);
                $row->age_human = $observed->diffForHumans();
                $row->blocked_edges = json_decode($row->blocked_edge_codes ?: '[]', true) ?: [];

                return $row;
            });

        $recentRevisions = DB::table('route_revisions')
            ->whereNotNull('reason')
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['route_session_id', 'revision_no', 'status', 'reason', 'selected_slot_code', 'total_cost_m', 'sensor_state_at', 'created_at']);

        $activeSessionsCount = Schema::hasTable('route_sessions')
            ? DB::table('route_sessions')
                ->whereNull('ended_at')
                ->where(function ($query) {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->count()
            : 0;

        $slots = collect($topology['slots'] ?? []);
        $totalSlots = $slots->count();
        $availableSlots = $slots->where('status', 'AVAILABLE')->count();
        $reservedSlots = $slots->where('status', 'RESERVED')->count();
        $occupiedSlots = $slots->where('status', 'OCCUPIED')->count();
        $occupancyPct = $totalSlots > 0 ? (int) round((($occupiedSlots + $reservedSlots) / $totalSlots) * 100) : 0;
        $sensorsCount = Schema::hasTable('sensors') ? DB::table('sensors')->count() : 0;

        $stats = [
            'total_slots' => $totalSlots,
            'available_slots' => $availableSlots,
            'reserved_slots' => $reservedSlots,
            'occupied_slots' => $occupiedSlots,
            'occupancy_pct' => $occupancyPct,
            'active_sessions' => $activeSessionsCount,
            'blocked_edges' => count($topology['blocked_edge_codes'] ?? []),
            'floors_count' => count($topology['floors'] ?? []),
            'sensors_count' => $sensorsCount,
        ];

        $copilotParts = [
            "Tersedia {$stats['available_slots']} dari {$stats['total_slots']} slot ({$stats['occupancy_pct']}% terpakai)",
            "{$stats['occupied_slots']} terisi fisik & {$stats['reserved_slots']} dipesan",
            "{$stats['active_sessions']} sesi kendaraan aktif",
        ];
        if ($stats['blocked_edges'] > 0) {
            $copilotParts[] = "PERHATIAN: {$stats['blocked_edges']} ruas terhalang — periksa kondisi lapangan sebelum tindakan";
        } else {
            $copilotParts[] = 'seluruh koridor terpantau lancar';
        }
        $copilotNotice = implode(' · ', $copilotParts).'.';

        return view('operator.dashboard', [
            'topology' => $topology,
            'stats' => $stats,
            'activeSensors' => $activeSensors,
            'recentRevisions' => $recentRevisions,
            'copilotNotice' => $copilotNotice,
        ]);
    }

    public function topology(): View
    {
        $floors = DB::table('parking_floors')->orderBy('level')->orderBy('code')->get();
        $nodes = DB::table('parking_nodes')
            ->join('parking_floors', 'parking_nodes.floor_id', '=', 'parking_floors.id')
            ->orderBy('parking_floors.level')
            ->orderBy('parking_nodes.code')
            ->get(['parking_nodes.*', 'parking_floors.code as floor_code', 'parking_floors.name as floor_name']);
        $edges = DB::table('parking_edges')
            ->join('parking_nodes as from_n', 'parking_edges.from_node_id', '=', 'from_n.id')
            ->join('parking_nodes as to_n', 'parking_edges.to_node_id', '=', 'to_n.id')
            ->orderBy('parking_edges.code')
            ->get(['parking_edges.*', 'from_n.code as from_code', 'to_n.code as to_code']);
        $slots = DB::table('parking_slots')
            ->join('parking_nodes', 'parking_slots.anchor_node_id', '=', 'parking_nodes.id')
            ->orderBy('parking_slots.code')
            ->get(['parking_slots.*', 'parking_nodes.code as anchor_code']);
        $sensors = DB::table('sensors')
            ->leftJoin('parking_nodes', 'sensors.node_id', '=', 'parking_nodes.id')
            ->leftJoin('parking_slots', 'sensors.slot_id', '=', 'parking_slots.id')
            ->orderBy('sensors.code')
            ->get(['sensors.*', 'parking_nodes.code as node_code', 'parking_slots.code as slot_code']);

        return view('operator.topology', [
            'topology' => ParkingTopologyController::snapshot(),
            'floors' => $floors,
            'nodes' => $nodes,
            'edges' => $edges,
            'slots' => $slots,
            'sensors' => $sensors,
            'slotTypes' => OperatorSettingsController::slotTypes(),
        ]);
    }

    public function storeFloor(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:parking_floors,code'],
            'name' => ['required', 'string', 'max:100'],
            'level' => ['required', 'integer', 'between:-10,50'],
        ]);

        $id = (string) Str::uuid();
        DB::table('parking_floors')->insert([
            'id' => $id,
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'level' => (int) $data['level'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->invalidateTopologyCache();

        return $this->respondOk($request, 'Lantai baru berhasil ditambahkan.', ['id' => $id]);
    }

    public function storeNode(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:parking_nodes,code'],
            'floor_id' => ['required', 'uuid', 'exists:parking_floors,id'],
            'type' => ['required', Rule::in(['ENTRY', 'INTERSECTION', 'RAMP', 'SLOT'])],
            'x' => ['required', 'numeric', 'between:-10000,10000'],
            'y' => ['required', 'numeric', 'between:-10000,10000'],
        ]);

        $id = (string) Str::uuid();
        DB::table('parking_nodes')->insert([
            'id' => $id,
            'floor_id' => $data['floor_id'],
            'code' => trim($data['code']),
            'type' => $data['type'],
            'x' => (float) $data['x'],
            'y' => (float) $data['y'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->invalidateTopologyCache();

        return $this->respondOk($request, 'Titik simpang baru berhasil ditambahkan.', ['id' => $id]);
    }

    public function storeEdge(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:100'],
            'from_node_id' => ['required', 'uuid', 'exists:parking_nodes,id'],
            'to_node_id' => ['required', 'uuid', 'exists:parking_nodes,id', 'different:from_node_id'],
            'distance_m' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'bidirectional' => ['nullable', 'boolean'],
        ]);

        $fromCode = DB::table('parking_nodes')->where('id', $data['from_node_id'])->value('code');
        $toCode = DB::table('parking_nodes')->where('id', $data['to_node_id'])->value('code');
        $code = trim((string) ($data['code'] ?? '')) ?: "{$fromCode}-{$toCode}";

        if (DB::table('parking_edges')->where('code', $code)->exists()) {
            return $request->expectsJson()
                ? response()->json(['message' => "Kode ruas {$code} sudah ada."], 422)
                : back()->withErrors(['code' => "Kode ruas {$code} sudah ada."]);
        }

        $now = now();
        DB::table('parking_edges')->insert([
            'id' => (string) Str::uuid(),
            'code' => $code,
            'from_node_id' => $data['from_node_id'],
            'to_node_id' => $data['to_node_id'],
            'distance_m' => (float) $data['distance_m'],
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($request->boolean('bidirectional')) {
            $revCode = "{$toCode}-{$fromCode}";
            if (!DB::table('parking_edges')->where('code', $revCode)->exists()) {
                DB::table('parking_edges')->insert([
                    'id' => (string) Str::uuid(),
                    'code' => $revCode,
                    'from_node_id' => $data['to_node_id'],
                    'to_node_id' => $data['from_node_id'],
                    'distance_m' => (float) $data['distance_m'],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $this->invalidateTopologyCache();

        return $this->respondOk($request, 'Ruas jalan baru berhasil ditambahkan.');
    }

    public function storeSensor(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80', 'unique:sensors,code'],
            'type' => ['required', Rule::in(['GATE_LENGTH', 'SLOT_OCCUPANCY', 'INTERSECTION_OBSTACLE'])],
            'node_id' => ['nullable', 'uuid', 'exists:parking_nodes,id'],
            'slot_id' => ['nullable', 'uuid', 'exists:parking_slots,id'],
            'mapped_edge_codes' => ['nullable', 'string', 'max:500'],
        ]);

        $edgeCodes = collect(explode(',', (string) ($data['mapped_edge_codes'] ?? '')))
            ->map(fn ($code) => trim($code))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $id = (string) Str::uuid();
        DB::table('sensors')->insert([
            'id' => $id,
            'code' => strtoupper(trim($data['code'])),
            'type' => $data['type'],
            'node_id' => $data['node_id'] ?? null,
            'slot_id' => $data['slot_id'] ?? null,
            'mapped_edge_codes' => empty($edgeCodes) ? null : json_encode($edgeCodes),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->respondOk($request, 'Sensor IoT baru berhasil ditambahkan.', ['id' => $id]);
    }

    public function updateSlot(Request $request, string $slot): RedirectResponse|JsonResponse
    {
        $allowedTypes = OperatorSettingsController::slotTypeCodes();
        $data = $request->validate([
            'length_m' => ['required', 'numeric', 'gt:0', 'max:30'],
            'width_m' => ['required', 'numeric', 'gt:0', 'max:15'],
            'slot_type' => ['nullable', Rule::in($allowedTypes)],
            'status' => ['required', Rule::in(['AVAILABLE', 'OCCUPIED'])],
            'vehicle_types' => ['nullable', 'string', 'max:200'],
        ]);

        $vehicleTypes = collect(explode(',', (string) ($data['vehicle_types'] ?? '')))
            ->map(fn ($t) => strtoupper(trim($t)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($vehicleTypes) && !empty($data['slot_type'])) {
            $vehicleTypes = [$data['slot_type']];
        }

        $updated = DB::table('parking_slots')->where('id', $slot)->update([
            'length_m' => (float) $data['length_m'],
            'width_m' => (float) $data['width_m'],
            'slot_type' => $data['slot_type'] ?? null,
            'status' => $data['status'],
            'vehicle_types' => json_encode($vehicleTypes),
            'updated_at' => now(),
        ]);

        abort_unless($updated > 0, 404);
        $this->invalidateTopologyCache();

        return $this->respondOk($request, 'Parameter slot parkir berhasil diperbarui dan cache denah disegarkan.');
    }

    public function storeSlot(Request $request): RedirectResponse|JsonResponse
    {
        $allowedTypes = OperatorSettingsController::slotTypeCodes();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:parking_slots,code'],
            'anchor_node_id' => ['required', 'uuid', 'exists:parking_nodes,id'],
            'length_m' => ['required', 'numeric', 'gt:0', 'max:30'],
            'width_m' => ['required', 'numeric', 'gt:0', 'max:15'],
            'slot_type' => ['required', Rule::in($allowedTypes)],
            'vehicle_types' => ['nullable', 'string', 'max:200'],
        ]);

        $vehicleTypes = collect(explode(',', (string) ($data['vehicle_types'] ?? '')))
            ->map(fn ($t) => strtoupper(trim($t)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($vehicleTypes)) {
            $vehicleTypes = [$data['slot_type']];
        }

        $id = (string) Str::uuid();
        DB::table('parking_slots')->insert([
            'id' => $id,
            'code' => strtoupper(trim($data['code'])),
            'anchor_node_id' => $data['anchor_node_id'],
            'status' => 'AVAILABLE',
            'slot_type' => $data['slot_type'],
            'vehicle_types' => json_encode($vehicleTypes),
            'length_m' => (float) $data['length_m'],
            'width_m' => (float) $data['width_m'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->invalidateTopologyCache();

        return $this->respondOk($request, 'Slot parkir baru berhasil ditambahkan.', ['id' => $id]);
    }

    public function updateEdge(Request $request, string $edge): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'distance_m' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $updated = DB::table('parking_edges')->where('id', $edge)->update([
            'distance_m' => (float) $data['distance_m'],
            'is_active' => $request->boolean('is_active'),
            'updated_at' => now(),
        ]);

        abort_unless($updated > 0, 404);
        $this->invalidateTopologyCache();

        return $this->respondOk($request, 'Parameter ruas jalan berhasil diperbarui.');
    }

    public function updateNode(Request $request, string $node): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'x' => ['required', 'numeric', 'between:-10000,10000'],
            'y' => ['required', 'numeric', 'between:-10000,10000'],
            'type' => ['required', Rule::in(['ENTRY', 'INTERSECTION', 'RAMP', 'SLOT'])],
        ]);

        $updated = DB::table('parking_nodes')->where('id', $node)->update([
            'x' => (float) $data['x'],
            'y' => (float) $data['y'],
            'type' => $data['type'],
            'updated_at' => now(),
        ]);

        abort_unless($updated > 0, 404);
        $this->invalidateTopologyCache();

        return $this->respondOk($request, 'Koordinat simpang berhasil diperbarui.');
    }

    public function updateSensor(Request $request, string $sensor): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'mapped_edge_codes' => ['nullable', 'string', 'max:500'],
            'node_id' => ['nullable', 'uuid', 'exists:parking_nodes,id'],
            'slot_id' => ['nullable', 'uuid', 'exists:parking_slots,id'],
        ]);

        $edgeCodes = collect(explode(',', (string) ($data['mapped_edge_codes'] ?? '')))
            ->map(fn ($code) => trim($code))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $updated = DB::table('sensors')->where('id', $sensor)->update([
            'mapped_edge_codes' => empty($edgeCodes) ? null : json_encode($edgeCodes),
            'node_id' => $data['node_id'] ?? null,
            'slot_id' => $data['slot_id'] ?? null,
            'updated_at' => now(),
        ]);

        abort_unless($updated > 0, 404);

        return $this->respondOk($request, 'Pemetaan sensor berhasil diperbarui.');
    }

    public function updateFloor(Request $request, string $floor): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'level' => ['required', 'integer', 'between:-10,50'],
        ]);

        $updated = DB::table('parking_floors')->where('id', $floor)->update([
            'name' => trim($data['name']),
            'level' => (int) $data['level'],
            'updated_at' => now(),
        ]);

        abort_unless($updated > 0, 404);
        $this->invalidateTopologyCache();

        return $this->respondOk($request, 'Data lantai berhasil diperbarui.');
    }

    public function deleteFloor(Request $request, string $floor): RedirectResponse|JsonResponse
    {
        if (DB::table('parking_nodes')->where('floor_id', $floor)->exists()) {
            return $this->respondError($request, 'Tidak dapat menghapus lantai yang masih memiliki simpang/node. Hapus node di lantai tersebut terlebih dahulu.');
        }

        $deleted = DB::table('parking_floors')->where('id', $floor)->delete();
        abort_unless($deleted > 0, 404);
        $this->invalidateTopologyCache();

        return $this->respondOk($request, 'Lantai berhasil dihapus.');
    }

    public function deleteNode(Request $request, string $node): RedirectResponse|JsonResponse
    {
        if (DB::table('parking_edges')->where('from_node_id', $node)->orWhere('to_node_id', $node)->exists()) {
            return $this->respondError($request, 'Tidak dapat menghapus node yang masih terhubung ruas jalan. Hapus ruas terkait terlebih dahulu.');
        }
        if (DB::table('parking_slots')->where('anchor_node_id', $node)->exists()) {
            return $this->respondError($request, 'Tidak dapat menghapus node yang masih dipakai sebagai anchor slot.');
        }
        if (DB::table('route_sessions')->where('gate_node_id', $node)->orWhere('current_node_id', $node)->exists()) {
            return $this->respondError($request, 'Tidak dapat menghapus node yang masih direferensikan riwayat sesi.');
        }

        DB::table('sensors')->where('node_id', $node)->update(['node_id' => null, 'updated_at' => now()]);
        $deleted = DB::table('parking_nodes')->where('id', $node)->delete();
        abort_unless($deleted > 0, 404);
        $this->invalidateTopologyCache();

        return $this->respondOk($request, 'Simpang/node berhasil dihapus.');
    }

    public function deleteEdge(Request $request, string $edge): RedirectResponse|JsonResponse
    {
        $deleted = DB::table('parking_edges')->where('id', $edge)->delete();
        abort_unless($deleted > 0, 404);
        $this->invalidateTopologyCache();

        return $this->respondOk($request, 'Ruas jalan berhasil dihapus.');
    }

    public function deleteSlot(Request $request, string $slot): RedirectResponse|JsonResponse
    {
        if (DB::table('route_sessions')->where('selected_slot_id', $slot)->whereNull('ended_at')->exists()) {
            return $this->respondError($request, 'Tidak dapat menghapus slot yang sedang dipesan oleh sesi aktif.');
        }

        DB::table('route_sessions')->where('selected_slot_id', $slot)->update(['selected_slot_id' => null]);
        DB::table('sensors')->where('slot_id', $slot)->update(['slot_id' => null, 'updated_at' => now()]);
        $deleted = DB::table('parking_slots')->where('id', $slot)->delete();
        abort_unless($deleted > 0, 404);
        $this->invalidateTopologyCache();

        return $this->respondOk($request, 'Slot parkir berhasil dihapus.');
    }

    public function deleteSensor(Request $request, string $sensor): RedirectResponse|JsonResponse
    {
        DB::table('sensor_state_periods')->where('sensor_id', $sensor)->delete();
        DB::table('sensor_events')->where('sensor_id', $sensor)->delete();
        $deleted = DB::table('sensors')->where('id', $sensor)->delete();
        abort_unless($deleted > 0, 404);

        return $this->respondOk($request, 'Sensor IoT berhasil dihapus.');
    }

    private function respondError(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message], 422);
        }

        return back()->withErrors(['delete' => $message]);
    }

    private function respondOk(Request $request, string $message, array $extra = []): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(array_merge([
                'ok' => true,
                'message' => $message,
                'topology' => ParkingTopologyController::snapshot(),
            ], $extra));
        }

        return back()->with('status', $message);
    }

    private function invalidateTopologyCache(): void
    {
        try {
            $ids = DB::table('topology_revisions')->pluck('id');
            foreach ($ids as $id) {
                Cache::forget('parking:topology:geometry:' . $id);
            }
        } catch (Throwable) {
            // Ignore cache errors if store is temporarily unreachable.
        }
    }
}
