<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OperatorSettingsController extends Controller
{
    public static function currentSettings(): array
    {
        $defaults = [
            'vehicle_min_length_m' => 0.5,
            'vehicle_large_min_length_m' => 5.0,
            'vehicle_max_length_m' => 20.0,
            'vehicle_small_width_m' => 2.0,
            'vehicle_large_width_m' => 3.0,
            'slot_small_length_m' => 4.5,
            'slot_small_width_m' => 2.5,
            'slot_medium_length_m' => 4.8,
            'slot_medium_width_m' => 2.8,
            'slot_large_length_m' => 5.5,
            'slot_large_width_m' => 3.0,
            'session_minutes' => (int) config('parking.session_minutes', 15),
            'queue_retry_seconds' => 5,
            'manual_sensor_panel' => (bool) config('parking.manual_sensor_panel', false),
            'maintenance_mode' => false,
            'maintenance_message' => 'Sistem parkir sedang dalam pemeliharaan berkala. Silakan coba beberapa saat lagi.',
        ];

        if (!Schema::hasTable('system_settings')) {
            return $defaults;
        }

        $stored = DB::table('system_settings')
            ->whereIn('key', array_keys($defaults))
            ->pluck('value', 'key')
            ->all();

        foreach ([
            'vehicle_min_length_m', 'vehicle_large_min_length_m', 'vehicle_max_length_m',
            'vehicle_small_width_m', 'vehicle_large_width_m',
            'slot_small_length_m', 'slot_small_width_m',
            'slot_medium_length_m', 'slot_medium_width_m',
            'slot_large_length_m', 'slot_large_width_m',
        ] as $k) {
            if (isset($stored[$k]) && is_numeric($stored[$k])) {
                $defaults[$k] = (float) $stored[$k];
            }
        }
        foreach (['session_minutes', 'queue_retry_seconds'] as $k) {
            if (isset($stored[$k]) && is_numeric($stored[$k])) {
                $defaults[$k] = max(1, (int) $stored[$k]);
            }
        }
        if (array_key_exists('manual_sensor_panel', $stored) && $stored['manual_sensor_panel'] !== null) {
            $defaults['manual_sensor_panel'] = filter_var($stored['manual_sensor_panel'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('maintenance_mode', $stored) && $stored['maintenance_mode'] !== null) {
            $defaults['maintenance_mode'] = filter_var($stored['maintenance_mode'], FILTER_VALIDATE_BOOLEAN);
        }
        if (!empty($stored['maintenance_message'])) {
            $defaults['maintenance_message'] = (string) $stored['maintenance_message'];
        }

        return $defaults;
    }

    public static function defaultSlotTypes(): array
    {
        return [
            ['code' => 'SMALL', 'label' => 'Kecil (S)', 'length_m' => 4.5, 'width_m' => 2.5],
            ['code' => 'MEDIUM', 'label' => 'Sedang (M)', 'length_m' => 4.8, 'width_m' => 2.8],
            ['code' => 'LARGE', 'label' => 'Besar (L)', 'length_m' => 5.5, 'width_m' => 3.0],
        ];
    }

    public static function slotTypes(): array
    {
        if (!Schema::hasTable('system_settings')) {
            return self::defaultSlotTypes();
        }
        $raw = DB::table('system_settings')->where('key', 'slot_types')->value('value');
        $decoded = $raw ? json_decode($raw, true) : null;
        if (!is_array($decoded) || empty($decoded)) {
            return self::defaultSlotTypes();
        }

        return array_values($decoded);
    }

    public static function slotTypeCodes(): array
    {
        return array_column(self::slotTypes(), 'code');
    }

    public function index(): View
    {
        return view('operator.settings', [
            'settings' => self::currentSettings(),
            'slotTypes' => self::slotTypes(),
        ]);
    }

    public function storeSlotType(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'regex:/^[A-Za-z0-9_-]+$/'],
            'label' => ['required', 'string', 'max:50'],
            'length_m' => ['required', 'numeric', 'min:0.5', 'max:30'],
            'width_m' => ['required', 'numeric', 'min:0.5', 'max:15'],
        ]);

        $code = strtoupper(trim($data['code']));
        $types = self::slotTypes();
        if (in_array($code, array_column($types, 'code'), true)) {
            return back()->withErrors(['code' => "Jenis slot {$code} sudah ada."]);
        }

        $types[] = [
            'code' => $code,
            'label' => trim($data['label']),
            'length_m' => (float) $data['length_m'],
            'width_m' => (float) $data['width_m'],
        ];

        $now = now();
        DB::table('system_settings')->updateOrInsert(
            ['key' => 'slot_types'],
            ['value' => json_encode($types), 'updated_at' => $now, 'created_at' => $now],
        );

        return back()->with('status', "Jenis slot baru {$code} berhasil ditambahkan.");
    }

    public function deleteSlotType(string $code): RedirectResponse
    {
        $code = strtoupper(trim($code));
        if (in_array($code, ['SMALL', 'MEDIUM', 'LARGE'], true)) {
            return back()->withErrors(['slot_type' => 'Jenis bawaan SMALL, MEDIUM, dan LARGE tidak dapat dihapus.']);
        }
        $inUse = Schema::hasTable('parking_slots') && DB::table('parking_slots')->where('slot_type', $code)->exists();
        if ($inUse) {
            return back()->withErrors(['slot_type' => "Jenis slot {$code} masih dipakai oleh slot aktif."]);
        }

        $types = array_values(array_filter(self::slotTypes(), fn ($t) => $t['code'] !== $code));
        DB::table('system_settings')->updateOrInsert(
            ['key' => 'slot_types'],
            ['value' => json_encode($types), 'updated_at' => now(), 'created_at' => now()],
        );

        return back()->with('status', "Jenis slot {$code} berhasil dihapus.");
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'vehicle_min_length_m' => ['required', 'numeric', 'min:0.1', 'max:50'],
            'vehicle_large_min_length_m' => ['required', 'numeric', 'gt:vehicle_min_length_m', 'max:100'],
            'vehicle_max_length_m' => ['required', 'numeric', 'gt:vehicle_large_min_length_m', 'max:200'],
            'vehicle_small_width_m' => ['required', 'numeric', 'min:0.5', 'max:10'],
            'vehicle_large_width_m' => ['required', 'numeric', 'min:0.5', 'max:10'],
            'slot_small_length_m' => ['nullable', 'numeric', 'min:0.5', 'max:30'],
            'slot_small_width_m' => ['nullable', 'numeric', 'min:0.5', 'max:15'],
            'slot_medium_length_m' => ['nullable', 'numeric', 'min:0.5', 'max:30'],
            'slot_medium_width_m' => ['nullable', 'numeric', 'min:0.5', 'max:15'],
            'slot_large_length_m' => ['nullable', 'numeric', 'min:0.5', 'max:30'],
            'slot_large_width_m' => ['nullable', 'numeric', 'min:0.5', 'max:15'],
            'apply_slot_dims' => ['nullable', 'boolean'],
            'session_minutes' => ['required', 'integer', 'between:1,240'],
            'queue_retry_seconds' => ['required', 'integer', 'between:2,60'],
            'manual_sensor_panel' => ['nullable', 'boolean'],
            'maintenance_mode' => ['nullable', 'boolean'],
            'maintenance_message' => ['nullable', 'string', 'max:300'],
        ]);

        $applySlotDims = $request->boolean('apply_slot_dims');
        unset($data['apply_slot_dims']);
        $data['manual_sensor_panel'] = $request->boolean('manual_sensor_panel') ? '1' : '0';
        $data['maintenance_mode'] = $request->boolean('maintenance_mode') ? '1' : '0';

        $current = self::currentSettings();
        $now = now();
        foreach ($data as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            DB::table('system_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => (string) $value, 'updated_at' => $now, 'created_at' => $now],
            );
        }

        $updatedSlots = 0;
        if ($applySlotDims) {
            $classMap = [
                'SMALL' => ['slot_small_length_m', 'slot_small_width_m'],
                'MEDIUM' => ['slot_medium_length_m', 'slot_medium_width_m'],
                'LARGE' => ['slot_large_length_m', 'slot_large_width_m'],
            ];
            foreach ($classMap as $slotType => [$lenKey, $widKey]) {
                $len = isset($data[$lenKey]) && is_numeric($data[$lenKey]) ? (float) $data[$lenKey] : (float) $current[$lenKey];
                $wid = isset($data[$widKey]) && is_numeric($data[$widKey]) ? (float) $data[$widKey] : (float) $current[$widKey];
                $updatedSlots += DB::table('parking_slots')
                    ->where('slot_type', $slotType)
                    ->update(['length_m' => $len, 'width_m' => $wid, 'updated_at' => $now]);
            }

            try {
                foreach (DB::table('topology_revisions')->pluck('id') as $revId) {
                    \Illuminate\Support\Facades\Cache::forget('parking:topology:geometry:' . $revId);
                }
            } catch (\Throwable) {
                // Ignore cache errors
            }
        }

        $msg = 'Parameter global sistem berhasil diperbarui dan langsung berlaku.';
        if ($applySlotDims) {
            $msg .= " Standar dimensi diterapkan massal ke {$updatedSlots} slot.";
        }

        return back()->with('status', $msg);
    }
}
