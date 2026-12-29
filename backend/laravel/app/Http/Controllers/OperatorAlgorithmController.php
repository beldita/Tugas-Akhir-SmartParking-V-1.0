<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class OperatorAlgorithmController extends Controller
{
    public static function defaultParams(): array
    {
        return [
            'astar_heuristic_metric' => 'manhattan',
            'astar_heuristic_weight' => 1.0,
            'astar_access_cost_weight' => 1.0,
            'astar_fit_penalty_weight' => 1.0,
            'astar_reservation_penalty' => 1000.0,
            'astar_graph_heuristic_mode' => 'auto',
            'dijkstra_edge_multiplier' => 1.0,
        ];
    }

    public static function currentParams(): array
    {
        $defaults = self::defaultParams();

        if (!Schema::hasTable('system_settings')) {
            return $defaults;
        }

        $stored = DB::table('system_settings')
            ->whereIn('key', array_keys($defaults))
            ->pluck('value', 'key')
            ->all();

        if (isset($stored['astar_heuristic_metric']) && in_array($stored['astar_heuristic_metric'], ['manhattan', 'euclidean', 'zero'], true)) {
            $defaults['astar_heuristic_metric'] = $stored['astar_heuristic_metric'];
        }
        if (isset($stored['astar_graph_heuristic_mode']) && in_array($stored['astar_graph_heuristic_mode'], ['auto', 'euclidean', 'zero'], true)) {
            $defaults['astar_graph_heuristic_mode'] = $stored['astar_graph_heuristic_mode'];
        }

        foreach ([
            'astar_heuristic_weight',
            'astar_access_cost_weight',
            'astar_fit_penalty_weight',
            'astar_reservation_penalty',
            'dijkstra_edge_multiplier',
        ] as $numericKey) {
            if (isset($stored[$numericKey]) && is_numeric($stored[$numericKey])) {
                $defaults[$numericKey] = (float) $stored[$numericKey];
            }
        }

        return $defaults;
    }

    public function index(): View
    {
        $edges = DB::table('parking_edges')
            ->join('parking_nodes as from_n', 'parking_edges.from_node_id', '=', 'from_n.id')
            ->join('parking_nodes as to_n', 'parking_edges.to_node_id', '=', 'to_n.id')
            ->join('parking_floors as from_f', 'from_n.floor_id', '=', 'from_f.id')
            ->join('parking_floors as to_f', 'to_n.floor_id', '=', 'to_f.id')
            ->orderBy('from_f.level')
            ->orderBy('parking_edges.code')
            ->get([
                'parking_edges.id',
                'parking_edges.code',
                'parking_edges.distance_m',
                'parking_edges.is_active',
                'from_n.code as from_code',
                'from_n.type as from_type',
                'to_n.code as to_code',
                'to_n.type as to_type',
                'from_f.code as from_floor',
                'to_f.code as to_floor',
            ]);

        $nodes = DB::table('parking_nodes')
            ->join('parking_floors', 'parking_nodes.floor_id', '=', 'parking_floors.id')
            ->orderBy('parking_floors.level')
            ->orderBy('parking_nodes.type')
            ->orderBy('parking_nodes.code')
            ->get([
                'parking_nodes.id',
                'parking_nodes.code',
                'parking_nodes.type',
                'parking_nodes.x',
                'parking_nodes.y',
                'parking_floors.code as floor_code',
                'parking_floors.name as floor_name',
            ]);

        return view('operator.algorithm', [
            'params' => self::currentParams(),
            'defaults' => self::defaultParams(),
            'edges' => $edges,
            'nodes' => $nodes,
        ]);
    }

    public function updateParams(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'astar_heuristic_metric' => ['required', 'string', Rule::in(['manhattan', 'euclidean', 'zero'])],
            'astar_heuristic_weight' => ['required', 'numeric', 'min:0', 'max:10'],
            'astar_access_cost_weight' => ['required', 'numeric', 'min:0', 'max:10'],
            'astar_fit_penalty_weight' => ['required', 'numeric', 'min:0', 'max:10'],
            'astar_reservation_penalty' => ['required', 'numeric', 'min:0', 'max:100000'],
            'astar_graph_heuristic_mode' => ['required', 'string', Rule::in(['auto', 'euclidean', 'zero'])],
            'dijkstra_edge_multiplier' => ['required', 'numeric', 'gt:0', 'max:10'],
        ]);

        $now = now();
        foreach ($data as $key => $value) {
            DB::table('system_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => (string) $value, 'updated_at' => $now, 'created_at' => $now],
            );
        }

        return back()->with('status', 'Parameter algoritma A* & Dijkstra berhasil disimpan dan langsung aktif.');
    }

    public function resetParams(): RedirectResponse
    {
        $now = now();
        foreach (self::defaultParams() as $key => $value) {
            DB::table('system_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => (string) $value, 'updated_at' => $now, 'created_at' => $now],
            );
        }

        return back()->with('status', 'Parameter algoritma A* & Dijkstra berhasil dikembalikan ke nilai default.');
    }

    public function updateEdgesBulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'edges' => ['required', 'array', 'min:1'],
            'edges.*.distance_m' => ['required', 'numeric', 'gt:0', 'max:10000'],
            'edges.*.is_active' => ['nullable'],
        ]);

        $now = now();
        $updated = 0;

        DB::transaction(function () use ($data, $now, &$updated) {
            foreach ($data['edges'] as $edgeId => $row) {
                $affected = DB::table('parking_edges')
                    ->where('id', $edgeId)
                    ->update([
                        'distance_m' => (float) $row['distance_m'],
                        'is_active' => !empty($row['is_active']),
                        'updated_at' => $now,
                    ]);
                $updated += $affected;
            }
        });

        $this->clearTopologyCache();

        return back()
            ->with('status', "Bobot jarak Dijkstra pada {$updated} ruas berhasil diperbarui.")
            ->with('algo_tab', 'edges');
    }

    public function updateNodesBulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nodes' => ['required', 'array', 'min:1'],
            'nodes.*.x' => ['required', 'numeric', 'between:-10000,10000'],
            'nodes.*.y' => ['required', 'numeric', 'between:-10000,10000'],
        ]);

        $now = now();
        $updated = 0;

        DB::transaction(function () use ($data, $now, &$updated) {
            foreach ($data['nodes'] as $nodeId => $row) {
                $affected = DB::table('parking_nodes')
                    ->where('id', $nodeId)
                    ->update([
                        'x' => (float) $row['x'],
                        'y' => (float) $row['y'],
                        'updated_at' => $now,
                    ]);
                $updated += $affected;
            }
        });

        $this->clearTopologyCache();

        return back()
            ->with('status', "Koordinat heuristik A* pada {$updated} titik (node) berhasil diperbarui.")
            ->with('algo_tab', 'nodes');
    }

    private function clearTopologyCache(): void
    {
        try {
            foreach (DB::table('topology_revisions')->pluck('id') as $revId) {
                Cache::forget('parking:topology:geometry:'.$revId);
            }
        } catch (\Throwable) {
            // Ignore cache errors
        }
    }
}
