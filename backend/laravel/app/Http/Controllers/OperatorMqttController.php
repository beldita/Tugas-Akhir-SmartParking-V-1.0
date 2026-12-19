<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class OperatorMqttController extends Controller
{
    public static function currentSettings(): array
    {
        $defaults = [
            'mqtt_host' => (string) env('PARKING_MQTT_HOST', 'emqx'),
            'mqtt_port' => (string) env('PARKING_MQTT_INTERNAL_PORT', '1883'),
            'mqtt_public_host' => '127.0.0.1',
            'mqtt_public_port' => (string) env('PARKING_MQTT_PORT', '1884'),
            'mqtt_ws_port' => (string) env('PARKING_MQTT_WS_PORT', '8085'),
            'mqtt_site' => (string) env('PARKING_MQTT_SITE', 'demo'),
            'mqtt_topic_prefix' => 'smart-parking',
            'device_ingest_url' => url('/api/telemetry/sensors'),
        ];

        if (!Schema::hasTable('system_settings')) {
            return $defaults;
        }

        $stored = DB::table('system_settings')->pluck('value', 'key')->all();

        foreach ($defaults as $key => $default) {
            if (array_key_exists($key, $stored) && $stored[$key] !== null && $stored[$key] !== '') {
                $defaults[$key] = (string) $stored[$key];
            }
        }

        return $defaults;
    }

    public function index(): View
    {
        $settings = self::currentSettings();
        $sensors = DB::table('sensors')
            ->leftJoin('parking_nodes', 'sensors.node_id', '=', 'parking_nodes.id')
            ->leftJoin('parking_slots', 'sensors.slot_id', '=', 'parking_slots.id')
            ->orderBy('sensors.type')
            ->orderBy('sensors.code')
            ->get([
                'sensors.code',
                'sensors.type',
                'parking_nodes.code as node_code',
                'parking_slots.code as slot_code',
            ]);

        $slots = DB::table('parking_slots')
            ->orderBy('code')
            ->get(['code', 'slot_type', 'status']);

        $topicPattern = "{$settings['mqtt_topic_prefix']}/{$settings['mqtt_site']}/sensors/+/telemetry";
        $ledTopicPattern = "{$settings['mqtt_topic_prefix']}/{$settings['mqtt_site']}/leds/+/command";

        return view('operator.mqtt', [
            'settings' => $settings,
            'topicPattern' => $topicPattern,
            'ledTopicPattern' => $ledTopicPattern,
            'sensors' => $sensors,
            'slots' => $slots,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mqtt_host' => ['required', 'string', 'max:255'],
            'mqtt_port' => ['required', 'integer', 'between:1,65535'],
            'mqtt_public_host' => ['required', 'string', 'max:255'],
            'mqtt_public_port' => ['required', 'integer', 'between:1,65535'],
            'mqtt_ws_port' => ['required', 'integer', 'between:1,65535'],
            'mqtt_site' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'mqtt_topic_prefix' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_\/-]+$/'],
            'device_ingest_url' => ['required', 'url', 'max:255'],
        ]);

        $now = now();
        foreach ($data as $key => $value) {
            DB::table('system_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => trim((string) $value), 'updated_at' => $now, 'created_at' => $now],
            );
        }

        return back()->with('status', 'Pengaturan broker MQTT dan endpoint device berhasil disimpan.');
    }

    public function testConnection(Request $request): JsonResponse
    {
        $settings = self::currentSettings();
        $host = trim((string) $request->input('mqtt_host', $settings['mqtt_host']));
        $port = (int) $request->input('mqtt_port', $settings['mqtt_port']);

        $start = microtime(true);
        try {
            $errno = 0;
            $errstr = '';
            $sock = @fsockopen($host, $port, $errno, $errstr, 3);
            if (!$sock) {
                return response()->json([
                    'ok' => false,
                    'host' => $host,
                    'port' => $port,
                    'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                    'error' => "Tidak bisa terhubung ke {$host}:{$port} ({$errstr})",
                ], 503);
            }
            fclose($sock);

            return response()->json([
                'ok' => true,
                'host' => $host,
                'port' => $port,
                'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                'message' => "Koneksi TCP ke broker {$host}:{$port} berhasil.",
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'host' => $host,
                'port' => $port,
                'error' => $e->getMessage(),
            ], 503);
        }
    }
}
