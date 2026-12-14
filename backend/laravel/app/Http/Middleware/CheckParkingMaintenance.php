<?php

namespace App\Http\Middleware;

use App\Http\Controllers\OperatorSettingsController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckParkingMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        // Always allow operator panel, login, system health/checks, and telemetry ingest
        if (
            $request->is('operator', 'operator/*')
            || $request->is('api/system/*', 'api/telemetry/*', 'api/copilot/*')
            || $request->is('build/*', 'up')
        ) {
            return $next($request);
        }

        $settings = OperatorSettingsController::currentSettings();
        if (empty($settings['maintenance_mode'])) {
            return $next($request);
        }

        $message = (string) ($settings['maintenance_message'] ?? 'Sistem parkir sedang dalam pemeliharaan berkala. Silakan coba beberapa saat lagi.');

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'maintenance' => true,
                'message' => $message,
            ], 503);
        }

        return response()->view('errors.maintenance', [
            'maintenanceMessage' => $message,
        ], 503);
    }
}
