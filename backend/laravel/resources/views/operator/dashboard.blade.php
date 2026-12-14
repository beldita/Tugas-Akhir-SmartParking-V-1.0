@extends('layouts.operator')

@section('title', 'Dashboard Operator — Smart Parking IoT')
@section('page_title', 'Monitoring IoT & Operasional')

@section('breadcrumb')
    <span class="font-medium text-[#343a40]">Smart Parking</span>
    <span class="mx-1.5">/</span>
    <span>Dashboard</span>
@endsection

@section('content')
    <div class="space-y-5" data-operator-dashboard>
        <script type="application/json" id="operator-initial-topology">@json($topology)</script>

        {{-- Top Action & Topology Banner --}}
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-[#5664d2]">Topologi Aktif</p>
                <h2 class="mt-0.5 text-lg font-bold text-[#343a40]">{{ $topology['version'] ?? 'Belum ada topologi aktif' }}</h2>
                <p class="mt-0.5 text-xs text-[#74788d]">Data diperbarui langsung dari PostgreSQL dan periode sensor aktif.</p>
            </div>
            <a href="{{ route('operator.topology') }}"
               class="inline-flex items-center gap-2 rounded-lg bg-[#5664d2] px-4 py-2.5 text-xs font-semibold text-white shadow-sm shadow-[#5664d2]/25 transition hover:bg-[#4552bd]">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 1 0 0 4m0-4a2 2 0 1 1 0 4m-6 8a2 2 0 1 0 0-4m0 4a2 2 0 1 1 0-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 1 0 0-4m0 4a2 2 0 1 1 0-4m0 4v2m0-6V4"/>
                </svg>
                <span>Atur Parameter & Denah</span>
            </a>
        </div>

        {{-- KPI Cards (Nazox style) --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-[13px] font-medium text-[#74788d]">Slot Kosong</p>
                        <h3 class="mt-2 text-2xl font-bold text-[#343a40] tabular-nums">{{ $stats['available_slots'] }}</h3>
                    </div>
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-[#1cbb8c]/10 text-[#1cbb8c]">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/>
                        </svg>
                    </span>
                </div>
                <div class="mt-3 flex items-center gap-2 border-t border-[#eff2f7] pt-3 text-xs text-[#74788d]">
                    <span class="rounded bg-[#1cbb8c]/10 px-1.5 py-0.5 font-semibold text-[#1cbb8c] tabular-nums">dari {{ $stats['total_slots'] }}</span>
                    <span>total slot terdaftar</span>
                </div>
            </div>

            <div class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-[13px] font-medium text-[#74788d]">Terisi / Reservasi</p>
                        <h3 class="mt-2 text-2xl font-bold text-[#343a40] tabular-nums">{{ $stats['occupied_slots'] }} <span class="text-base font-semibold text-[#fcb92c]">+ {{ $stats['reserved_slots'] }}</span></h3>
                    </div>
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-[#fcb92c]/15 text-[#c78a00]">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="4" y="6" width="16" height="12" rx="2"/>
                            <path stroke-linecap="round" d="M8 10h8M8 14h5"/>
                        </svg>
                    </span>
                </div>
                <div class="mt-3 flex items-center gap-2 border-t border-[#eff2f7] pt-3 text-xs text-[#74788d]">
                    <span class="font-medium text-[#505d69]">Okupansi fisik + penahanan sesi</span>
                </div>
            </div>

            <div class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-[13px] font-medium text-[#74788d]">Sesi Pengemudi Aktif</p>
                        <h3 class="mt-2 text-2xl font-bold text-[#343a40] tabular-nums">{{ $stats['active_sessions'] }}</h3>
                    </div>
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-[#5664d2]/10 text-[#5664d2]">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a4 4 0 0 0-3-3.87M9 20H4v-2a4 4 0 0 1 3-3.87m9-4a4 4 0 1 0-8 0 4 4 0 0 0 8 0Z"/>
                        </svg>
                    </span>
                </div>
                <div class="mt-3 flex items-center gap-2 border-t border-[#eff2f7] pt-3 text-xs text-[#74788d]">
                    <span class="font-medium text-[#505d69]">Sedang diarahkan / menunggu</span>
                </div>
            </div>

            <div class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-[13px] font-medium text-[#74788d]">Ruas Terblokir</p>
                        <h3 class="mt-2 text-2xl font-bold {{ $stats['blocked_edges'] > 0 ? 'text-[#ff3d60]' : 'text-[#343a40]' }} tabular-nums">{{ $stats['blocked_edges'] }}</h3>
                    </div>
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg {{ $stats['blocked_edges'] > 0 ? 'bg-[#ff3d60]/10 text-[#ff3d60]' : 'bg-[#4aa3ff]/10 text-[#4aa3ff]' }}">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/>
                        </svg>
                    </span>
                </div>
                <div class="mt-3 flex items-center gap-2 border-t border-[#eff2f7] pt-3 text-xs text-[#74788d]">
                    <span>{{ $stats['blocked_edges'] > 0 ? 'Perlu pengecekan halangan' : 'Seluruh jalur lancar' }}</span>
                </div>
            </div>
        </div>

        {{-- Live Floor Plan Overview --}}
        <section class="overflow-hidden rounded-xl bg-white shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#eff2f7] px-5 py-3.5">
                <div>
                    <h2 class="text-[15px] font-bold text-[#343a40]">Denah Parkir Live</h2>
                    <p class="text-xs text-[#74788d]">Klik kotak slot untuk melihat detail ukuran dan status terkini.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div id="operator-dashboard-floor-tabs" class="flex items-center gap-1 rounded-lg bg-[#f1f5f7] p-1"></div>
                    <a href="{{ route('operator.topology') }}" class="rounded-lg bg-[#f8f9fa] px-3 py-1.5 text-xs font-semibold text-[#5664d2] ring-1 ring-[#eff2f7] hover:bg-[#eff2f7]">
                        Edit Denah →
                    </a>
                </div>
            </div>
            <div id="operator-dashboard-slot-info" class="hidden flex flex-wrap items-center gap-2 border-b border-[#eff2f7] bg-[#f8f9fa] px-5 py-2 text-xs"></div>
            <div class="bg-[#f1f5f9]">
                <svg id="operator-dashboard-map" viewBox="0 0 820 560" class="block h-[360px] w-full sm:h-[440px]" role="img" aria-label="Denah parkir live operator"></svg>
            </div>
        </section>

        {{-- Read-only Copilot Card --}}
        <div class="rounded-xl border border-[#5664d2]/20 bg-[#5664d2]/[0.04] p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-start gap-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#5664d2] text-white">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                        </svg>
                    </span>
                    <div>
                        <p class="text-sm font-bold text-[#343a40]">Copilot Operasional (Baca Saja)</p>
                        <p class="mt-0.5 text-xs text-[#505d69]">{{ $copilotNotice }}</p>
                    </div>
                </div>
                <span class="rounded-full bg-white px-3 py-1 text-[11px] font-semibold text-[#5664d2] ring-1 ring-[#5664d2]/20">
                    Read-only
                </span>
            </div>
        </div>

        {{-- Two-column tables on large screens --}}
        <div class="grid grid-cols-1 gap-5 xl:grid-cols-12">
            {{-- Active Sensors --}}
            <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)] xl:col-span-6">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-[15px] font-bold text-[#343a40]">Status Sensor Aktif</h2>
                    <span class="rounded-full bg-[#f1f5f7] px-2.5 py-0.5 text-xs font-semibold text-[#505d69] tabular-nums">{{ $activeSensors->count() }} sensor</span>
                </div>

                @if ($activeSensors->isEmpty())
                    <div class="rounded-lg border border-dashed border-[#ced4da] bg-[#f8f9fa] p-6 text-center text-xs text-[#74788d]">
                        Belum ada periode status sensor aktif. Kirim telemetri dari perangkat atau simulator MQTT.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[440px] text-left text-[13px]">
                            <thead>
                                <tr class="border-b border-[#eff2f7] bg-[#f8f9fa] text-[11px] uppercase tracking-wider text-[#74788d]">
                                    <th class="px-3 py-2.5 font-semibold">Kode</th>
                                    <th class="px-3 py-2.5 font-semibold">Status</th>
                                    <th class="px-3 py-2.5 font-semibold">Ruas Blokir</th>
                                    <th class="px-3 py-2.5 font-semibold">Umur</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#eff2f7]">
                                @foreach ($activeSensors as $sensor)
                                    <tr class="hover:bg-[#f8f9fa]">
                                        <td class="px-3 py-3">
                                            <span class="block font-semibold text-[#343a40]">{{ $sensor->code }}</span>
                                            <span class="block text-[11px] text-[#74788d]">{{ $sensor->type }}</span>
                                        </td>
                                        <td class="px-3 py-3">
                                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ in_array($sensor->status, ['BLOCKED', 'OCCUPIED']) ? 'bg-[#ff3d60]/10 text-[#ff3d60]' : 'bg-[#1cbb8c]/10 text-[#1cbb8c]' }}">
                                                {{ $sensor->status }}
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
            <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)] xl:col-span-6">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-[15px] font-bold text-[#343a40]">Riwayat 20 Revisi Rute Terbaru</h2>
                    <span class="rounded-full bg-[#f1f5f7] px-2.5 py-0.5 text-xs font-semibold text-[#505d69] tabular-nums">{{ $recentRevisions->count() }} entri</span>
                </div>

                @if ($recentRevisions->isEmpty())
                    <div class="rounded-lg border border-dashed border-[#ced4da] bg-[#f8f9fa] p-6 text-center text-xs text-[#74788d]">
                        Belum ada riwayat revisi atau reroute.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[460px] text-left text-[13px]">
                            <thead>
                                <tr class="border-b border-[#eff2f7] bg-[#f8f9fa] text-[11px] uppercase tracking-wider text-[#74788d]">
                                    <th class="px-3 py-2.5 font-semibold">Rev</th>
                                    <th class="px-3 py-2.5 font-semibold">Status</th>
                                    <th class="px-3 py-2.5 font-semibold">Slot</th>
                                    <th class="px-3 py-2.5 font-semibold">Jarak</th>
                                    <th class="px-3 py-2.5 font-semibold">Waktu</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#eff2f7]">
                                @foreach ($recentRevisions as $rev)
                                    <tr class="hover:bg-[#f8f9fa]">
                                        <td class="px-3 py-2.5 font-semibold text-[#343a40] tabular-nums">
                                            #{{ $rev->revision_no }}
                                            <span class="block text-[10px] font-normal text-[#74788d]">{{ $rev->reason }}</span>
                                        </td>
                                        <td class="px-3 py-2.5">
                                            <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $rev->status === 'SUCCESS' ? 'bg-[#1cbb8c]/10 text-[#1cbb8c]' : 'bg-[#fcb92c]/15 text-[#c78a00]' }}">
                                                {{ $rev->status }}
                                            </span>
                                        </td>
                                        <td class="px-3 py-2.5 text-xs font-semibold text-[#343a40]">{{ $rev->selected_slot_code ?? '—' }}</td>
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
