<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class LedIndicatorController extends Controller
{
    private const OVERRIDE_KEY = 'led_slot_overrides';

    public function index(): JsonResponse
    {
        $slots = $this->buildLedStates();
        $map = [];
        $summary = ['total' => count($slots), 'green' => 0, 'amber' => 0, 'red' => 0, 'off' => 0];

        foreach ($slots as $led) {
            $map[$led['slot_code']] = $led['led_color'];
            $k = strtolower($led['led_color']);
            if (isset($summary[$k])) {
                $summary[$k]++;
            }
        }

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'summary' => $summary,
            'leds' => $slots,
            'map' => $map,
        ]);
    }

    public function show(string $code): JsonResponse
    {
        $code = strtoupper(trim($code));
        $slot = collect($this->buildLedStates())->firstWhere('slot_code', $code);
        abort_unless($slot, 404, "Slot {$code} tidak ditemukan.");

        return response()->json($slot);
    }

    public function command(Request $request, string $code): JsonResponse
    {
        $code = strtoupper(trim($code));
        $exists = DB::table('parking_slots')->where('code', $code)->exists();
        abort_unless($exists, 404, "Slot {$code} tidak ditemukan.");

        $data = $request->validate([
            'color' => ['required', 'string', Rule::in(['AUTO', 'GREEN', 'AMBER', 'RED', 'OFF'])],
            'blink' => ['sometimes', 'boolean'],
        ]);

        $overrides = $this->loadOverrides();
        $color = strtoupper($data['color']);

        if ($color === 'AUTO') {
            unset($overrides[$code]);
        } else {
            $overrides[$code] = [
                'color' => $color,
                'blink' => (bool) ($data['blink'] ?? false),
                'updated_at' => now()->toIso8601String(),
            ];
        }

        if (Schema::hasTable('system_settings')) {
            DB::table('system_settings')->updateOrInsert(
                ['key' => self::OVERRIDE_KEY],
                ['value' => json_encode($overrides), 'updated_at' => now(), 'created_at' => now()],
            );
        }

        $updated = collect($this->buildLedStates())->firstWhere('slot_code', $code);
        $mqttResult = $this->publishLedToMqtt($updated);
        $pushResult = $this->pushLedToDevice($updated);

        return response()->json([
            'ok' => true,
            'slot' => $updated,
            'mqtt_result' => $mqttResult,
            'push_result' => $pushResult,
        ]);
    }

    private function publishLedToMqtt(?array $led): array
    {
        if (!$led) {
            return ['sent' => false, 'reason' => 'no_slot'];
        }
        $cfg = \App\Http\Controllers\OperatorSensorHealthController::ledPushConfig();
        if (!$cfg['mqtt_enabled']) {
            return ['sent' => false, 'reason' => 'disabled'];
        }

        $topic = (string) ($led['mqtt_topic'] ?? '');
        if ($topic === '') {
            return ['sent' => false, 'reason' => 'no_topic'];
        }

        $payload = json_encode([
            'slot_code' => $led['slot_code'],
            'led_color' => $led['led_color'],
            'led_on' => $led['led_on'],
            'blink' => $led['blink'],
            'mode' => $led['mode'],
            'status' => $led['status'],
            'updated_at' => now()->toIso8601String(),
        ]);

        return \App\Services\MqttPublisher::publish($topic, (string) $payload, (bool) $cfg['mqtt_retain'], (int) $cfg['timeout_s']);
    }

    private function pushLedToDevice(?array $led): array
    {
        if (!$led) {
            return ['sent' => false, 'reason' => 'no_slot'];
        }
        $cfg = \App\Http\Controllers\OperatorSensorHealthController::ledPushConfig();
        if (!$cfg['enabled']) {
            return ['sent' => false, 'reason' => 'disabled'];
        }
        $url = $led['push_url'] ?? null;
        if (!$url) {
            return ['sent' => false, 'reason' => 'no_url'];
        }

        try {
            $resp = Http::timeout($cfg['timeout_s'])
                ->acceptJson()
                ->send($cfg['method'], $url, ['json' => $led]);

            return [
                'sent' => true,
                'ok' => $resp->successful(),
                'status' => $resp->status(),
                'url' => $url,
            ];
        } catch (\Throwable $e) {
            return [
                'sent' => true,
                'ok' => false,
                'status' => null,
                'url' => $url,
                'error' => $e->getMessage(),
            ];
        }
    }

    private function buildLedStates(): array
    {
        $topology = ParkingTopologyController::snapshot();
        $nodesByCode = collect($topology['nodes'] ?? [])->keyBy('code');
        $overrides = $this->loadOverrides();
        $pushCfg = \App\Http\Controllers\OperatorSensorHealthController::ledPushConfig();

        return collect($topology['slots'] ?? [])
            ->map(function (array $slot) use ($nodesByCode, $overrides, $pushCfg) {
                $code = $slot['code'];
                $own = $nodesByCode->get($code);
                $refNode = ($own && ($own['type'] ?? '') === 'SLOT')
                    ? $own
                    : $nodesByCode->get($slot['anchor_node_code'] ?? null);

                $status = strtoupper((string) ($slot['status'] ?? 'AVAILABLE'));
                $autoColor = match ($status) {
                    'OCCUPIED' => 'RED',
                    'RESERVED' => 'AMBER',
                    default => 'GREEN',
                };

                $override = $overrides[$code] ?? null;
                $color = $override['color'] ?? $autoColor;

                return [
                    'slot_code' => $code,
                    'floor_code' => $refNode['floor_code'] ?? null,
                    'status' => $status,
                    'occupied' => $status === 'OCCUPIED',
                    'reserved' => $status === 'RESERVED',
                    'led_color' => $color,
                    'led_on' => $color !== 'OFF',
                    'blink' => (bool) ($override['blink'] ?? false),
                    'mode' => $override ? 'MANUAL' : 'AUTO',
                    'mqtt_topic' => $this->ledTopicFor($code),
                    'push_url' => $this->resolvePushUrl($code, $pushCfg),
                ];
            })
            ->values()
            ->all();
    }

    private function resolvePushUrl(string $code, array $cfg): ?string
    {
        $custom = $cfg['slot_endpoints'][$code] ?? null;
        if (!empty($custom)) {
            return (string) $custom;
        }
        if (!empty($cfg['url'])) {
            return str_replace(['{slot}', '{SLOT}'], $code, (string) $cfg['url']);
        }

        return null;
    }

    private function loadOverrides(): array
    {
        if (!Schema::hasTable('system_settings')) {
            return [];
        }
        $raw = DB::table('system_settings')->where('key', self::OVERRIDE_KEY)->value('value');
        $decoded = $raw ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    private function ledTopicFor(string $code): string
    {
        $settings = \App\Http\Controllers\OperatorMqttController::currentSettings();
        $prefix = trim($settings['mqtt_topic_prefix'], '/');
        $site = trim($settings['mqtt_site'], '/');

        return "{$prefix}/{$site}/leds/{$code}/command";
    }
}
