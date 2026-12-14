@extends('layouts.operator')

@section('title', 'Parameter Global — Operator Smart Parking IoT')
@section('page_title', 'Parameter Global Sistem')

@section('breadcrumb')
    <a href="{{ route('operator.dashboard') }}" class="font-medium text-[#5664d2] hover:underline">Dashboard</a>
    <span class="mx-1.5">/</span>
    <span>Parameter Global</span>
@endsection

@section('content')
    <div class="space-y-5">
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
                <div class="mb-4 border-b border-[#eff2f7] pb-3">
                    <h2 class="text-[15px] font-bold text-[#343a40]">2. Standar Dimensi Slot Parkir per Kelas (Massal)</h2>
                    <p class="text-xs text-[#74788d]">Ubah panjang &amp; lebar seluruh slot berdasarkan kelasnya sekaligus — tidak perlu mengedit satu per satu.</p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div class="rounded-xl border border-[#eff2f7] bg-[#f8f9fa] p-4 space-y-2.5">
                        <span class="inline-flex rounded-full bg-slate-200 px-2.5 py-0.5 text-[10px] font-bold text-slate-700">Slot SMALL</span>
                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-[#505d69]">Panjang (m)</label>
                                <input type="number" step="0.1" min="0.5" max="30" name="slot_small_length_m"
                                       value="{{ old('slot_small_length_m', $settings['slot_small_length_m']) }}"
                                       class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-[#505d69]">Lebar (m)</label>
                                <input type="number" step="0.1" min="0.5" max="15" name="slot_small_width_m"
                                       value="{{ old('slot_small_width_m', $settings['slot_small_width_m']) }}"
                                       class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                            </div>
                        </div>
                    </div>

                    <div class="rounded-xl border border-[#eff2f7] bg-[#f8f9fa] p-4 space-y-2.5">
                        <span class="inline-flex rounded-full bg-[#1cbb8c]/15 px-2.5 py-0.5 text-[10px] font-bold text-[#0f7a5a]">Slot MEDIUM</span>
                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-[#505d69]">Panjang (m)</label>
                                <input type="number" step="0.1" min="0.5" max="30" name="slot_medium_length_m"
                                       value="{{ old('slot_medium_length_m', $settings['slot_medium_length_m']) }}"
                                       class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-[#505d69]">Lebar (m)</label>
                                <input type="number" step="0.1" min="0.5" max="15" name="slot_medium_width_m"
                                       value="{{ old('slot_medium_width_m', $settings['slot_medium_width_m']) }}"
                                       class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                            </div>
                        </div>
                    </div>

                    <div class="rounded-xl border border-[#eff2f7] bg-[#f8f9fa] p-4 space-y-2.5">
                        <span class="inline-flex rounded-full bg-[#5664d2]/15 px-2.5 py-0.5 text-[10px] font-bold text-[#5664d2]">Slot LARGE</span>
                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-[#505d69]">Panjang (m)</label>
                                <input type="number" step="0.1" min="0.5" max="30" name="slot_large_length_m"
                                       value="{{ old('slot_large_length_m', $settings['slot_large_length_m']) }}"
                                       class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-[#505d69]">Lebar (m)</label>
                                <input type="number" step="0.1" min="0.5" max="15" name="slot_large_width_m"
                                       value="{{ old('slot_large_width_m', $settings['slot_large_width_m']) }}"
                                       class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                            </div>
                        </div>
                    </div>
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

            <div class="flex justify-end">
                <button type="submit" class="rounded-lg bg-[#5664d2] px-6 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#4552bd]">
                    Simpan Parameter Global
                </button>
            </div>
        </form>

        {{-- 4. Dynamic Slot Types Registry (Add / Remove custom slot types like VIP, EV, XL) --}}
        <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
            <div class="mb-4 border-b border-[#eff2f7] pb-3">
                <h2 class="text-[15px] font-bold text-[#343a40]">4. Kelola Jenis Slot Dinamis</h2>
                <p class="text-xs text-[#74788d]">Tambahkan jenis slot baru (contoh: <code>VIP</code>, <code>EV</code>, <code>DISABILITY</code>, <code>XL</code>) agar langsung muncul di pilihan editor slot.</p>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($slotTypes as $st)
                    <div class="flex items-center justify-between gap-2 rounded-xl border border-[#eff2f7] bg-[#f8f9fa] px-4 py-3">
                        <div>
                            <span class="block text-xs font-bold text-[#343a40]">{{ $st['code'] }} · {{ $st['label'] }}</span>
                            <span class="block text-[11px] text-[#74788d]">Standar {{ $st['length_m'] }} × {{ $st['width_m'] }} m</span>
                        </div>
                        @if (in_array($st['code'], ['SMALL', 'MEDIUM', 'LARGE'], true))
                            <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold text-[#74788d] ring-1 ring-[#eff2f7]">Bawaan</span>
                        @else
                            <form method="POST" action="{{ route('operator.settings.slot-types.delete', $st['code']) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-lg border border-red-200 bg-red-50 px-2.5 py-1 text-[10px] font-bold text-red-700 hover:bg-red-100">
                                    Hapus
                                </button>
                            </form>
                        @endif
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
@endsection
