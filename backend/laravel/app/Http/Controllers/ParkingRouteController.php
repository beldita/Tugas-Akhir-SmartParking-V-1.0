<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\ParkingTopologyController;
use App\Services\ParkingRoutePlanner;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ParkingRouteController extends Controller
{
    public function navigate(Request $request): View
    {
        $topology = ParkingTopologyController::snapshot();
        $gates = collect($topology['nodes'])
            ->where('type', 'ENTRY')
            ->values()
            ->all();

        $requestedGate = (string) $request->query('gate', '');
        $defaultGate = collect($gates)->firstWhere('code', $requestedGate)['code']
            ?? ($gates[0]['code'] ?? '');

        $global = OperatorSettingsController::currentSettings();

        return view('parking.navigate', [
            'topology' => $topology,
            'gates' => $gates,
            'defaultGate' => $defaultGate,
            'sessionMinutes' => (int) $global['session_minutes'],
            'manualSensorEnabled' => (bool) $global['manual_sensor_panel'],
        ]);
    }

    public function show(): View
    {
        return view('parking.route-preview');
    }

    public function plan(Request $request, ParkingRoutePlanner $planner): View
    {
        $input = $request->validate(['length_m' => ['required', 'numeric', 'gt:0']]);
        $length = (float) $input['length_m'];
        $origin = DB::table('parking_nodes')->where('code', 'L1-ENTRY')->value('id')
            ?? DB::table('parking_nodes')->where('code', 'ENTRY')->value('id')
            ?? DB::table('parking_nodes')->where('type', 'ENTRY')->value('id');

        if (!$origin) {
            return view('parking.route-preview', [
                'length' => $length,
                'message' => 'Denah parkir belum tersedia.',
            ]);
        }

        try {
            $result = $planner->planForLength($origin, $length);
        } catch (InvalidArgumentException $error) {
            return view('parking.route-preview', ['length' => $length, 'message' => $error->getMessage()]);
        } catch (RuntimeException | RequestException $error) {
            report($error);

            return view('parking.route-preview', [
                'length' => $length,
                'message' => 'Layanan rute sedang tidak tersedia. Silakan coba lagi.',
            ]);
        }

        if ($result['status'] === 'NO_ROUTE') {
            return view('parking.route-preview', [
                'length' => $length,
                'message' => 'Belum ada slot yang cocok dan dapat dijangkau.',
            ]);
        }

        $nodes = DB::table('parking_nodes')
            ->join('parking_floors', 'parking_floors.id', '=', 'parking_nodes.floor_id')
            ->whereIn('parking_nodes.id', $result['route']['nodes'])
            ->get(['parking_nodes.id', 'parking_nodes.code', 'parking_floors.name as floor'])
            ->keyBy('id');
        $steps = collect($result['route']['nodes'])->map(fn (string $id) => $nodes->get($id))->filter();
        $destination = DB::table('parking_slots')->where('id', $result['selected_slot_id'])->value('code');

        return view('parking.route-preview', [
            'length' => $length,
            'destination' => $destination,
            'distance' => $result['route']['total_cost_m'],
            'steps' => $steps,
        ]);
    }
}
