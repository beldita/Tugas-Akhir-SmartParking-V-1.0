@extends('layouts.operator')

@section('title', 'Broker MQTT & Endpoint Device — Operator Smart Parking IoT')
@section('page_title', 'Broker MQTT & Endpoint Device')

@section('breadcrumb')
    <a href="{{ route('operator.dashboard') }}" class="font-medium text-[#5664d2] hover:underline">Dashboard</a>
    <span class="mx-1.5">/</span>
    <span>MQTT &amp; Endpoint</span>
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
                <p class="font-semibold">Periksa kembali input Anda:</p>
                <ul class="mt-1 list-disc pl-5 text-xs space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid grid-cols-1 gap-5 xl:grid-cols-12">
            {{-- MQTT Broker Settings Form --}}
            <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)] xl:col-span-7">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-[#eff2f7] pb-3">
                    <div>
                        <h2 class="text-[15px] font-bold text-[#343a40]">Konfigurasi Broker MQTT</h2>
                        <p class="text-xs text-[#74788d]">Digunakan untuk pengecekan sistem, dokumentasi device ESP32, dan maintenance.</p>
                    </div>
                    <button
                        type="button"
                        id="mqtt-test-btn"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-[#252b3b] px-3.5 py-2 text-xs font-bold text-white hover:bg-[#343a40] disabled:opacity-60"
                    >
                        <span>Tes Koneksi Broker</span>
                    </button>
                </div>

                <div id="mqtt-test-result" class="mb-4 hidden rounded-xl px-3.5 py-2.5 text-xs font-semibold"></div>

                <form method="POST" action="{{ route('operator.mqtt.update') }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-semibold text-[#505d69]">Host Broker Internal (Docker)</label>
                            <input type="text" id="mqtt_host" name="mqtt_host" value="{{ old('mqtt_host', $settings['mqtt_host']) }}" required
                                   class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#505d69]">Port MQTT Internal</label>
                            <input type="number" id="mqtt_port" name="mqtt_port" value="{{ old('mqtt_port', $settings['mqtt_port']) }}" required
                                   class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#505d69]">Host Broker Publik (ESP32 / LAN)</label>
                            <input type="text" name="mqtt_public_host" value="{{ old('mqtt_public_host', $settings['mqtt_public_host']) }}" required
                                   class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#505d69]">Port MQTT Publik (TCP)</label>
                            <input type="number" name="mqtt_public_port" value="{{ old('mqtt_public_port', $settings['mqtt_public_port']) }}" required
                                   class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#505d69]">Port WebSocket MQTT</label>
                            <input type="number" name="mqtt_ws_port" value="{{ old('mqtt_ws_port', $settings['mqtt_ws_port']) }}" required
                                   class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#505d69]">Site ID</label>
                            <input type="text" name="mqtt_site" value="{{ old('mqtt_site', $settings['mqtt_site']) }}" required
                                   class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#505d69]">Prefix Topik</label>
                            <input type="text" name="mqtt_topic_prefix" value="{{ old('mqtt_topic_prefix', $settings['mqtt_topic_prefix']) }}" required
                                   class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[#505d69]">HTTP Ingest Endpoint (Device)</label>
                            <input type="url" name="device_ingest_url" value="{{ old('device_ingest_url', $settings['device_ingest_url']) }}" required
                                   class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                        </div>
                    </div>

                    <div class="rounded-lg border border-[#eff2f7] bg-[#f8f9fa] p-3 text-xs text-[#505d69] space-y-1.5">
                        <div>
                            <span class="font-bold text-[#343a40]">Topik Subscribe Sensor:</span>
                            <code class="ml-1.5 rounded bg-white px-2 py-0.5 text-[11px] font-semibold text-[#5664d2] ring-1 ring-[#eff2f7]">{{ $topicPattern }}</code>
                        </div>
                        <div>
                            <span class="font-bold text-[#343a40]">Topik Command LED (Dinamis):</span>
                            <code class="ml-1.5 rounded bg-white px-2 py-0.5 text-[11px] font-semibold text-[#0f7a5a] ring-1 ring-[#eff2f7]">{{ $ledTopicPattern }}</code>
                        </div>
                        <p class="pt-0.5 text-[11px] text-[#74788d]">
                            Catatan: token autentikasi telemetri diatur aman melalui variabel environment <code class="rounded bg-white px-1">PARKING_TELEMETRY_TOKEN</code> pada server.
                        </p>
                    </div>

                    <button type="submit" class="rounded-lg bg-[#5664d2] px-5 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#4552bd]">
                        Simpan Pengaturan MQTT
                    </button>
                </form>
            </section>

            {{-- Device Integration Guide --}}
            <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)] xl:col-span-5">
                <div class="mb-4 border-b border-[#eff2f7] pb-3">
                    <h2 class="text-[15px] font-bold text-[#343a40]">Contoh Payload Device (ESP32)</h2>
                    <p class="text-xs text-[#74788d]">Format JSON standar untuk MQTT maupun HTTP ingest.</p>
                </div>

                <div class="space-y-3 text-xs">
                    <div>
                        <p class="font-bold text-[#343a40]">1. Ultrasonik Gerbang (<code>US-ENTRY</code>)</p>
                        <pre class="mt-1 overflow-x-auto rounded-lg bg-slate-950 p-3 text-[11px] text-emerald-300">{"event_id":"uuid","source":"esp32-gate","status":"MEASURED","length_m":4.5,"observed_at":"2026-12-13T03:30:00Z"}</pre>
                    </div>
                    <div>
                        <p class="font-bold text-[#343a40]">2. Ultrasonik Langit-langit (Tracking / Macet)</p>
                        <pre class="mt-1 overflow-x-auto rounded-lg bg-slate-950 p-3 text-[11px] text-sky-300">{"event_id":"uuid","source":"esp32-ceiling","status":"PASSING","observed_at":"2026-12-13T03:30:05Z"}</pre>
                        <p class="mt-1 text-[11px] text-[#74788d]">Ganti <code>status</code> ke <code>BLOCKED</code> saat macet atau <code>CLEAR</code> saat lancar.</p>
                    </div>
                    <div>
                        <p class="font-bold text-[#343a40]">3. LDR Slot Parkir (<code>LDR-A..P</code>)</p>
                        <pre class="mt-1 overflow-x-auto rounded-lg bg-slate-950 p-3 text-[11px] text-amber-300">{"event_id":"uuid","source":"esp32-slot","status":"OCCUPIED","observed_at":"2026-12-13T03:30:10Z"}</pre>
                    </div>
                    <div>
                        <p class="font-bold text-[#343a40]">4. LED Indikator Slot (HTTP API &amp; MQTT)</p>
                        <pre class="mt-1 overflow-x-auto rounded-lg bg-slate-950 p-3 text-[11px] text-teal-300">GET  /api/leds/slots
POST /api/leds/slots/{SLOT}/command
{"color":"GREEN|AMBER|RED|OFF|AUTO","blink":false}</pre>
                    </div>
                </div>
            </section>
        </div>

        {{-- Dynamic LED Indicator Topic & HTTP Endpoint Table (auto-synced with parking_slots) --}}
        <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-[#eff2f7] pb-3">
                <div>
                    <h2 class="text-[15px] font-bold text-[#343a40]">Daftar Topik MQTT &amp; Endpoint HTTP per LED Slot (Dinamis)</h2>
                    <p class="text-xs text-[#74788d]">
                        Otomatis mengikuti daftar <strong>Slot Parkir</strong> serta <code>Prefix Topik</code> / <code>Site ID</code> di atas. Tambah slot baru → endpoint LED otomatis tersedia.
                        Untuk uji warna LED, buka <a href="{{ route('operator.sensors-health') }}" class="font-semibold text-[#5664d2] hover:underline">Sensor &amp; LED</a>.
                    </p>
                </div>
                <span class="rounded-full bg-[#1cbb8c]/15 px-2.5 py-0.5 text-xs font-semibold text-[#0f7a5a] tabular-nums">{{ $slots->count() }} LED slot</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-xs">
                    <thead>
                        <tr class="border-b border-[#eff2f7] bg-[#f8f9fa] text-[11px] uppercase tracking-wider text-[#74788d]">
                            <th class="px-3 py-2.5 font-semibold">Slot / LED</th>
                            <th class="px-3 py-2.5 font-semibold">Topik MQTT Command</th>
                            <th class="px-3 py-2.5 font-semibold">Endpoint HTTP API</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eff2f7]">
                        @foreach ($slots as $slot)
                            @php
                                $ledTopic = "{$settings['mqtt_topic_prefix']}/{$settings['mqtt_site']}/leds/{$slot->code}/command";
                            @endphp
                            <tr class="hover:bg-[#f8f9fa]">
                                <td class="px-3 py-2.5 font-bold text-[#343a40]">LED-{{ $slot->code }} <span class="font-normal text-[#74788d]">({{ $slot->slot_type }})</span></td>
                                <td class="px-3 py-2.5">
                                    <code class="rounded bg-[#f1f5f7] px-2 py-0.5 text-[11px] font-medium text-[#0f7a5a]">{{ $ledTopic }}</code>
                                </td>
                                <td class="px-3 py-2.5">
                                    <code class="rounded bg-[#f1f5f7] px-2 py-0.5 text-[11px] font-medium text-[#5664d2]">GET /api/leds/slots/{{ $slot->code }}</code>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Complete Device Topic Table --}}
        <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-[#eff2f7] pb-3">
                <div>
                    <h2 class="text-[15px] font-bold text-[#343a40]">Daftar Topik MQTT per Sensor</h2>
                    <p class="text-xs text-[#74788d]">Gunakan topik berikut saat memprogram perangkat ESP32 atau simulator MQTT.</p>
                </div>
                <span class="rounded-full bg-[#5664d2]/10 px-2.5 py-0.5 text-xs font-semibold text-[#5664d2] tabular-nums">{{ $sensors->count() }} sensor</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[600px] text-left text-xs">
                    <thead>
                        <tr class="border-b border-[#eff2f7] bg-[#f8f9fa] text-[11px] uppercase tracking-wider text-[#74788d]">
                            <th class="px-3 py-2.5 font-semibold">Kode Sensor</th>
                            <th class="px-3 py-2.5 font-semibold">Tipe</th>
                            <th class="px-3 py-2.5 font-semibold">Target</th>
                            <th class="px-3 py-2.5 font-semibold">Topik Publish MQTT (QoS 1)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eff2f7]">
                        @foreach ($sensors as $sensor)
                            @php
                                $topic = "{$settings['mqtt_topic_prefix']}/{$settings['mqtt_site']}/sensors/{$sensor->code}/telemetry";
                            @endphp
                            <tr class="hover:bg-[#f8f9fa]">
                                <td class="px-3 py-2.5 font-bold text-[#343a40]">{{ $sensor->code }}</td>
                                <td class="px-3 py-2.5 text-[#505d69]">{{ $sensor->type }}</td>
                                <td class="px-3 py-2.5 text-[#74788d]">{{ $sensor->node_code ?: ($sensor->slot_code ? 'Slot ' . $sensor->slot_code : '—') }}</td>
                                <td class="px-3 py-2.5">
                                    <code class="rounded bg-[#f1f5f7] px-2 py-0.5 text-[11px] font-medium text-[#343a40]">{{ $topic }}</code>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const btn = document.getElementById('mqtt-test-btn');
            const out = document.getElementById('mqtt-test-result');
            btn?.addEventListener('click', async () => {
                btn.disabled = true;
                out.className = 'mb-4 rounded-xl bg-slate-100 px-3.5 py-2.5 text-xs font-semibold text-slate-700';
                out.textContent = 'Menguji koneksi TCP ke broker MQTT…';
                try {
                    const res = await fetch('{{ route('operator.mqtt.test') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        },
                        body: JSON.stringify({
                            mqtt_host: document.getElementById('mqtt_host').value,
                            mqtt_port: parseInt(document.getElementById('mqtt_port').value, 10),
                        }),
                    });
                    const data = await res.json();
                    if (res.ok && data.ok) {
                        out.className = 'mb-4 rounded-xl border border-[#1cbb8c]/30 bg-[#1cbb8c]/10 px-3.5 py-2.5 text-xs font-semibold text-[#0f7a5a]';
                        out.textContent = `${data.message} (${data.latency_ms} ms)`;
                    } else {
                        out.className = 'mb-4 rounded-xl border border-[#ff3d60]/30 bg-[#ff3d60]/10 px-3.5 py-2.5 text-xs font-semibold text-[#a61c36]';
                        out.textContent = data.error || 'Koneksi broker gagal.';
                    }
                } catch (err) {
                    out.className = 'mb-4 rounded-xl border border-[#ff3d60]/30 bg-[#ff3d60]/10 px-3.5 py-2.5 text-xs font-semibold text-[#a61c36]';
                    out.textContent = `Error: ${err.message}`;
                } finally {
                    btn.disabled = false;
                }
            });
        });
    </script>
@endsection
