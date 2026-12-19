@extends('layouts.operator')

@section('title', 'Parameter Global — Operator Smart Parking IoT')
@section('page_title', 'Parameter Global Sistem')

@section('breadcrumb')
    <a href="{{ route('operator.dashboard') }}" class="font-medium text-[#5664d2] hover:underline">Dashboard</a>
    <span class="mx-1.5">/</span>
    <span>Parameter Global</span>
@endsection

@section('content')
    <div class="space-y-5" data-settings-tabs>
        {{-- Clean Tab Switcher matching /operator/topology UX --}}
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-white p-3.5 shadow-[0_2px_4px_rgba(0,0,0,0.05)] sm:px-5">
            <div class="flex flex-wrap items-center gap-2 overflow-x-auto pb-1 sm:pb-0">
                <button type="button" data-s-tab="general"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-[#5664d2] px-3.5 py-2 text-xs font-bold text-white shadow-sm shadow-[#5664d2]/25 whitespace-nowrap">
                    Umum &amp; Aturan
                </button>
                <button type="button" data-s-tab="slot-types"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-xs font-bold text-[#505d69] ring-1 ring-[#eff2f7] hover:bg-[#f8f9fa] whitespace-nowrap">
                    Jenis Slot ({{ count($slotTypes) }})
                </button>
            </div>
            <a href="{{ route('operator.dashboard') }}"
               class="inline-flex items-center gap-1.5 rounded-lg border border-[#eff2f7] bg-[#f8f9fa] px-3.5 py-2 text-xs font-semibold text-[#505d69] hover:bg-[#eff2f7] whitespace-nowrap">
                ← Dashboard
            </a>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-[#1cbb8c]/30 bg-[#1cbb8c]/10 px-4 py-3 text-sm font-medium text-[#0f7a5a]" role="status">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-[#ff3d60]/30 bg-[#ff3d60]/10 px-4 py-3 text-sm text-[#a61c36]" role="alert">
                <p class="font-semibold">Periksa kembali nilai parameter:</p>
                <ul class="mt-1 list-disc pl-5 text-xs space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- TAB 1: UMUM & ATURAN --}}
        <div data-s-panel="general" class="space-y-5">
        {{-- Live Rule Preview --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="rounded-xl border border-[#1cbb8c]/30 bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <span class="inline-flex rounded-full bg-[#1cbb8c]/15 px-2.5 py-0.5 text-[11px] font-bold text-[#0f7a5a]">Kelas SMALL</span>
                <h2 class="mt-2 text-2xl font-extrabold text-[#343a40] tabular-nums">
                    {{ $settings['vehicle_min_length_m'] }} – &lt; {{ $settings['vehicle_large_min_length_m'] }} m
                </h2>
                <p class="mt-1 text-xs text-[#74788d]">Asumsi lebar kendaraan: <strong class="text-[#343a40]">{{ $settings['vehicle_small_width_m'] }} m</strong></p>
            </div>
            <div class="rounded-xl border border-[#5664d2]/30 bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <span class="inline-flex rounded-full bg-[#5664d2]/15 px-2.5 py-0.5 text-[11px] font-bold text-[#5664d2]">Kelas LARGE</span>
                <h2 class="mt-2 text-2xl font-extrabold text-[#343a40] tabular-nums">
                    ≥ {{ $settings['vehicle_large_min_length_m'] }} – {{ $settings['vehicle_max_length_m'] }} m
                </h2>
                <p class="mt-1 text-xs text-[#74788d]">Asumsi lebar kendaraan: <strong class="text-[#343a40]">{{ $settings['vehicle_large_width_m'] }} m</strong></p>
            </div>
        </div>

        <form method="POST" action="{{ route('operator.settings.update') }}" class="space-y-5">
            @csrf
            @method('PUT')

            <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <div class="mb-4 border-b border-[#eff2f7] pb-3">
                    <h2 class="text-[15px] font-bold text-[#343a40]">1. Ambang Klasifikasi Ukuran Kendaraan</h2>
                    <p class="text-xs text-[#74788d]">Mengatur aturan pengelompokan panjang mobil dari sensor ultrasonik gerbang (<code>US-ENTRY</code>) sebelum dikirim ke A* &amp; Dijkstra.</p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label class="block text-xs font-semibold text-[#505d69]">Panjang Minimum Valid (m)</label>
                        <input type="number" step="0.1" min="0.1" max="50" name="vehicle_min_length_m"
                               value="{{ old('vehicle_min_length_m', $settings['vehicle_min_length_m']) }}" required
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#505d69]">Batas Bawah Kelas LARGE (m)</label>
                        <input type="number" step="0.1" min="0.5" max="100" name="vehicle_large_min_length_m"
                               value="{{ old('vehicle_large_min_length_m', $settings['vehicle_large_min_length_m']) }}" required
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                        <p class="mt-1 text-[10.5px] text-[#74788d]">Contoh: isi <code>10</code> jika SMALL = 0–10m &amp; LARGE ≥ 10m.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#505d69]">Panjang Maksimum Valid (m)</label>
                        <input type="number" step="0.1" min="1" max="200" name="vehicle_max_length_m"
                               value="{{ old('vehicle_max_length_m', $settings['vehicle_max_length_m']) }}" required
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#505d69]">Asumsi Lebar SMALL (m)</label>
                        <input type="number" step="0.1" min="0.5" max="10" name="vehicle_small_width_m"
                               value="{{ old('vehicle_small_width_m', $settings['vehicle_small_width_m']) }}" required
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#505d69]">Asumsi Lebar LARGE (m)</label>
                        <input type="number" step="0.1" min="0.5" max="10" name="vehicle_large_width_m"
                               value="{{ old('vehicle_large_width_m', $settings['vehicle_large_width_m']) }}" required
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                    </div>
                </div>
            </section>

            <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-[#eff2f7] pb-3">
                    <div>
                        <h2 class="text-[15px] font-bold text-[#343a40]">2. Standar Dimensi Slot Parkir per Kelas (Massal)</h2>
                        <p class="text-xs text-[#74788d]">Daftar kelas di bawah otomatis sinkron dengan <strong>Jenis Slot Dinamis</strong>. Ubah ukuran massal, tambah kelas baru, atau hapus kelas kustom.</p>
                    </div>
                    <button type="button" data-jump-slot-types
                            class="inline-flex items-center gap-1 rounded-lg bg-[#1cbb8c] px-3 py-1.5 text-[11px] font-bold text-white hover:bg-[#17a37a]">
                        + Tambah Kelas
                    </button>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($slotTypes as $st)
                        @php
                            $stCode = strtoupper($st['code']);
                            $isBuiltIn = in_array($stCode, ['SMALL', 'MEDIUM', 'LARGE'], true);
                            $badgeClass = match ($stCode) {
                                'SMALL' => 'bg-slate-200 text-slate-700',
                                'MEDIUM' => 'bg-[#1cbb8c]/15 text-[#0f7a5a]',
                                'LARGE' => 'bg-[#5664d2]/15 text-[#5664d2]',
                                default => 'bg-amber-100 text-amber-800',
                            };
                        @endphp
                        <div class="rounded-xl border border-[#eff2f7] bg-[#f8f9fa] p-4 space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $badgeClass }}">
                                    {{ $stCode }} · {{ $st['label'] }}
                                </span>
                                <button type="submit" form="delete-slot-type-{{ $stCode }}"
                                        onclick="return confirm('Hapus kelas slot {{ $stCode }}?');"
                                        class="rounded-md border border-red-200 bg-red-50 px-2 py-0.5 text-[10px] font-bold text-red-700 hover:bg-red-100">
                                    Hapus
                                </button>
                            </div>
                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-[11px] font-semibold text-[#505d69]">Panjang (m)</label>
                                    <input type="number" step="0.1" min="0.5" max="30"
                                           name="slot_dims[{{ $stCode }}][length_m]"
                                           value="{{ old("slot_dims.$stCode.length_m", $st['length_m']) }}" required
                                           class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-[#505d69]">Lebar (m)</label>
                                    <input type="number" step="0.1" min="0.5" max="15"
                                           name="slot_dims[{{ $stCode }}][width_m]"
                                           value="{{ old("slot_dims.$stCode.width_m", $st['width_m']) }}" required
                                           class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <label class="mt-4 inline-flex cursor-pointer items-center gap-2.5 rounded-lg border border-[#5664d2]/30 bg-[#5664d2]/[0.05] px-3.5 py-2.5 text-xs font-semibold text-[#343a40]">
                    <input type="checkbox" name="apply_slot_dims" value="1" class="rounded border-[#ced4da] text-[#5664d2]">
                    <span>Terapkan massal ke seluruh slot aktif yang ada saat menekan Simpan</span>
                </label>
            </section>

            <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <div class="mb-4 border-b border-[#eff2f7] pb-3">
                    <h2 class="text-[15px] font-bold text-[#343a40]">3. Sesi Parkir &amp; Operasional</h2>
                    <p class="text-xs text-[#74788d]">Berlaku instan tanpa perlu restart container atau mengubah file <code>.env</code>.</p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label class="block text-xs font-semibold text-[#505d69]">Masa Aktif Sesi Pengemudi (menit)</label>
                        <input type="number" min="1" max="240" name="session_minutes"
                               value="{{ old('session_minutes', $settings['session_minutes']) }}" required
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#505d69]">Jeda Coba Ulang Antrean Gerbang (detik)</label>
                        <input type="number" min="2" max="60" name="queue_retry_seconds"
                               value="{{ old('queue_retry_seconds', $settings['queue_retry_seconds']) }}" required
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                    </div>
                    <div class="flex items-end pb-1.5">
                        <label class="inline-flex cursor-pointer items-center gap-2.5 rounded-lg border border-[#eff2f7] bg-[#f8f9fa] px-3.5 py-2.5 text-xs font-semibold text-[#343a40]">
                            <input type="checkbox" name="manual_sensor_panel" value="1" @checked(old('manual_sensor_panel', $settings['manual_sensor_panel'])) class="rounded border-[#ced4da] text-[#5664d2]">
                            <span>Aktifkan Panel Uji Sensor Manual di <code>/preview</code></span>
                        </label>
                    </div>
                </div>

                {{-- Maintenance Mode Control --}}
                <div class="mt-5 rounded-xl border border-[#fcb92c]/50 bg-[#fcb92c]/[0.07] p-4 space-y-3">
                    <label class="inline-flex cursor-pointer items-center gap-2.5 text-xs font-bold text-[#343a40]">
                        <input type="checkbox" name="maintenance_mode" value="1" @checked(old('maintenance_mode', $settings['maintenance_mode'])) class="rounded border-[#ced4da] text-[#fcb92c]">
                        <span>Aktifkan Mode Maintenance (blokir akses pengguna publik di <code>/</code> &amp; API sesi)</span>
                    </label>
                    <div>
                        <label class="block text-[11px] font-semibold text-[#505d69]">Pesan Halaman Maintenance</label>
                        <input type="text" name="maintenance_message" value="{{ old('maintenance_message', $settings['maintenance_message']) }}"
                               maxlength="300"
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs text-[#343a40] focus:border-[#5664d2] focus:outline-none">
                    </div>
                </div>
            </section>

            <div class="flex flex-wrap items-center justify-end gap-2.5">
                <button type="submit" form="reset-defaults-form"
                        onclick="return confirm('Reset semua parameter inti kendaraan, dimensi slot, dan sesi ke nilai standar?');"
                        class="rounded-lg border border-[#ced4da] bg-white px-4 py-2.5 text-xs font-bold text-[#505d69] hover:bg-slate-50">
                    Reset ke Standar
                </button>
                <button type="submit" class="rounded-lg bg-[#5664d2] px-6 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#4552bd]">
                    Simpan Parameter Global
                </button>
            </div>
        </form>
        <form id="reset-defaults-form" method="POST" action="{{ route('operator.settings.reset-defaults') }}" class="hidden">
            @csrf
        </form>
        @foreach ($slotTypes as $st)
            @php $stCode = strtoupper($st['code']); @endphp
            <form id="delete-slot-type-{{ $stCode }}" method="POST" action="{{ route('operator.settings.slot-types.delete', $stCode) }}" class="hidden">
                @csrf
                @method('DELETE')
            </form>
        @endforeach
        </div>

        {{-- TAB 2: JENIS SLOT DINAMIS (CRUD) --}}
        <section data-s-panel="slot-types" class="hidden rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
            <div class="mb-4 border-b border-[#eff2f7] pb-3">
                <h2 class="text-[15px] font-bold text-[#343a40]">4. Kelola Jenis Slot Dinamis (CRUD)</h2>
                <p class="text-xs text-[#74788d]">Tambah, ubah label &amp; dimensi standar (termasuk terapkan massal ke slot aktif), atau hapus jenis slot kustom (<code>VIP</code>, <code>EV</code>, <code>DISABILITY</code>, <code>XL</code>).</p>
            </div>

            <div class="space-y-3">
                @foreach ($slotTypes as $st)
                    @php $isBuiltIn = in_array($st['code'], ['SMALL', 'MEDIUM', 'LARGE'], true); @endphp
                    <div class="rounded-xl border border-[#eff2f7] bg-[#f8f9fa] p-3.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <form method="POST" action="{{ route('operator.settings.slot-types.update', $st['code']) }}" class="flex flex-1 flex-wrap items-center gap-2 min-w-0">
                                @csrf
                                @method('PUT')
                                <span class="w-20 shrink-0 text-xs font-extrabold text-[#343a40]">
                                    {{ $st['code'] }}
                                    @if ($isBuiltIn)
                                        <span class="block text-[9px] font-semibold text-[#74788d]">Bawaan</span>
                                    @endif
                                </span>
                                <input type="text" name="label" value="{{ $st['label'] }}" required maxlength="50"
                                       class="w-40 rounded-lg border border-[#ced4da] bg-white px-2.5 py-1.5 text-xs focus:border-[#5664d2] focus:outline-none"
                                       aria-label="Label {{ $st['code'] }}">
                                <div class="flex items-center gap-1 text-[11px] text-[#505d69]">
                                    <input type="number" step="0.1" min="0.5" max="30" name="length_m" value="{{ $st['length_m'] }}" required
                                           class="w-16 rounded-lg border border-[#ced4da] bg-white px-2 py-1.5 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none"
                                           aria-label="Panjang {{ $st['code'] }}">
                                    <span>×</span>
                                    <input type="number" step="0.1" min="0.5" max="15" name="width_m" value="{{ $st['width_m'] }}" required
                                           class="w-16 rounded-lg border border-[#ced4da] bg-white px-2 py-1.5 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none"
                                           aria-label="Lebar {{ $st['code'] }}">
                                    <span>m</span>
                                </div>
                                <label class="inline-flex cursor-pointer items-center gap-1.5 text-[10.5px] font-semibold text-[#505d69]">
                                    <input type="checkbox" name="apply_to_slots" value="1" class="rounded border-[#ced4da] text-[#5664d2]">
                                    <span>Terapkan ke slot</span>
                                </label>
                                <button type="submit" class="rounded-lg bg-[#5664d2] px-3 py-1.5 text-[11px] font-bold text-white hover:bg-[#4552bd]">
                                    Simpan
                                </button>
                            </form>
                            <form method="POST" action="{{ route('operator.settings.slot-types.delete', $st['code']) }}"
                                  onsubmit="return confirm('Hapus jenis slot {{ $st['code'] }}?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-lg border border-red-200 bg-red-50 px-2.5 py-1.5 text-[11px] font-bold text-red-700 hover:bg-red-100">
                                    Hapus
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>

            <form method="POST" action="{{ route('operator.settings.slot-types.store') }}" class="mt-4 rounded-xl border border-dashed border-[#5664d2]/40 bg-[#5664d2]/[0.03] p-4">
                @csrf
                <h3 class="text-xs font-bold uppercase tracking-wide text-[#5664d2]">+ Tambah Jenis Slot Baru</h3>
                <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-5">
                    <input type="text" name="code" placeholder="VIP / EV" required class="rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs uppercase focus:border-[#5664d2] focus:outline-none">
                    <input type="text" name="label" placeholder="Slot VIP / Mobil Listrik" required class="rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                    <input type="number" step="0.1" min="0.5" name="length_m" value="5.5" placeholder="Panjang (m)" required class="rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                    <input type="number" step="0.1" min="0.5" name="width_m" value="3.0" placeholder="Lebar (m)" required class="rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                    <button type="submit" class="col-span-2 rounded-lg bg-[#252b3b] px-4 py-2 text-xs font-bold text-white hover:bg-[#343a40] sm:col-span-1">
                        Tambah Jenis
                    </button>
                </div>
            </form>
        </section>

    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const tabBtns = document.querySelectorAll('[data-s-tab]');
            const panels = document.querySelectorAll('[data-s-panel]');
            const storageKey = 'operator_settings_active_tab';

            const activateTab = (name) => {
                tabBtns.forEach((btn) => {
                    const active = btn.dataset.sTab === name;
                    btn.className = active
                        ? 'inline-flex items-center gap-1.5 rounded-lg bg-[#5664d2] px-3.5 py-2 text-xs font-bold text-white shadow-sm shadow-[#5664d2]/25 whitespace-nowrap'
                        : 'inline-flex items-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-xs font-bold text-[#505d69] ring-1 ring-[#eff2f7] hover:bg-[#f8f9fa] whitespace-nowrap';
                });
                panels.forEach((panel) => {
                    panel.classList.toggle('hidden', panel.dataset.sPanel !== name);
                });
                try { sessionStorage.setItem(storageKey, name); } catch {}
            };

            tabBtns.forEach((btn) => btn.addEventListener('click', () => activateTab(btn.dataset.sTab)));
            document.querySelectorAll('[data-jump-slot-types]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    activateTab('slot-types');
                    const codeInput = document.querySelector('[data-s-panel="slot-types"] input[name="code"]');
                    codeInput?.focus();
                    codeInput?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                });
            });
            let initial = 'general';
            try {
                const saved = sessionStorage.getItem(storageKey);
                if (saved && document.querySelector(`[data-s-panel="${saved}"]`)) initial = saved;
            } catch {}
            activateTab(initial);
        });
    </script>
@endsection
