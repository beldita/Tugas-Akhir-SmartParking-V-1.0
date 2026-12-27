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
            'vehicle_large_min_length_m' => 10.0,
            'vehicle_max_length_m' => 20.0,
            'vehicle_small_width_m' => 5.0,
            'vehicle_large_width_m' => 5.0,
            'slot_small_length_m' => 10.0,
            'slot_small_width_m' => 5.0,
            'slot_large_length_m' => 20.0,
            'slot_large_width_m' => 5.0,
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
            ['code' => 'SMALL', 'label' => 'Kecil (S)', 'length_m' => 10.0, 'width_m' => 5.0],
            ['code' => 'LARGE', 'label' => 'Besar (L)', 'length_m' => 20.0, 'width_m' => 5.0],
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

        return array_values(array_filter($decoded, fn ($type) => strtoupper($type['code']) !== 'MEDIUM'));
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
        if ($code === 'MEDIUM' || in_array($code, array_column($types, 'code'), true)) {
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

    public function updateSlotType(Request $request, string $code): RedirectResponse
    {
        $code = strtoupper(trim($code));
        $data = $request->validate([
            'label' => ['required', 'string', 'max:50'],
            'length_m' => ['required', 'numeric', 'min:0.5', 'max:30'],
            'width_m' => ['required', 'numeric', 'min:0.5', 'max:15'],
            'apply_to_slots' => ['nullable', 'boolean'],
        ]);

        $types = self::slotTypes();
        $found = false;
        foreach ($types as &$t) {
            if (strtoupper($t['code']) === $code) {
                $t['label'] = trim($data['label']);
                $t['length_m'] = (float) $data['length_m'];
                $t['width_m'] = (float) $data['width_m'];
                $found = true;
                break;
            }
        }
        unset($t);

        if (!$found) {
            return back()->withErrors(['slot_type' => "Jenis slot {$code} tidak ditemukan."]);
        }

        $now = now();
        DB::table('system_settings')->updateOrInsert(
            ['key' => 'slot_types'],
            ['value' => json_encode(array_values($types)), 'updated_at' => $now, 'created_at' => $now],
        );

        // Keep built-in global dimension keys in sync.
        $syncMap = [
            'SMALL' => ['slot_small_length_m', 'slot_small_width_m'],
            'LARGE' => ['slot_large_length_m', 'slot_large_width_m'],
        ];
        if (isset($syncMap[$code])) {
            [$lk, $wk] = $syncMap[$code];
            DB::table('system_settings')->updateOrInsert(['key' => $lk], ['value' => (string) (float) $data['length_m'], 'updated_at' => $now, 'created_at' => $now]);
            DB::table('system_settings')->updateOrInsert(['key' => $wk], ['value' => (string) (float) $data['width_m'], 'updated_at' => $now, 'created_at' => $now]);
        }

        $msg = "Jenis slot {$code} berhasil diperbarui.";
        if ($request->boolean('apply_to_slots') && Schema::hasTable('parking_slots')) {
            $updated = DB::table('parking_slots')
                ->where('slot_type', $code)
                ->update(['length_m' => (float) $data['length_m'], 'width_m' => (float) $data['width_m'], 'updated_at' => $now]);
            $this->clearTopologyCache();
            $msg .= " Dimensi diterapkan ke {$updated} slot aktif.";
        }

        return back()->with('status', $msg);
    }

    public function resetDefaults(): RedirectResponse
    {
        $defaults = [
            'vehicle_min_length_m' => '0.5',
            'vehicle_large_min_length_m' => '10',
            'vehicle_max_length_m' => '20',
            'vehicle_small_width_m' => '5',
            'vehicle_large_width_m' => '5',
            'session_minutes' => '15',
            'queue_retry_seconds' => '5',
        ];
        $slotLengths = ['SMALL' => 10, 'LARGE' => 20];
        $slotWidth = 5;
        $now = now();

        $updatedSlots = DB::transaction(function () use ($defaults, $slotLengths, $slotWidth, $now) {
            $slotTypes = self::slotTypes();
            foreach (self::defaultSlotTypes() as $type) {
                if (!in_array($type['code'], array_column($slotTypes, 'code'), true)) {
                    $slotTypes[] = $type;
                }
            }
            DB::table('parking_slots')->where('slot_type', 'MEDIUM')->update([
                'slot_type' => 'SMALL',
                'vehicle_types' => json_encode(['SMALL'], JSON_THROW_ON_ERROR),
            ]);
            DB::table('system_settings')->whereIn('key', ['slot_medium_length_m', 'slot_medium_width_m'])->delete();

            foreach ($slotTypes as &$type) {
                $code = strtoupper($type['code']);
                if (isset($slotLengths[$code])) {
                    $type['length_m'] = $slotLengths[$code];
                    $type['width_m'] = $slotWidth;
                }
            }
            unset($type);
            $defaults['slot_types'] = json_encode($slotTypes, JSON_THROW_ON_ERROR);

            $updatedSlots = 0;
            foreach ($slotLengths as $code => $length) {
                $key = strtolower($code);
                $defaults["slot_{$key}_length_m"] = (string) $length;
                $defaults["slot_{$key}_width_m"] = (string) $slotWidth;

                $updatedSlots += DB::table('parking_slots')
                    ->where('slot_type', $code)
                    ->update(['length_m' => $length, 'width_m' => $slotWidth, 'updated_at' => $now]);
            }

            foreach ($defaults as $key => $value) {
                DB::table('system_settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => $value, 'updated_at' => $now, 'created_at' => $now],
                );
            }

            return $updatedSlots;
        });

        $this->clearTopologyCache();

        return back()->with('status', "Parameter inti berhasil direset. Dimensi standar diterapkan ke {$updatedSlots} slot SMALL dan LARGE.");
    }

    private function clearTopologyCache(): void
    {
        try {
            foreach (DB::table('topology_revisions')->pluck('id') as $revId) {
                \Illuminate\Support\Facades\Cache::forget('parking:topology:geometry:' . $revId);
            }
        } catch (\Throwable) {
            // Ignore cache errors
        }
    }

    public function deleteSlotType(string $code): RedirectResponse
    {
        $code = strtoupper(trim($code));
        $types = self::slotTypes();
        if (count($types) <= 1) {
            return back()->withErrors(['slot_type' => 'Minimal harus ada 1 jenis slot tersisa di sistem.']);
        }
        $inUseCount = Schema::hasTable('parking_slots') ? DB::table('parking_slots')->where('slot_type', $code)->count() : 0;
        if ($inUseCount > 0) {
            return back()->withErrors(['slot_type' => "Jenis slot {$code} masih dipakai oleh {$inUseCount} slot parkir aktif. Pindahkan atau hapus slot tersebut terlebih dahulu."]);
        }

        $types = array_values(array_filter($types, fn ($t) => strtoupper($t['code']) !== $code));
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
            'slot_large_length_m' => ['nullable', 'numeric', 'min:0.5', 'max:30'],
            'slot_large_width_m' => ['nullable', 'numeric', 'min:0.5', 'max:15'],
            'slot_dims' => ['nullable', 'array'],
            'slot_dims.*.length_m' => ['required_with:slot_dims', 'numeric', 'min:0.5', 'max:30'],
            'slot_dims.*.width_m' => ['required_with:slot_dims', 'numeric', 'min:0.5', 'max:15'],
            'apply_slot_dims' => ['nullable', 'boolean'],
            'session_minutes' => ['required', 'integer', 'between:1,240'],
            'queue_retry_seconds' => ['required', 'integer', 'between:2,60'],
            'manual_sensor_panel' => ['nullable', 'boolean'],
            'maintenance_mode' => ['nullable', 'boolean'],
            'maintenance_message' => ['nullable', 'string', 'max:300'],
        ]);

        $applySlotDims = $request->boolean('apply_slot_dims');
        $slotDimsInput = $data['slot_dims'] ?? [];
        unset($data['apply_slot_dims'], $data['slot_dims']);
        $data['manual_sensor_panel'] = $request->boolean('manual_sensor_panel') ? '1' : '0';
        $data['maintenance_mode'] = $request->boolean('maintenance_mode') ? '1' : '0';

        $current = self::currentSettings();
        $now = now();

        // Sync dynamic slot_dims array into slot_types JSON and legacy built-in keys.
        $slotTypes = self::slotTypes();
        $legacyMap = [
            'SMALL' => ['slot_small_length_m', 'slot_small_width_m'],
            'LARGE' => ['slot_large_length_m', 'slot_large_width_m'],
        ];
        if (!empty($slotDimsInput)) {
            foreach ($slotTypes as &$st) {
                $code = strtoupper($st['code']);
                if (isset($slotDimsInput[$code])) {
                    $st['length_m'] = (float) $slotDimsInput[$code]['length_m'];
                    $st['width_m'] = (float) $slotDimsInput[$code]['width_m'];
                    if (isset($legacyMap[$code])) {
                        [$lk, $wk] = $legacyMap[$code];
                        $data[$lk] = $st['length_m'];
                        $data[$wk] = $st['width_m'];
                    }
                }
            }
            unset($st);
            DB::table('system_settings')->updateOrInsert(
                ['key' => 'slot_types'],
                ['value' => json_encode(array_values($slotTypes)), 'updated_at' => $now, 'created_at' => $now],
            );
        }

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
            foreach ($slotTypes as $st) {
                $code = strtoupper($st['code']);
                if (isset($slotDimsInput[$code])) {
                    $len = (float) $slotDimsInput[$code]['length_m'];
                    $wid = (float) $slotDimsInput[$code]['width_m'];
                } elseif (isset($legacyMap[$code])) {
                    [$lk, $wk] = $legacyMap[$code];
                    $len = isset($data[$lk]) && is_numeric($data[$lk]) ? (float) $data[$lk] : (float) $current[$lk];
                    $wid = isset($data[$wk]) && is_numeric($data[$wk]) ? (float) $data[$wk] : (float) $current[$wk];
                } else {
                    $len = (float) $st['length_m'];
                    $wid = (float) $st['width_m'];
                }

                $updatedSlots += DB::table('parking_slots')
                    ->where('slot_type', $code)
                    ->update(['length_m' => $len, 'width_m' => $wid, 'updated_at' => $now]);
            }

            $this->clearTopologyCache();
        }

        $msg = 'Parameter global sistem berhasil diperbarui dan langsung berlaku.';
        if ($applySlotDims) {
            $msg .= " Standar dimensi diterapkan massal ke {$updatedSlots} slot.";
        }

        return back()->with('status', $msg);
    }
}
