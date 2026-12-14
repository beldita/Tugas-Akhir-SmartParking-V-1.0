@extends('layouts.operator')

@section('title', 'Sensor Health Check — Operator Smart Parking IoT')
@section('page_title', 'Sensor Health Check & Live Telemetry')

@section('breadcrumb')
    <a href="{{ route('operator.dashboard') }}" class="font-medium text-[#5664d2] hover:underline">Dashboard</a>
    <span class="mx-1.5">/</span>
    <span>Sensor Health Check</span>
@endsection

@section('content')
    <div class="space-y-5" id="sensor-health-app">
        {{-- KPI Cards --}}
        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            <div class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <p class="text-xs font-medium text-[#74788d]">Total Sensor</p>
                <h3 id="sh-total" class="mt-2 text-2xl font-bold text-[#343a40] tabular-nums">{{ $summary['total'] }}</h3>
                <p class="mt-1 text-[11px] text-[#74788d]"><span id="sh-total-events" class="font-semibold text-[#505d69]">{{ $summary['total_events'] }}</span> total event masuk</p>
            </div>
            <div class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <p class="text-xs font-medium text-[#74788d]">Online (&lt; 5 mnt)</p>
                <h3 id="sh-online" class="mt-2 text-2xl font-bold text-[#1cbb8c] tabular-nums">{{ $summary['online'] }}</h3>
                <p class="mt-1 text-[11px] text-[#74788d]">Data MQTT aktif diterima</p>
            </div>
            <div class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <p class="text-xs font-medium text-[#74788d]">Stale (5–60 mnt)</p>
                <h3 id="sh-stale" class="mt-2 text-2xl font-bold text-[#c78a00] tabular-nums">{{ $summary['stale'] }}</h3>
                <p class="mt-1 text-[11px] text-[#74788d]">Perlu cek interval device</p>
            </div>
            <div class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <p class="text-xs font-medium text-[#74788d]">Offline / Belum Kirim</p>
                <h3 id="sh-offline" class="mt-2 text-2xl font-bold text-[#ff3d60] tabular-nums">{{ $summary['offline'] }}</h3>
                <p class="mt-1 text-[11px] text-[#74788d]">Belum ada data terbaru</p>
            </div>
        </div>

        {{-- Controls & Filter Bar --}}
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-white p-4 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
            <div class="flex flex-wrap items-center gap-1.5" id="sh-filters">
                <button type="button" data-sh-filter="ALL" class="rounded-lg bg-[#5664d2] px-3 py-1.5 text-xs font-bold text-white">Semua</button>
                <button type="button" data-sh-filter="ONLINE" class="rounded-lg bg-[#f1f5f7] px-3 py-1.5 text-xs font-bold text-[#505d69]">Online</button>
                <button type="button" data-sh-filter="STALE" class="rounded-lg bg-[#f1f5f7] px-3 py-1.5 text-xs font-bold text-[#505d69]">Stale</button>
                <button type="button" data-sh-filter="OFFLINE" class="rounded-lg bg-[#f1f5f7] px-3 py-1.5 text-xs font-bold text-[#505d69]">Offline</button>
            </div>

            <div class="flex items-center gap-2">
                <span id="sh-sync-label" class="text-[11px] text-[#74788d] tabular-nums">Auto-refresh 5 dtk</span>
                <button type="button" id="sh-refresh-btn" class="rounded-lg bg-[#252b3b] px-3.5 py-1.5 text-xs font-bold text-white hover:bg-[#343a40]">
                    Refresh
                </button>
            </div>
        </div>

        {{-- Two-Column: Sensor Health Table + Live Recent Telemetry Feed --}}
        <div class="grid grid-cols-1 gap-5 xl:grid-cols-12">
            <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)] xl:col-span-7">
                <div class="mb-4 border-b border-[#eff2f7] pb-3">
                    <h2 class="text-[15px] font-bold text-[#343a40]">Status Kesehatan Setiap Sensor</h2>
                    <p class="text-xs text-[#74788d]">Memastikan telemetri dari device (ESP32 / Simulator) melalui MQTT benar-benar masuk ke database web.</p>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[540px] text-left text-xs">
                        <thead>
                            <tr class="border-b border-[#eff2f7] bg-[#f8f9fa] text-[11px] uppercase tracking-wider text-[#74788d]">
                                <th class="px-3 py-2.5 font-semibold">Sensor</th>
                                <th class="px-3 py-2.5 font-semibold">Kesehatan</th>
                                <th class="px-3 py-2.5 font-semibold">Status Terakhir</th>
                                <th class="px-3 py-2.5 font-semibold">Sumber</th>
                                <th class="px-3 py-2.5 font-semibold">Data Terakhir</th>
                            </tr>
                        </thead>
                        <tbody id="sh-table-body" class="divide-y divide-[#eff2f7]">
                            @foreach ($sensors as $s)
                                @php
                                    $badge = match ($s['health']) {
                                        'ONLINE' => 'bg-[#1cbb8c]/15 text-[#0f7a5a]',
                                        'STALE' => 'bg-[#fcb92c]/20 text-[#926100]',
                                        default => 'bg-[#ff3d60]/15 text-[#a61c36]',
                                    };
                                @endphp
                                <tr class="hover:bg-[#f8f9fa]" data-health="{{ $s['health'] }}">
                                    <td class="px-3 py-2.5">
                                        <span class="block font-bold text-[#343a40]">{{ $s['code'] }}</span>
                                        <span class="block text-[10px] text-[#74788d]">{{ $s['type'] }} · {{ $s['target'] }}</span>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold {{ $badge }}">{{ $s['health'] }}</span>
                                    </td>
                                    <td class="px-3 py-2.5 font-semibold text-[#505d69]">{{ $s['last_status'] }}</td>
                                    <td class="px-3 py-2.5 text-[#74788d]">{{ $s['last_source'] }}</td>
                                    <td class="px-3 py-2.5 text-[#74788d] tabular-nums">
                                        {{ $s['age_human'] }}
                                        <span class="block text-[10px] opacity-75">{{ $s['total_events'] }} event</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)] xl:col-span-5">
                <div class="mb-4 border-b border-[#eff2f7] pb-3">
                    <h2 class="text-[15px] font-bold text-[#343a40]">Feed 20 Paket Telemetri Terbaru</h2>
                    <p class="text-xs text-[#74788d]">Log real-time paket sensor yang berhasil tersimpan di web.</p>
                </div>

                <div id="sh-feed" class="space-y-2 max-h-[520px] overflow-y-auto">
                    @forelse ($recent_events as $ev)
                        <div class="flex items-center justify-between gap-2 rounded-lg border border-[#eff2f7] bg-[#f8f9fa] px-3 py-2 text-xs">
                            <div class="min-w-0">
                                <span class="font-bold text-[#343a40]">{{ $ev['sensor_code'] }}</span>
                                <span class="ml-1 rounded bg-white px-1.5 py-0.5 text-[10px] font-bold text-[#5664d2] ring-1 ring-[#eff2f7]">{{ $ev['status'] }}</span>
                                <span class="block text-[10px] text-[#74788d]">via {{ $ev['source'] }}</span>
                            </div>
                            <span class="shrink-0 text-[10px] text-[#74788d] tabular-nums">{{ $ev['received_time'] }}</span>
                        </div>
                    @empty
                        <p class="rounded-lg border border-dashed border-[#ced4da] bg-[#f8f9fa] p-6 text-center text-xs text-[#74788d]">
                            Belum ada data sensor yang masuk. Jalankan simulator MQTT atau hubungkan perangkat ESP32.
                        </p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            let filter = 'ALL';
            let lastSensors = @json($sensors);
            const tbody = document.getElementById('sh-table-body');
            const feed = document.getElementById('sh-feed');
            const syncLabel = document.getElementById('sh-sync-label');
            const refreshBtn = document.getElementById('sh-refresh-btn');

            function badgeClass(h) {
                if (h === 'ONLINE') return 'bg-[#1cbb8c]/15 text-[#0f7a5a]';
                if (h === 'STALE') return 'bg-[#fcb92c]/20 text-[#926100]';
                return 'bg-[#ff3d60]/15 text-[#a61c36]';
            }

            function renderTable() {
                const rows = lastSensors.filter((s) => filter === 'ALL' || s.health === filter);
                tbody.innerHTML = rows.map((s) => `
                    <tr class="hover:bg-[#f8f9fa]">
                        <td class="px-3 py-2.5">
                            <span class="block font-bold text-[#343a40]">${s.code}</span>
                            <span class="block text-[10px] text-[#74788d]">${s.type} · ${s.target}</span>
                        </td>
                        <td class="px-3 py-2.5">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold ${badgeClass(s.health)}">${s.health}</span>
                        </td>
                        <td class="px-3 py-2.5 font-semibold text-[#505d69]">${s.last_status}</td>
                        <td class="px-3 py-2.5 text-[#74788d]">${s.last_source}</td>
                        <td class="px-3 py-2.5 text-[#74788d] tabular-nums">
                            ${s.age_human}
                            <span class="block text-[10px] opacity-75">${s.total_events} event</span>
                        </td>
                    </tr>
                `).join('');
            }

            function renderFeed(events) {
                if (!events || events.length === 0) {
                    feed.innerHTML = '<p class="rounded-lg border border-dashed border-[#ced4da] bg-[#f8f9fa] p-6 text-center text-xs text-[#74788d]">Belum ada data sensor yang masuk.</p>';
                    return;
                }
                feed.innerHTML = events.map((ev) => `
                    <div class="flex items-center justify-between gap-2 rounded-lg border border-[#eff2f7] bg-[#f8f9fa] px-3 py-2 text-xs">
                        <div class="min-w-0">
                            <span class="font-bold text-[#343a40]">${ev.sensor_code}</span>
                            <span class="ml-1 rounded bg-white px-1.5 py-0.5 text-[10px] font-bold text-[#5664d2] ring-1 ring-[#eff2f7]">${ev.status}</span>
                            <span class="block text-[10px] text-[#74788d]">via ${ev.source}</span>
                        </div>
                        <span class="shrink-0 text-[10px] text-[#74788d] tabular-nums">${ev.received_time}</span>
                    </div>
                `).join('');
            }

            async function poll() {
                try {
                    const res = await fetch('{{ route('operator.sensors-health.data') }}', {
                        headers: { Accept: 'application/json' },
                        cache: 'no-store',
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    document.getElementById('sh-total').textContent = data.summary.total;
                    document.getElementById('sh-online').textContent = data.summary.online;
                    document.getElementById('sh-stale').textContent = data.summary.stale;
                    document.getElementById('sh-offline').textContent = data.summary.offline;
                    document.getElementById('sh-total-events').textContent = data.summary.total_events;
                    lastSensors = data.sensors || [];
                    renderTable();
                    renderFeed(data.recent_events || []);
                    syncLabel.textContent = `Update ${new Date().toLocaleTimeString('id-ID')}`;
                } catch {}
            }

            document.querySelectorAll('[data-sh-filter]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    filter = btn.dataset.shFilter;
                    document.querySelectorAll('[data-sh-filter]').forEach((b) => {
                        b.className = b.dataset.shFilter === filter
                            ? 'rounded-lg bg-[#5664d2] px-3 py-1.5 text-xs font-bold text-white'
                            : 'rounded-lg bg-[#f1f5f7] px-3 py-1.5 text-xs font-bold text-[#505d69]';
                    });
                    renderTable();
                });
            });

            refreshBtn?.addEventListener('click', poll);
            window.setInterval(() => { if (!document.hidden) poll(); }, 5000);
        });
    </script>
@endsection
