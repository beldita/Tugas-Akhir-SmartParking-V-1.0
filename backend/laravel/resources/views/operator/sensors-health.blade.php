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

            <div class="flex items-center gap-2.5">
                <span id="sh-live-badge" class="inline-flex items-center gap-1.5 rounded-full bg-[#1cbb8c]/15 px-2.5 py-1 text-[10.5px] font-bold text-[#0f7a5a]">
                    <span class="h-2 w-2 rounded-full bg-[#1cbb8c] animate-pulse"></span>
                    LIVE 1.5 dtk
                </span>
                <label class="inline-flex cursor-pointer items-center gap-1.5 text-[11px] font-semibold text-[#505d69]">
                    <input type="checkbox" id="sh-auto-toggle" checked class="rounded border-[#ced4da] text-[#5664d2]">
                    <span>Realtime</span>
                </label>
                <span id="sh-sync-label" class="hidden text-[11px] text-[#74788d] tabular-nums sm:inline">—</span>
                <button type="button" id="sh-refresh-btn" class="rounded-lg bg-[#252b3b] px-3.5 py-1.5 text-xs font-bold text-white hover:bg-[#343a40]">
                    Refresh
                </button>
            </div>
        </div>

        {{-- Live LED Indicator Status & Command Panel (1 LED per parking slot) --}}
        <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
            @if (session('status'))
                <div class="mb-4 rounded-xl border border-[#1cbb8c]/30 bg-[#1cbb8c]/10 px-4 py-2.5 text-xs font-medium text-[#0f7a5a]" role="status">
                    {{ session('status') }}
                </div>
            @endif
            @if ($errors->any())
                <div class="mb-4 rounded-xl border border-[#ff3d60]/30 bg-[#ff3d60]/10 px-4 py-2.5 text-xs text-[#a61c36]" role="alert">
                    <ul class="list-disc pl-4 space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-[#eff2f7] pb-3">
                <div>
                    <h2 class="text-[15px] font-bold text-[#343a40]">Kontrol &amp; Status LED Lapangan (Per Slot)</h2>
                    <p class="text-xs text-[#74788d]">Endpoint tarik device: <code class="rounded bg-[#f1f5f7] px-1.5 py-0.5 text-[11px]">GET /api/leds/slots</code> · Klik tombol warna untuk uji LED fisik atau <strong>AUTO</strong> untuk mengikuti sensor LDR.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" id="toggle-led-config-btn"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-[#ced4da] bg-white px-3 py-1.5 text-[11px] font-bold text-[#343a40] hover:bg-[#f8f9fa]">
                        <span>Setting Endpoint LED</span>
                        @if ($ledConfig['mqtt_enabled'])
                            <span class="rounded-full bg-[#5664d2]/15 px-1.5 py-0.5 text-[9.5px] font-bold text-[#5664d2]">MQTT</span>
                        @endif
                        @if ($ledConfig['enabled'])
                            <span class="rounded-full bg-[#1cbb8c]/15 px-1.5 py-0.5 text-[9.5px] font-bold text-[#0f7a5a]">HTTP</span>
                        @endif
                    </button>
                    <span id="led-summary-badge" class="rounded-full bg-[#f1f5f7] px-3 py-1 text-[11px] font-bold text-[#505d69] tabular-nums">Memuat LED…</span>
                </div>
            </div>

            <div id="led-push-feedback" class="hidden mb-3 rounded-lg px-3 py-2 text-[11px] font-semibold"></div>

            {{-- Outbound HTTP Push Endpoint Settings for LED Devices --}}
            <form id="led-config-form" method="POST" action="{{ route('operator.sensors-health.led-config') }}"
                  class="{{ $errors->any() ? '' : 'hidden' }} mb-4 space-y-3 rounded-xl border border-[#5664d2]/30 bg-[#5664d2]/[0.03] p-4">
                @csrf
                @method('PUT')
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-xs font-bold text-[#343a40]">Pengaturan Pengiriman Status LED ke Device (MQTT &amp; HTTP Push)</h3>
                        <p class="text-[11px] text-[#74788d]">Saat status LED diubah, sistem langsung <strong>publish MQTT</strong> ke broker aktif (<a href="{{ route('operator.mqtt') }}" class="font-semibold text-[#5664d2] hover:underline">ubah broker/prefix</a>) dan opsional mengirim HTTP webhook.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-white px-3 py-1.5 text-xs font-bold text-[#343a40] ring-1 ring-[#5664d2]/40">
                            <input type="checkbox" name="led_mqtt_enabled" value="1" @checked(old('led_mqtt_enabled', $ledConfig['mqtt_enabled'])) class="rounded border-[#ced4da] text-[#5664d2]">
                            <span>Publish MQTT</span>
                        </label>
                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-[#505d69] ring-1 ring-[#ced4da]">
                            <input type="checkbox" name="led_mqtt_retain" value="1" @checked(old('led_mqtt_retain', $ledConfig['mqtt_retain'])) class="rounded border-[#ced4da] text-[#5664d2]">
                            <span>Retain</span>
                        </label>
                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-white px-3 py-1.5 text-xs font-bold text-[#343a40] ring-1 ring-[#ced4da]">
                            <input type="checkbox" name="led_push_enabled" value="1" @checked(old('led_push_enabled', $ledConfig['enabled'])) class="rounded border-[#ced4da] text-[#1cbb8c]">
                            <span>HTTP Push</span>
                        </label>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
                    <div class="sm:col-span-7">
                        <label class="block text-[11px] font-semibold text-[#505d69]">URL Endpoint Global Device</label>
                        <input type="url" name="led_push_url" value="{{ old('led_push_url', $ledConfig['url']) }}"
                               placeholder="http://192.168.1.50/api/leds/{slot}"
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs font-mono focus:border-[#5664d2] focus:outline-none">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-semibold text-[#505d69]">Method</label>
                        <select name="led_push_method" class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                            <option value="POST" @selected(old('led_push_method', $ledConfig['method']) === 'POST')>POST</option>
                            <option value="PUT" @selected(old('led_push_method', $ledConfig['method']) === 'PUT')>PUT</option>
                        </select>
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-[11px] font-semibold text-[#505d69]">Timeout (detik)</label>
                        <input type="number" name="led_push_timeout_s" min="1" max="15" value="{{ old('led_push_timeout_s', $ledConfig['timeout_s']) }}" required
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                    </div>
                </div>

                <details class="rounded-lg border border-[#eff2f7] bg-white p-3">
                    <summary class="cursor-pointer text-[11px] font-bold text-[#5664d2]">Override URL Khusus per Slot (Opsional — {{ count($slotCodes) }} slot)</summary>
                    <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($slotCodes as $sc)
                            <div class="flex items-center gap-1.5">
                                <span class="w-12 shrink-0 text-[11px] font-bold text-[#343a40]">LED-{{ $sc }}</span>
                                <input type="url" name="slot_endpoints[{{ $sc }}]"
                                       value="{{ old("slot_endpoints.$sc", $ledConfig['slot_endpoints'][$sc] ?? '') }}"
                                       placeholder="Ikuti URL global"
                                       class="w-full min-w-0 rounded-lg border border-[#ced4da] bg-white px-2 py-1 text-[11px] font-mono focus:border-[#5664d2] focus:outline-none">
                            </div>
                        @endforeach
                    </div>
                </details>

                <div class="flex justify-end">
                    <button type="submit" class="rounded-lg bg-[#5664d2] px-4 py-2 text-xs font-bold text-white hover:bg-[#4552bd]">
                        Simpan Endpoint LED
                    </button>
                </div>
            </form>

            <div id="led-grid" class="grid grid-cols-2 gap-2.5 sm:grid-cols-4 lg:grid-cols-8"></div>
        </section>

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
            const autoToggle = document.getElementById('sh-auto-toggle');
            const liveBadge = document.getElementById('sh-live-badge');
            const ledGrid = document.getElementById('led-grid');
            const ledSummary = document.getElementById('led-summary-badge');
            let prevEventTotal = {{ $summary['total_events'] }};

            function ledDotClass(color) {
                if (color === 'GREEN') return 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.75)]';
                if (color === 'AMBER') return 'bg-amber-400 shadow-[0_0_8px_rgba(251,191,36,0.75)]';
                if (color === 'RED') return 'bg-red-500 shadow-[0_0_8px_rgba(239,68,68,0.75)]';
                return 'bg-slate-300';
            }

            const toggleLedBtn = document.getElementById('toggle-led-config-btn');
            const ledConfigForm = document.getElementById('led-config-form');
            const ledFeedback = document.getElementById('led-push-feedback');
            toggleLedBtn?.addEventListener('click', () => ledConfigForm?.classList.toggle('hidden'));

            function showLedFeedback(msg, isErr = false) {
                if (!ledFeedback) return;
                ledFeedback.textContent = msg;
                ledFeedback.className = `mb-3 rounded-lg px-3 py-2 text-[11px] font-semibold ${
                    isErr ? 'border border-red-200 bg-red-50 text-red-700' : 'border border-[#1cbb8c]/30 bg-[#1cbb8c]/10 text-[#0f7a5a]'
                }`;
                ledFeedback.classList.remove('hidden');
            }

            async function sendLedCommand(slotCode, color) {
                try {
                    const res = await fetch(`/api/leds/slots/${encodeURIComponent(slotCode)}/command`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                        body: JSON.stringify({ color }),
                    });
                    const body = await res.json().catch(() => ({}));
                    if (res.ok) {
                        const mr = body.mqtt_result || {};
                        const pr = body.push_result || {};
                        const parts = [`LED-${slotCode} → ${color}`];
                        let hasErr = false;

                        if (mr.sent && mr.ok) {
                            parts.push(`MQTT OK (${mr.topic})`);
                        } else if (mr.error) {
                            parts.push(`MQTT gagal: ${mr.error}`);
                            hasErr = true;
                        }

                        if (pr.sent && pr.ok) {
                            parts.push(`HTTP ${pr.status} OK`);
                        } else if (pr.sent && !pr.ok) {
                            parts.push(`HTTP gagal${pr.status ? ` (${pr.status})` : ''}`);
                            hasErr = true;
                        }

                        showLedFeedback(parts.join(' · '), hasErr);
                        await pollLeds();
                    }
                } catch {}
            }

            async function pollLeds() {
                if (!ledGrid) return;
                try {
                    const res = await fetch('/api/leds/slots', { headers: { Accept: 'application/json' }, cache: 'no-store' });
                    if (!res.ok) return;
                    const data = await res.json();
                    const s = data.summary || {};
                    if (ledSummary) {
                        ledSummary.textContent = `${s.green ?? 0} Hijau · ${s.amber ?? 0} Kuning · ${s.red ?? 0} Merah`;
                    }
                    ledGrid.innerHTML = (data.leds || []).map((led) => `
                        <div class="rounded-xl border border-[#eff2f7] bg-[#f8f9fa] p-2.5 text-center">
                            <div class="flex items-center justify-center gap-1.5">
                                <span class="h-3 w-3 rounded-full ${ledDotClass(led.led_color)}"></span>
                                <span class="text-xs font-extrabold text-[#343a40]">${led.slot_code}</span>
                            </div>
                            <span class="mt-0.5 block text-[9.5px] font-semibold text-[#74788d]">${led.floor_code || ''} · ${led.mode}</span>
                            <div class="mt-2 flex items-center justify-center gap-1">
                                <button type="button" data-led-cmd="${led.slot_code}:GREEN" class="h-4 w-4 rounded-full bg-emerald-500 hover:scale-110 transition" title="Paksa Hijau"></button>
                                <button type="button" data-led-cmd="${led.slot_code}:AMBER" class="h-4 w-4 rounded-full bg-amber-400 hover:scale-110 transition" title="Paksa Kuning"></button>
                                <button type="button" data-led-cmd="${led.slot_code}:RED" class="h-4 w-4 rounded-full bg-red-500 hover:scale-110 transition" title="Paksa Merah"></button>
                                <button type="button" data-led-cmd="${led.slot_code}:AUTO" class="rounded bg-white px-1 text-[8.5px] font-bold text-[#505d69] ring-1 ring-[#ced4da] hover:bg-slate-200" title="Kembali otomatis">AUTO</button>
                            </div>
                        </div>
                    `).join('');
                    ledGrid.querySelectorAll('[data-led-cmd]').forEach((btn) => {
                        btn.addEventListener('click', () => {
                            const [slot, color] = btn.dataset.ledCmd.split(':');
                            sendLedCommand(slot, color);
                        });
                    });
                } catch {}
            }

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
                    if (data.summary.total_events > prevEventTotal && liveBadge) {
                        liveBadge.textContent = '● DATA BARU MASUK';
                        liveBadge.className = 'inline-flex items-center gap-1.5 rounded-full bg-[#5664d2] px-2.5 py-1 text-[10.5px] font-bold text-white';
                        window.setTimeout(() => {
                            liveBadge.innerHTML = '<span class="h-2 w-2 rounded-full bg-[#1cbb8c] animate-pulse"></span>LIVE 1.5 dtk';
                            liveBadge.className = 'inline-flex items-center gap-1.5 rounded-full bg-[#1cbb8c]/15 px-2.5 py-1 text-[10.5px] font-bold text-[#0f7a5a]';
                        }, 900);
                    }
                    prevEventTotal = data.summary.total_events;
                    lastSensors = data.sensors || [];
                    renderTable();
                    renderFeed(data.recent_events || []);
                    syncLabel.textContent = `Update ${new Date().toLocaleTimeString('id-ID')}`;
                } catch {}
                await pollLeds();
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
            pollLeds();
            window.setInterval(() => {
                if (!document.hidden && autoToggle?.checked) poll();
            }, 1500);
        });
    </script>
@endsection
