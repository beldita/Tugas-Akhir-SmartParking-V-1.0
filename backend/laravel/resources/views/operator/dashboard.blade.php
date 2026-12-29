@extends('layouts.operator')

@section('title', 'Dashboard Operator — Smart Parking IoT')
@section('page_title', 'Monitoring IoT & Pusat Kontrol Parkir')

@section('breadcrumb')
    <span class="font-medium text-[#343a40]">Smart Parking</span>
    <span class="mx-1.5">/</span>
    <span>Dashboard</span>
@endsection

@section('content')
    @php
        $sensorStatusLabel = static function (?string $status): string {
            return match (strtoupper((string) $status)) {
                'AVAILABLE' => 'Kosong',
                'OCCUPIED' => 'Terisi',
                'CLEAR' => 'Lancar',
                'BLOCKED' => 'Terhalang',
                'PASSING' => 'Melintas',
                'MEASURED' => 'Terukur',
                default => $status ?: '—',
            };
        };
        $revisionStatusLabel = static function (?string $status): string {
            return match (strtoupper((string) $status)) {
                'SUCCESS' => 'Rute Siap',
                'NO_ROUTE' => 'Jalur Tertutup',
                'PENDING' => 'Diproses',
                default => $status ?: '—',
            };
        };
        $revisionReasonLabel = static function (?string $reason): string {
            return match (strtoupper((string) $reason)) {
                'VEHICLE_MEASURED' => 'Pengukuran Gerbang',
                'SENSOR_CHANGED' => 'Pembaruan Sensor',
                'MANUAL_REROUTE' => 'Pengalihan Manual',
                default => $reason ?: '—',
            };
        };
        $occColor = $stats['occupancy_pct'] >= 85
            ? 'bg-[#ff3d60]'
            : ($stats['occupancy_pct'] >= 60 ? 'bg-[#fcb92c]' : 'bg-[#1cbb8c]');
    @endphp

    <div class="space-y-5" data-operator-dashboard>
        <script type="application/json" id="operator-initial-topology">@json($topology)</script>

        {{-- Top Command & Live Sync Header --}}
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-white p-5 shadow-[0_2px_6px_rgba(37,43,59,0.05)] ring-1 ring-[#eff2f7]">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-[#5664d2]">Denah Parkir Aktif</span>
                    <span id="op-live-pill" class="inline-flex items-center gap-1.5 rounded-full bg-[#1cbb8c]/15 px-2.5 py-0.5 text-[10.5px] font-bold text-[#0f7a5a]">
                        <span class="h-1.5 w-1.5 rounded-full bg-[#1cbb8c] animate-pulse"></span>
                        LIVE
                    </span>
                    <span id="op-last-sync" class="text-[11px] text-[#74788d] tabular-nums">Baru saja dimuat</span>
                </div>
                <h2 class="mt-1 truncate text-lg font-extrabold text-[#1e2433]">{{ $topology['version'] ?? 'Belum ada topologi aktif' }}</h2>
                <p class="mt-0.5 text-xs text-[#74788d]">
                    <span id="op-meta-floors">{{ $stats['floors_count'] }}</span> lantai ·
                    <span id="op-meta-slots">{{ $stats['total_slots'] }}</span> slot parkir ·
                    <span id="op-meta-sensors">{{ $stats['sensors_count'] }}</span> sensor terdaftar · pembaruan otomatis tiap 3 detik.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-[#eff2f7] bg-[#f8f9fa] px-3 py-2 text-xs font-semibold text-[#505d69]">
                    <input type="checkbox" id="op-auto-refresh" checked class="rounded border-[#ced4da] text-[#5664d2]">
                    <span>Auto-refresh</span>
                </label>
                <button type="button" id="op-refresh-now"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs font-semibold text-[#343a40] transition hover:bg-[#f8f9fa]">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 0 0 4.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 0 1-15.357-2m15.357 2H15"/>
                    </svg>
                    <span>Muat Ulang</span>
                </button>
                <a href="{{ route('operator.algorithm') }}"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-[#1cbb8c]/30 bg-[#1cbb8c]/[0.08] px-3.5 py-2 text-xs font-semibold text-[#0f7a5a] transition hover:bg-[#1cbb8c]/15">
                    <span>Algoritma A* &amp; Dijkstra</span>
                </a>
                <a href="{{ route('operator.sensors-health') }}"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-[#5664d2]/30 bg-[#5664d2]/[0.06] px-3.5 py-2 text-xs font-semibold text-[#5664d2] transition hover:bg-[#5664d2]/15">
                    <span>Sensor &amp; LED</span>
                </a>
                <a href="{{ route('operator.topology') }}"
                   class="inline-flex items-center gap-1.5 rounded-lg bg-[#5664d2] px-4 py-2 text-xs font-semibold text-white shadow-sm shadow-[#5664d2]/25 transition hover:bg-[#4552bd]">
                    <span>Atur Denah &amp; Parameter</span>
                </a>
            </div>
        </div>

        {{-- KPI Cards (100% Live from PostgreSQL + auto-updated every 3s) --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-2xl bg-white p-5 shadow-[0_2px_6px_rgba(37,43,59,0.05)] ring-1 ring-[#eff2f7]">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-[#74788d]">Slot Tersedia</p>
                        <h3 id="kpi-available" class="mt-2 text-3xl font-extrabold text-[#1e2433] tabular-nums">{{ $stats['available_slots'] }}</h3>
                    </div>
                    <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#1cbb8c]/15 text-[#0f7a5a]">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/>
                        </svg>
                    </span>
                </div>
                <div class="mt-3.5 flex items-center justify-between border-t border-[#eff2f7] pt-3 text-xs text-[#74788d]">
                    <span>Siap ditempati pengemudi</span>
                    <span id="kpi-total-badge" class="rounded-md bg-[#1cbb8c]/10 px-2 py-0.5 font-bold text-[#0f7a5a] tabular-nums">dari {{ $stats['total_slots'] }} slot</span>
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-[0_2px_6px_rgba(37,43,59,0.05)] ring-1 ring-[#eff2f7]">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-[#74788d]">Okupansi &amp; Reservasi</p>
                        <h3 class="mt-2 text-3xl font-extrabold text-[#1e2433] tabular-nums">
                            <span id="kpi-occupied">{{ $stats['occupied_slots'] }}</span>
                            <span class="text-lg font-bold text-[#d98a00]">+ <span id="kpi-reserved">{{ $stats['reserved_slots'] }}</span></span>
                        </h3>
                    </div>
                    <span id="kpi-occupancy-pct" class="rounded-xl bg-[#fcb92c]/15 px-2.5 py-1.5 text-sm font-extrabold text-[#926100] tabular-nums">{{ $stats['occupancy_pct'] }}%</span>
                </div>
                <div class="mt-3.5 border-t border-[#eff2f7] pt-3">
                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-[#eff2f7]">
                        <div id="kpi-occupancy-bar" class="h-full rounded-full transition-all duration-500 {{ $occColor }}" style="width: {{ $stats['occupancy_pct'] }}%"></div>
                    </div>
                    <p class="mt-1.5 text-[11px] text-[#74788d]">Terisi fisik (sensor LDR) + dipesan sesi aktif</p>
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-[0_2px_6px_rgba(37,43,59,0.05)] ring-1 ring-[#eff2f7]">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-[#74788d]">Sesi Kendaraan Aktif</p>
                        <h3 id="kpi-sessions" class="mt-2 text-3xl font-extrabold text-[#1e2433] tabular-nums">{{ $stats['active_sessions'] }}</h3>
                    </div>
                    <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#5664d2]/12 text-[#5664d2]">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a4 4 0 0 0-3-3.87M9 20H4v-2a4 4 0 0 1 3-3.87m9-4a4 4 0 1 0-8 0 4 4 0 0 0 8 0Z"/>
                        </svg>
                    </span>
                </div>
                <div class="mt-3.5 flex items-center justify-between border-t border-[#eff2f7] pt-3 text-xs text-[#74788d]">
                    <span>Menuju slot / antre gerbang</span>
                    <span class="font-semibold text-[#5664d2]">Anonim</span>
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-[0_2px_6px_rgba(37,43,59,0.05)] ring-1 ring-[#eff2f7]">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-[#74788d]">Koridor Terhalang</p>
                        <h3 id="kpi-blocked" class="mt-2 text-3xl font-extrabold {{ $stats['blocked_edges'] > 0 ? 'text-[#ff3d60]' : 'text-[#1e2433]' }} tabular-nums">{{ $stats['blocked_edges'] }}</h3>
                    </div>
                    <span id="kpi-blocked-icon" class="flex h-11 w-11 items-center justify-center rounded-xl {{ $stats['blocked_edges'] > 0 ? 'bg-[#ff3d60]/12 text-[#ff3d60]' : 'bg-[#4aa3ff]/12 text-[#1d72d6]' }}">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/>
                        </svg>
                    </span>
                </div>
                <div class="mt-3.5 border-t border-[#eff2f7] pt-3 text-xs">
                    <span id="kpi-blocked-desc" class="{{ $stats['blocked_edges'] > 0 ? 'font-semibold text-[#ff3d60]' : 'text-[#74788d]' }}">
                        {{ $stats['blocked_edges'] > 0 ? 'Perlu pengecekan petugas di lapangan' : 'Seluruh jalur kendaraan lancar' }}
                    </span>
                </div>
            </div>
        </div>

        {{-- Live Floor Plan Overview with Per-Floor Summary & Legend --}}
        <section class="overflow-hidden rounded-2xl bg-white shadow-[0_2px_6px_rgba(37,43,59,0.05)] ring-1 ring-[#eff2f7]">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#eff2f7] px-5 py-4">
                <div>
                    <h2 class="text-[15px] font-bold text-[#1e2433]">Denah Parkir Live</h2>
                    <p class="text-xs text-[#74788d]">Klik kotak slot untuk melihat ukuran, kelas kendaraan, dan status sensor terkini.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div id="operator-dashboard-floor-tabs" class="flex items-center gap-1 rounded-xl bg-[#f1f5f7] p-1"></div>
                    <a href="{{ route('operator.topology') }}" class="rounded-lg bg-[#f8f9fa] px-3 py-1.5 text-xs font-semibold text-[#5664d2] ring-1 ring-[#eff2f7] hover:bg-[#eff2f7]">
                        Edit Denah →
                    </a>
                </div>
            </div>
            <div id="operator-dashboard-slot-info" class="hidden flex flex-wrap items-center gap-2 border-b border-[#eff2f7] bg-[#f8f9fa] px-5 py-2.5 text-xs"></div>
            <div class="bg-[#f1f5f9]">
                <svg id="operator-dashboard-map" viewBox="0 0 820 560" class="block h-[360px] w-full sm:h-[440px]" role="img" aria-label="Denah parkir live operator"></svg>
            </div>
            <div class="flex flex-wrap items-center justify-center gap-x-5 gap-y-1.5 border-t border-[#eff2f7] bg-white px-5 py-2.5 text-[11px] font-semibold text-[#74788d]">
                <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm border border-slate-500 bg-[#fef08a]"></span> L1 Kosong</span>
                <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm border border-cyan-700 bg-[#22d3ee]"></span> L2 Kosong</span>
                <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm border border-amber-500 bg-amber-100"></span> Dipesan (Reservasi)</span>
                <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm border border-slate-500 bg-slate-200"></span> Terisi Fisik (LDR)</span>
                <span class="inline-flex items-center gap-1.5"><span class="h-1.5 w-4 rounded-full bg-red-600"></span> Koridor Terhalang</span>
            </div>
        </section>

        {{-- Read-only Copilot Card --}}
        <div class="rounded-2xl border border-[#5664d2]/20 bg-[#5664d2]/[0.04] p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-start gap-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#5664d2] text-white shadow-xs">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                        </svg>
                    </span>
                    <div>
                        <p class="text-sm font-bold text-[#1e2433]">Copilot Operasional (Baca Saja)</p>
                        <p id="op-copilot-notice" class="mt-0.5 text-xs leading-relaxed text-[#505d69]">{{ $copilotNotice }}</p>
                    </div>
                </div>
                <span class="rounded-full bg-white px-3 py-1 text-[11px] font-semibold text-[#5664d2] ring-1 ring-[#5664d2]/20">
                    Mode Baca Saja
                </span>
            </div>
        </div>

        {{-- Two-column tables on large screens --}}
        <div class="grid grid-cols-1 gap-5 xl:grid-cols-12">
            {{-- Active Sensors --}}
            <section class="rounded-2xl bg-white p-5 shadow-[0_2px_6px_rgba(37,43,59,0.05)] ring-1 ring-[#eff2f7] xl:col-span-6">
                <div class="mb-4 flex items-center justify-between">
                    <div>
                        <h2 class="text-[15px] font-bold text-[#1e2433]">Status Sensor Aktif</h2>
                        <p class="text-[11px] text-[#74788d]">Kondisi terakhir yang diterima dari perangkat lapangan / simulator.</p>
                    </div>
                    <span class="rounded-full bg-[#f1f5f7] px-2.5 py-0.5 text-xs font-semibold text-[#505d69] tabular-nums">{{ $activeSensors->count() }} sensor</span>
                </div>

                @if ($activeSensors->isEmpty())
                    <div class="rounded-xl border border-dashed border-[#ced4da] bg-[#f8f9fa] p-6 text-center text-xs text-[#74788d]">
                        Belum ada periode status sensor aktif. Kirim telemetri dari perangkat ESP32 atau simulator.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[440px] text-left text-[13px]">
                            <thead>
                                <tr class="border-b border-[#eff2f7] bg-[#f8f9fa] text-[11px] uppercase tracking-wider text-[#74788d]">
                                    <th class="px-3 py-2.5 font-semibold">Sensor</th>
                                    <th class="px-3 py-2.5 font-semibold">Kondisi</th>
                                    <th class="px-3 py-2.5 font-semibold">Ruas Terdampak</th>
                                    <th class="px-3 py-2.5 font-semibold">Pembaruan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#eff2f7]">
                                @foreach ($activeSensors as $sensor)
                                    <tr class="hover:bg-[#f8f9fa]">
                                        <td class="px-3 py-3">
                                            <span class="block font-bold text-[#1e2433]">{{ $sensor->code }}</span>
                                            <span class="block text-[10.5px] text-[#74788d]">{{ $sensor->type }}</span>
                                        </td>
                                        <td class="px-3 py-3">
                                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ in_array($sensor->status, ['BLOCKED', 'OCCUPIED']) ? 'bg-[#ff3d60]/10 text-[#ff3d60]' : 'bg-[#1cbb8c]/10 text-[#0f7a5a]' }}">
                                                {{ $sensorStatusLabel($sensor->status) }}
                                            </span>
                                        </td>
                                        <td class="px-3 py-3 text-xs text-[#505d69]">
                                            {{ empty($sensor->blocked_edges) ? '—' : implode(', ', $sensor->blocked_edges) }}
                                        </td>
                                        <td class="px-3 py-3 text-xs text-[#74788d] tabular-nums">{{ $sensor->age_human }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            {{-- Recent Route Revisions --}}
            <section class="rounded-2xl bg-white p-5 shadow-[0_2px_6px_rgba(37,43,59,0.05)] ring-1 ring-[#eff2f7] xl:col-span-6">
                <div class="mb-4 flex items-center justify-between">
                    <div>
                        <h2 class="text-[15px] font-bold text-[#1e2433]">Riwayat 20 Revisi Rute Terbaru</h2>
                        <p class="text-[11px] text-[#74788d]">Log penentuan slot A* &amp; pengalihan rute Dijkstra otomatis.</p>
                    </div>
                    <span class="rounded-full bg-[#f1f5f7] px-2.5 py-0.5 text-xs font-semibold text-[#505d69] tabular-nums">{{ $recentRevisions->count() }} entri</span>
                </div>

                @if ($recentRevisions->isEmpty())
                    <div class="rounded-xl border border-dashed border-[#ced4da] bg-[#f8f9fa] p-6 text-center text-xs text-[#74788d]">
                        Belum ada riwayat penentuan atau pengalihan rute kendaraan.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[460px] text-left text-[13px]">
                            <thead>
                                <tr class="border-b border-[#eff2f7] bg-[#f8f9fa] text-[11px] uppercase tracking-wider text-[#74788d]">
                                    <th class="px-3 py-2.5 font-semibold">Revisi</th>
                                    <th class="px-3 py-2.5 font-semibold">Hasil</th>
                                    <th class="px-3 py-2.5 font-semibold">Slot Tujuan</th>
                                    <th class="px-3 py-2.5 font-semibold">Jarak</th>
                                    <th class="px-3 py-2.5 font-semibold">Waktu</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#eff2f7]">
                                @foreach ($recentRevisions as $rev)
                                    <tr class="hover:bg-[#f8f9fa]">
                                        <td class="px-3 py-2.5 font-bold text-[#1e2433] tabular-nums">
                                            #{{ $rev->revision_no }}
                                            <span class="block text-[10.5px] font-normal text-[#74788d]">{{ $revisionReasonLabel($rev->reason) }}</span>
                                        </td>
                                        <td class="px-3 py-2.5">
                                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $rev->status === 'SUCCESS' ? 'bg-[#1cbb8c]/10 text-[#0f7a5a]' : 'bg-[#fcb92c]/15 text-[#926100]' }}">
                                                {{ $revisionStatusLabel($rev->status) }}
                                            </span>
                                        </td>
                                        <td class="px-3 py-2.5 text-xs font-bold text-[#1e2433]">{{ $rev->selected_slot_code ? 'Slot '.$rev->selected_slot_code : '—' }}</td>
                                        <td class="px-3 py-2.5 text-xs text-[#505d69] tabular-nums">{{ $rev->total_cost_m !== null ? $rev->total_cost_m . ' m' : '—' }}</td>
                                        <td class="px-3 py-2.5 text-xs text-[#74788d] tabular-nums">{{ \Carbon\CarbonImmutable::parse($rev->created_at)->format('d/m H:i') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>
@endsection
