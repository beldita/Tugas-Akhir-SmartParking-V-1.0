@extends('layouts.app')

@section('title', 'Simulasi Sistem — Smart Parking IoT')

@section('content')
    <div class="space-y-5">
        {{-- 1. Live System Health Check (PostgreSQL, Redis, FastAPI, EMQX MQTT) --}}
        <section class="rounded-3xl bg-[#252b3b] p-5 text-white shadow-lg sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[11px] font-semibold text-[#d7e4ec]">
                        <span id="sys-overall-dot" class="h-2 w-2 rounded-full bg-[#fcb92c] animate-pulse"></span>
                        <span id="sys-overall-label">Memeriksa layanan…</span>
                    </span>
                    <h1 class="mt-2.5 text-xl font-extrabold tracking-tight text-white sm:text-2xl">
                        Simulasi Sistem &amp; System Check
                    </h1>
                    <p class="mt-1 text-xs text-[#cfd6e0] sm:text-sm">
                        Pastikan PostgreSQL, Redis, FastAPI (A*/Dijkstra), dan broker EMQX MQTT siap sebelum pengujian lapangan.
                    </p>
                </div>
                <button
                    type="button"
                    id="sys-recheck-btn"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#5664d2] px-4 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-[#4552bd] disabled:opacity-60"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 0 0 4.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 0 1-15.357-2m15.357 2H15"/>
                    </svg>
                    <span>Cek Ulang Sistem</span>
                </button>
            </div>

            <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['database', 'PostgreSQL DB', 'Topologi & sesi'],
                    ['redis', 'Redis Cache', 'Cache geometri'],
                    ['planner', 'FastAPI Planner', 'A* & Dijkstra'],
                    ['mqtt', 'EMQX Broker MQTT', 'Telemetri sensor'],
                ] as [$key, $title, $sub])
                    <div id="svc-card-{{ $key }}" class="rounded-2xl border border-white/10 bg-white/[0.06] p-4 backdrop-blur">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-white">{{ $title }}</span>
                            <span id="svc-badge-{{ $key }}" class="rounded-full bg-white/10 px-2 py-0.5 text-[10px] font-bold text-[#adb5bd]">…</span>
                        </div>
                        <p id="svc-meta-{{ $key }}" class="mt-1.5 text-[11px] text-[#cfd6e0]">{{ $sub }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- 2. End-to-End Interactive Driver Journey Simulator (Live 2-Floor Blueprint!) --}}
        <section data-system-simulator class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-[#5664d2]">Simulator End-to-End Live</p>
                    <h2 class="mt-0.5 text-base font-bold text-slate-900">Simulasi Perjalanan Pengemudi Nyata</h2>
                    <p class="text-xs text-slate-500">Jalankan alur lengkap seperti pengguna asli: buka sesi di gerbang, ukur sensor, tracking mobil melintas, hingga uji macet &amp; reroute otomatis.</p>
                </div>
                <div class="flex items-center gap-2">
                    <span id="sim-session-status" class="rounded-full bg-slate-200 px-2.5 py-0.5 text-[10px] font-bold text-slate-700">BELUM MULAI</span>
                    <div id="sim-floor-tabs" class="flex items-center gap-1 rounded-xl bg-slate-100 p-1"></div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12">
                {{-- Live 2-Floor Blueprint Map --}}
                <div class="min-w-0 border-b border-slate-100 bg-[#e2e8f0] lg:col-span-8 lg:border-b-0 lg:border-r">
                    <svg id="sim-map-svg" viewBox="0 0 820 560" class="block h-[330px] w-full sm:h-[420px] lg:h-[470px]" role="img" aria-label="Peta simulasi end-to-end"></svg>
                </div>

                {{-- Interactive Step-by-Step Control Deck --}}
                <div class="flex min-w-0 flex-col justify-between space-y-4 p-4 sm:p-5 lg:col-span-4">
                    {{-- Live HUD --}}
                    <div class="grid grid-cols-2 gap-2 rounded-2xl bg-slate-50 p-3 text-xs ring-1 ring-slate-200/80">
                        <div>
                            <span class="block text-[10px] font-semibold uppercase text-slate-500">Tujuan</span>
                            <strong id="sim-dest-label" class="text-sm font-extrabold text-teal-800">—</strong>
                        </div>
                        <div>
                            <span class="block text-[10px] font-semibold uppercase text-slate-500">Jarak</span>
                            <strong id="sim-dist-label" class="text-sm font-extrabold text-slate-900 tabular-nums">—</strong>
                        </div>
                        <div>
                            <span class="block text-[10px] font-semibold uppercase text-slate-500">Posisi</span>
                            <strong id="sim-node-label" class="text-xs font-bold text-slate-800">—</strong>
                        </div>
                        <div>
                            <span class="block text-[10px] font-semibold uppercase text-slate-500">Revisi</span>
                            <strong id="sim-rev-label" class="text-xs font-bold text-[#5664d2] tabular-nums">—</strong>
                        </div>
                    </div>

                    {{-- 5-Step Journey Controls --}}
                    <div class="space-y-3 text-xs">
                        <div class="space-y-1.5">
                            <p class="font-bold text-slate-700">1. Gerbang Masuk</p>
                            <button type="button" id="sim-btn-open"
                                    class="w-full rounded-xl bg-[#5664d2] px-3 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-[#4552bd] disabled:opacity-40">
                                Buka Sesi di Gerbang (ENTRY)
                            </button>
                        </div>

                        @php
                            $simSettings = \App\Http\Controllers\OperatorSettingsController::currentSettings();
                            $largeMin = (float) ($simSettings['vehicle_large_min_length_m'] ?? 10.0);
                            $smallSample = round(max(1.5, $largeMin - 0.3), 1);
                            $largeSample = round($largeMin + 0.4, 1);
                        @endphp
                        <div class="space-y-1.5">
                            <p class="font-bold text-slate-700">2. Sensor Ukur Gerbang (US-ENTRY)</p>
                            <div class="grid grid-cols-2 gap-1.5">
                                <button type="button" id="sim-btn-measure-small" data-length="{{ $smallSample }}" disabled
                                        class="rounded-xl bg-emerald-600 px-2.5 py-2 text-[11px] font-bold text-white hover:bg-emerald-700 disabled:opacity-40">
                                    Mobil Kecil {{ $smallSample }}m
                                </button>
                                <button type="button" id="sim-btn-measure-large" data-length="{{ $largeSample }}" disabled
                                        class="rounded-xl bg-indigo-600 px-2.5 py-2 text-[11px] font-bold text-white hover:bg-indigo-700 disabled:opacity-40">
                                    Mobil Besar {{ $largeSample }}m
                                </button>
                            </div>
                            <div class="flex min-w-0 gap-1.5">
                                <input id="sim-custom-length" type="number" step="0.1" min="0.5" max="20" value="{{ $largeSample }}"
                                       class="w-16 shrink-0 rounded-xl border border-slate-300 bg-white px-2 py-1.5 text-xs tabular-nums sm:w-20">
                                <button type="button" id="sim-btn-measure-custom" disabled
                                        class="min-w-0 flex-1 truncate rounded-xl border border-slate-300 bg-white px-2.5 py-1.5 text-[11px] font-bold text-slate-800 hover:bg-slate-100 disabled:opacity-40">
                                    Kirim Panjang Kustom
                                </button>
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <p class="font-bold text-slate-700">3. Tracking Mobil Melintas (Sensor Langit-Langit)</p>
                            <div class="grid grid-cols-2 gap-1.5">
                                <button type="button" id="sim-btn-step" disabled
                                        class="rounded-xl bg-sky-600 px-2.5 py-2 text-[11px] font-bold text-white hover:bg-sky-700 disabled:opacity-40">
                                    Maju 1 Titik
                                </button>
                                <button type="button" id="sim-btn-autodrive" disabled
                                        class="rounded-xl bg-[#252b3b] px-2.5 py-2 text-[11px] font-bold text-white hover:bg-slate-800 disabled:opacity-40">
                                    ▶ Auto-Jalan
                                </button>
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <p class="font-bold text-slate-700">4. Simulasi Kemacetan &amp; Auto-Reroute</p>
                            <div class="grid grid-cols-2 gap-1.5">
                                <button type="button" id="sim-btn-block-n2"
                                        class="rounded-xl bg-rose-600 px-2.5 py-2 text-[11px] font-bold text-white hover:bg-rose-700">
                                    Macetkan N2
                                </button>
                                <button type="button" id="sim-btn-clear-n2"
                                        class="rounded-xl border border-emerald-300 bg-emerald-50 px-2.5 py-2 text-[11px] font-bold text-emerald-800 hover:bg-emerald-100">
                                    Buka N2
                                </button>
                            </div>
                        </div>
                    </div>

                    <button type="button" id="sim-btn-end" disabled
                            class="w-full rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs font-bold text-red-700 hover:bg-red-100 disabled:opacity-40">
                        5. Selesai &amp; Lepas Slot
                    </button>
                </div>
            </div>

            {{-- Interactive Slot Occupancy Toggle Matrix (LDR Simulator) --}}
            <div class="border-t border-slate-100 bg-slate-50/70 px-5 py-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="text-xs font-bold text-slate-900">Atur Slot Terisi / Kosong (Simulasi Sensor LDR)</p>
                        <p class="text-[11px] text-slate-500">Klik kotak slot di bawah <strong>atau langsung di denah</strong> untuk mengubah status terisi/kosong secara instan.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button type="button" id="sim-preset-all-free" class="rounded-lg bg-emerald-600 px-2.5 py-1.5 text-[11px] font-bold text-white hover:bg-emerald-700">Kosongkan Semua</button>
                        <button type="button" id="sim-preset-fill-l1" class="rounded-lg bg-amber-600 px-2.5 py-1.5 text-[11px] font-bold text-white hover:bg-amber-700">Penuhi L1</button>
                        <button type="button" id="sim-preset-fill-l2" class="rounded-lg bg-cyan-700 px-2.5 py-1.5 text-[11px] font-bold text-white hover:bg-cyan-800">Penuhi L2</button>
                        <button type="button" id="sim-preset-default" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-[11px] font-bold text-slate-700 hover:bg-slate-100">Reset Default</button>
                    </div>
                </div>
                <div id="sim-slot-matrix" class="mt-3 space-y-2.5"></div>
            </div>

            {{-- One-Click Automated Field Scenarios (Ordered: Lantai 1 Normal -> L1 Reroute -> Lantai 2 -> Rush Hour & IoT) --}}
            <div class="border-t border-slate-100 bg-white px-5 py-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="text-xs font-bold text-slate-900">Skenario Uji Lapangan Otomatis</p>
                        <p class="text-[11px] text-slate-500">Pilih simulasi kejadian nyata dari Lantai 1 (mobil kecil &amp; besar), rintangan koridor, perpindahan ke Lantai 2, hingga jam sibuk. Lebar kendaraan uji mengikuti pengaturan operator, dengan standar 5 m untuk kedua kelas.</p>
                    </div>
                    <span id="sim-scenario-status" class="hidden rounded-full bg-[#5664d2]/10 px-2.5 py-0.5 text-[10px] font-bold text-[#5664d2]">Menjalankan…</span>
                </div>
                <div id="sim-scenario-feedback" class="hidden mt-2.5 rounded-xl px-3 py-2 text-[11px] font-semibold"></div>
                <div class="mt-3 space-y-3.5">
                    {{-- Group A: Lantai 1 (Dekat, Jauh & Reroute) --}}
                    <div>
                        <p class="mb-2 text-[10.5px] font-bold uppercase tracking-wider text-slate-500">A. Skenario Lantai 1 (Mobil Kecil &amp; Besar · Slot Dekat, Jauh &amp; Macet)</p>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-5">
                            <button type="button" data-run-scenario="l1-small-car" class="group flex items-start gap-2 rounded-2xl border border-slate-200 bg-slate-50/80 px-3 py-2.5 text-left transition hover:border-emerald-500 hover:bg-emerald-50/50 hover:shadow-xs disabled:opacity-50">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-[11px] font-extrabold text-emerald-700 group-hover:bg-emerald-600 group-hover:text-white">1</span>
                                <span class="min-w-0">
                                    <span class="inline-block rounded bg-emerald-100/80 px-1.5 py-0.5 text-[9px] font-bold uppercase text-emerald-800">L1 · Slot Dekat</span>
                                    <span class="mt-1 block text-xs font-bold text-slate-900">Parkir Normal L1</span>
                                    <span class="mt-0.5 inline-block rounded bg-white px-1.5 py-0.5 text-[9.5px] font-semibold text-slate-700 ring-1 ring-slate-200">Mobil Kecil · 4.3 m</span>
                                    <span class="mt-1 block text-[10px] leading-snug text-slate-500">City car masuk gerbang ke slot terdekat L1</span>
                                </span>
                            </button>
                            <button type="button" data-run-scenario="l1-large-car" class="group flex items-start gap-2 rounded-2xl border border-slate-200 bg-slate-50/80 px-3 py-2.5 text-left transition hover:border-indigo-500 hover:bg-indigo-50/50 hover:shadow-xs disabled:opacity-50">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-indigo-100 text-[11px] font-extrabold text-indigo-700 group-hover:bg-indigo-600 group-hover:text-white">2</span>
                                <span class="min-w-0">
                                    <span class="inline-block rounded bg-indigo-100/80 px-1.5 py-0.5 text-[9px] font-bold uppercase text-indigo-800">L1 · Slot Dekat</span>
                                    <span class="mt-1 block text-xs font-bold text-slate-900">Parkir SUV/MPV L1</span>
                                    <span class="mt-0.5 inline-block rounded bg-white px-1.5 py-0.5 text-[9.5px] font-semibold text-slate-700 ring-1 ring-slate-200">Mobil Besar · 11.2 m</span>
                                    <span class="mt-1 block text-[10px] leading-snug text-slate-500">Filter ke slot Besar terdekat L1 (20×5m)</span>
                                </span>
                            </button>
                            <button type="button" data-run-scenario="l1-small-far" class="group flex items-start gap-2 rounded-2xl border border-slate-200 bg-slate-50/80 px-3 py-2.5 text-left transition hover:border-teal-500 hover:bg-teal-50/50 hover:shadow-xs disabled:opacity-50">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-teal-100 text-[11px] font-extrabold text-teal-800 group-hover:bg-teal-600 group-hover:text-white">3</span>
                                <span class="min-w-0">
                                    <span class="inline-block rounded bg-teal-100/80 px-1.5 py-0.5 text-[9px] font-bold uppercase text-teal-800">L1 · Slot Jauh</span>
                                    <span class="mt-1 block text-xs font-bold text-slate-900">Baris Atas L1</span>
                                    <span class="mt-0.5 inline-block rounded bg-white px-1.5 py-0.5 text-[9.5px] font-semibold text-slate-700 ring-1 ring-slate-200">Mobil Kecil · 4.3 m</span>
                                    <span class="mt-1 block text-[10px] leading-snug text-slate-500">Baris depan penuh → diarahkan ke slot atas (B/D)</span>
                                </span>
                            </button>
                            <button type="button" data-run-scenario="l1-large-far" class="group flex items-start gap-2 rounded-2xl border border-slate-200 bg-slate-50/80 px-3 py-2.5 text-left transition hover:border-violet-500 hover:bg-violet-50/50 hover:shadow-xs disabled:opacity-50">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-violet-100 text-[11px] font-extrabold text-violet-800 group-hover:bg-violet-600 group-hover:text-white">4</span>
                                <span class="min-w-0">
                                    <span class="inline-block rounded bg-violet-100/80 px-1.5 py-0.5 text-[9px] font-bold uppercase text-violet-800">L1 · Slot Jauh</span>
                                    <span class="mt-1 block text-xs font-bold text-slate-900">Baris Atas L1</span>
                                    <span class="mt-0.5 inline-block rounded bg-white px-1.5 py-0.5 text-[9.5px] font-semibold text-slate-700 ring-1 ring-slate-200">Mobil Besar · 11.2 m</span>
                                    <span class="mt-1 block text-[10px] leading-snug text-slate-500">Baris depan penuh → diarahkan ke slot atas (A/C)</span>
                                </span>
                            </button>
                            <button type="button" data-run-scenario="congestion-recover" class="group flex items-start gap-2 rounded-2xl border border-slate-200 bg-slate-50/80 px-3 py-2.5 text-left transition hover:border-amber-500 hover:bg-amber-50/50 hover:shadow-xs disabled:opacity-50">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-[11px] font-extrabold text-amber-800 group-hover:bg-amber-600 group-hover:text-white">5</span>
                                <span class="min-w-0">
                                    <span class="inline-block rounded bg-amber-100/80 px-1.5 py-0.5 text-[9px] font-bold uppercase text-amber-800">L1 · Reroute</span>
                                    <span class="mt-1 block text-xs font-bold text-slate-900">Macet N2 → N3</span>
                                    <span class="mt-0.5 inline-block rounded bg-white px-1.5 py-0.5 text-[9.5px] font-semibold text-slate-700 ring-1 ring-slate-200">Mobil Kecil · 4.5 m</span>
                                    <span class="mt-1 block text-[10px] leading-snug text-slate-500">Lorong N2 terhalang → dialihkan lewat N3</span>
                                </span>
                            </button>
                        </div>
                    </div>

                    {{-- Group B: Lantai 2, Darurat & Operasional Lapangan --}}
                    <div>
                        <p class="mb-2 text-[10.5px] font-bold uppercase tracking-wider text-slate-500">B. Skenario Lantai 2 (Slot Jauh Kecil &amp; Besar), Darurat &amp; Lapangan</p>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            <button type="button" data-run-scenario="l2-small-far" class="group flex items-start gap-2.5 rounded-2xl border border-slate-200 bg-slate-50/80 px-3 py-2.5 text-left transition hover:border-sky-500 hover:bg-sky-50/50 hover:shadow-xs disabled:opacity-50">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-sky-100 text-[11px] font-extrabold text-sky-800 group-hover:bg-sky-600 group-hover:text-white">6</span>
                                <span class="min-w-0">
                                    <span class="inline-block rounded bg-sky-100/80 px-1.5 py-0.5 text-[9px] font-bold uppercase text-sky-800">L2 · Slot Jauh</span>
                                    <span class="mt-1 block text-xs font-bold text-slate-900">Naik Ramp ke Baris Atas L2</span>
                                    <span class="mt-0.5 inline-block rounded bg-white px-1.5 py-0.5 text-[9.5px] font-semibold text-slate-700 ring-1 ring-slate-200">Mobil Kecil · 4.3 m</span>
                                    <span class="mt-1 block text-[10.5px] leading-snug text-slate-500">L1 &amp; L2 depan penuh → naik Ramp ke slot atas (L/J)</span>
                                </span>
                            </button>
                            <button type="button" data-run-scenario="far-slot" class="group flex items-start gap-2.5 rounded-2xl border border-slate-200 bg-slate-50/80 px-3 py-2.5 text-left transition hover:border-cyan-500 hover:bg-cyan-50/50 hover:shadow-xs disabled:opacity-50">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-cyan-100 text-[11px] font-extrabold text-cyan-800 group-hover:bg-cyan-600 group-hover:text-white">7</span>
                                <span class="min-w-0">
                                    <span class="inline-block rounded bg-cyan-100/80 px-1.5 py-0.5 text-[9px] font-bold uppercase text-cyan-800">L2 · Slot Jauh</span>
                                    <span class="mt-1 block text-xs font-bold text-slate-900">Naik Ramp ke Sudut Terjauh L2</span>
                                    <span class="mt-0.5 inline-block rounded bg-white px-1.5 py-0.5 text-[9.5px] font-semibold text-slate-700 ring-1 ring-slate-200">Mobil Besar · 11.2 m</span>
                                    <span class="mt-1 block text-[10.5px] leading-snug text-slate-500">L1 &amp; L2 depan penuh → naik Ramp ke sudut jauh (I/K)</span>
                                </span>
                            </button>
                            <button type="button" data-run-scenario="l2-obstacle" class="group flex items-start gap-2.5 rounded-2xl border border-slate-200 bg-slate-50/80 px-3 py-2.5 text-left transition hover:border-rose-500 hover:bg-rose-50/50 hover:shadow-xs disabled:opacity-50">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-rose-100 text-[11px] font-extrabold text-rose-700 group-hover:bg-rose-600 group-hover:text-white">8</span>
                                <span class="min-w-0">
                                    <span class="inline-block rounded bg-rose-100/80 px-1.5 py-0.5 text-[9px] font-bold uppercase text-rose-800">L2 · Reroute</span>
                                    <span class="mt-1 block text-xs font-bold text-slate-900">Rintangan L2 (N9 → N10)</span>
                                    <span class="mt-0.5 inline-block rounded bg-white px-1.5 py-0.5 text-[9.5px] font-semibold text-slate-700 ring-1 ring-slate-200">Mobil Besar · 11.2 m</span>
                                    <span class="mt-1 block text-[10.5px] leading-snug text-slate-500">Lorong N9 macet → otomatis dialihkan lewat N10 ke slot</span>
                                </span>
                            </button>
                            <button type="button" data-run-scenario="ramp-blocked" class="group flex items-start gap-2.5 rounded-2xl border border-slate-200 bg-slate-50/80 px-3 py-2.5 text-left transition hover:border-rose-500 hover:bg-rose-50/50 hover:shadow-xs disabled:opacity-50">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-rose-100 text-[11px] font-extrabold text-rose-700 group-hover:bg-rose-600 group-hover:text-white">9</span>
                                <span class="min-w-0">
                                    <span class="inline-block rounded bg-rose-100/80 px-1.5 py-0.5 text-[9px] font-bold uppercase text-rose-800">Darurat · Recovery</span>
                                    <span class="mt-1 block text-xs font-bold text-slate-900">Ramp Ditutup → Pulih</span>
                                    <span class="mt-0.5 inline-block rounded bg-white px-1.5 py-0.5 text-[9.5px] font-semibold text-slate-700 ring-1 ring-slate-200">Mobil Besar · 11.2 m</span>
                                    <span class="mt-1 block text-[10.5px] leading-snug text-slate-500">Uji aman NO_ROUTE saat Ramp tutup lalu pulih otomatis</span>
                                </span>
                            </button>
                            <button type="button" data-run-scenario="rush-hour" class="group flex items-start gap-2.5 rounded-2xl border border-slate-200 bg-slate-50/80 px-3 py-2.5 text-left transition hover:border-[#5664d2] hover:bg-[#5664d2]/[0.05] hover:shadow-xs disabled:opacity-50">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-[#5664d2]/10 text-[11px] font-extrabold text-[#5664d2] group-hover:bg-[#5664d2] group-hover:text-white">10</span>
                                <span class="min-w-0">
                                    <span class="inline-block rounded bg-[#5664d2]/10 px-1.5 py-0.5 text-[9px] font-bold uppercase text-[#5664d2]">Jam Sibuk · 3 Mobil</span>
                                    <span class="mt-1 block text-xs font-bold text-slate-900">Antre 3 Mobil Bergantian</span>
                                    <span class="mt-0.5 inline-block rounded bg-white px-1.5 py-0.5 text-[9.5px] font-semibold text-slate-700 ring-1 ring-slate-200">Kecil 4.3m · Besar 11.4m · Kecil 4.6m</span>
                                    <span class="mt-1 block text-[10.5px] leading-snug text-slate-500">3 mobil mengisi slot berbeda berurutan tanpa bentrok</span>
                                </span>
                            </button>
                            <button type="button" data-run-scenario="bool-esp32" class="group flex items-start gap-2.5 rounded-2xl border border-slate-200 bg-slate-50/80 px-3 py-2.5 text-left transition hover:border-slate-500 hover:bg-slate-100/80 hover:shadow-xs disabled:opacity-50">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-slate-200 text-[11px] font-extrabold text-slate-700 group-hover:bg-slate-700 group-hover:text-white">11</span>
                                <span class="min-w-0">
                                    <span class="inline-block rounded bg-slate-200/80 px-1.5 py-0.5 text-[9px] font-bold uppercase text-slate-700">IoT · ESP32</span>
                                    <span class="mt-1 block text-xs font-bold text-slate-900">Payload Sensor Mentah</span>
                                    <span class="mt-0.5 inline-block rounded bg-white px-1.5 py-0.5 text-[9.5px] font-semibold text-slate-700 ring-1 ring-slate-200">Mobil Kecil · 4.8 m</span>
                                    <span class="mt-1 block text-[10.5px] leading-snug text-slate-500">Uji format boolean ESP32 (detected / occupied)</span>
                                </span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            {{-- 2b. Multi-User & Multi-Page Concurrent Synchronization Simulator --}}
            <div class="border-t border-slate-100 bg-slate-50/70 px-5 py-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="text-xs font-bold text-slate-900">Uji Sinkronisasi Multi-User &amp; Multi-Halaman Serentak</p>
                        <p class="text-[11px] text-slate-500">Buka beberapa halaman web sekaligus oleh beberapa user dan verifikasi apakah status slot, sesi, dan LED tetap sinkron.</p>
                    </div>
                    <span id="multi-sync-badge" class="hidden rounded-full px-2.5 py-0.5 text-[10px] font-bold"></span>
                </div>

                <div class="mt-3 grid grid-cols-1 gap-4 lg:grid-cols-2">
                    {{-- Automated Multi-User Sync Check --}}
                    <div class="rounded-2xl border border-slate-200 bg-white p-4">
                        <h3 class="text-xs font-bold text-[#5664d2]">A. Uji Sinkronisasi Otomatis (N User Serentak)</h3>
                        <p class="mt-0.5 text-[11px] text-slate-500">Mensimulasikan beberapa pengemudi masuk serentak lalu memeriksa konsistensi Topology API, LED API, dan anti-bentrok slot.</p>
                        <div class="mt-3 flex flex-wrap items-center gap-2 text-xs">
                            <label class="inline-flex items-center gap-1.5 font-semibold text-slate-700">
                                <span>Jumlah user:</span>
                                <input id="multi-user-count" type="number" min="2" max="6" value="3" class="w-16 rounded-lg border border-slate-300 px-2 py-1 text-center tabular-nums">
                            </label>
                            <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-600">
                                <input id="multi-keep-sessions" type="checkbox" class="rounded border-slate-300 text-[#5664d2]">
                                <span>Biarkan sesi aktif setelah uji</span>
                            </label>
                            <button type="button" id="btn-run-multi-sync" class="rounded-xl bg-[#5664d2] px-3.5 py-2 text-xs font-bold text-white hover:bg-[#4552bd] disabled:opacity-50">
                                Jalankan Uji Sinkronisasi
                            </button>
                        </div>
                        <div id="multi-sync-report" class="mt-3 hidden space-y-1.5 rounded-xl border border-slate-200 bg-slate-50 p-3 text-[11px]"></div>
                    </div>

                    {{-- Multi-Page Concurrent Opener (Split View / Multi-Tab) --}}
                    <div class="rounded-2xl border border-slate-200 bg-white p-4">
                        <h3 class="text-xs font-bold text-emerald-700">B. Buka Beberapa Halaman Sekaligus (Split View / Tab Baru)</h3>
                        <p class="mt-0.5 text-[11px] text-slate-500">Buka kombinasi halaman pengemudi &amp; operator bersamaan untuk melihat sinkronisasi realtime di layar.</p>
                        <div class="mt-3 grid grid-cols-3 gap-2 text-[11px]">
                            <label class="rounded-lg border border-slate-200 bg-slate-50 p-2 text-center">
                                <span class="block font-semibold text-slate-700">Pengemudi (/)</span>
                                <input id="multi-page-driver" type="number" min="0" max="4" value="2" class="mt-1 w-14 rounded border border-slate-300 bg-white px-1.5 py-0.5 text-center tabular-nums">
                            </label>
                            <label class="rounded-lg border border-slate-200 bg-slate-50 p-2 text-center">
                                <span class="block font-semibold text-slate-700">Operator</span>
                                <input id="multi-page-operator" type="number" min="0" max="2" value="1" class="mt-1 w-14 rounded border border-slate-300 bg-white px-1.5 py-0.5 text-center tabular-nums">
                            </label>
                            <label class="rounded-lg border border-slate-200 bg-slate-50 p-2 text-center">
                                <span class="block font-semibold text-slate-700">Sensor Health</span>
                                <input id="multi-page-health" type="number" min="0" max="2" value="1" class="mt-1 w-14 rounded border border-slate-300 bg-white px-1.5 py-0.5 text-center tabular-nums">
                            </label>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button type="button" id="btn-multi-open-grid" class="rounded-xl bg-emerald-600 px-3 py-2 text-xs font-bold text-white hover:bg-emerald-700">Buka di Split View</button>
                            <button type="button" id="btn-multi-open-tabs" class="rounded-xl border border-emerald-300 bg-emerald-50 px-3 py-2 text-xs font-bold text-emerald-800 hover:bg-emerald-100">Buka di Tab Baru</button>
                            <button type="button" id="btn-multi-refresh-grid" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100">Refresh Panel</button>
                            <button type="button" id="btn-multi-clear-grid" class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100">Tutup Panel</button>
                        </div>
                    </div>
                </div>

                <div id="multi-page-grid" class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-2"></div>
            </div>
        </section>
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm" @if(config('parking.manual_sensor_panel')) data-manual-sensor-panel @endif>
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-[#5664d2]">Simulator Perangkat Live</p>
                    <h2 class="mt-0.5 text-base font-bold text-slate-900">Kirim Event Sensor Uji Coba</h2>
                    <p class="text-xs text-slate-500">
                        Mengirim payload langsung ke pipeline ingest &amp; memproses antrean rute agar langsung terlihat di halaman pengemudi.
                    </p>
                </div>
            </div>

            <form id="sys-sim-form" class="grid grid-cols-1 gap-3 sm:grid-cols-4">
                <div>
                    <label for="sim-sensor" class="block text-xs font-semibold text-slate-700">Pilih Sensor</label>
                    <select id="sim-sensor" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-xs text-slate-900 focus:border-[#5664d2] focus:outline-none">
                        <option value="">Memuat sensor…</option>
                    </select>
                </div>
                <div>
                    <label for="sim-status" class="block text-xs font-semibold text-slate-700">Status / Aksi</label>
                    <select id="sim-status" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-xs text-slate-900 focus:border-[#5664d2] focus:outline-none">
                        <option value="CLEAR">CLEAR (Lancar)</option>
                        <option value="PASSING">PASSING (Mobil Lewat / Tracking)</option>
                        <option value="BLOCKED">BLOCKED (Macet / Reroute)</option>
                        <option value="MEASURED">MEASURED (Ukur Gerbang)</option>
                        <option value="AVAILABLE">AVAILABLE (Slot Kosong)</option>
                        <option value="OCCUPIED">OCCUPIED (Slot Terisi)</option>
                    </select>
                </div>
                <div id="sim-length-wrap">
                    <label for="sim-length" class="block text-xs font-semibold text-slate-700">Panjang (m) untuk MEASURED</label>
                    <input id="sim-length" type="number" step="0.1" min="0.1" max="20" value="4.5"
                           class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-xs tabular-nums text-slate-900 focus:border-[#5664d2] focus:outline-none">
                </div>
                <div class="flex items-end">
                    <button type="submit" id="sim-send-btn"
                            class="h-[42px] w-full rounded-xl bg-[#1cbb8c] px-4 text-xs font-bold text-white shadow-sm transition hover:bg-[#17a37a] disabled:opacity-60">
                        Kirim Simulasi
                    </button>
                </div>
            </form>

            <div class="mt-3 flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                <span class="font-semibold text-slate-700">Atau uji via MQTT CLI:</span>
                <code class="rounded-lg bg-slate-100 px-2 py-1 text-[10.5px] text-slate-800">python3 algorithm/worker/sensor_simulator.py --demo</code>
            </div>

            <div id="sys-sim-log" class="mt-4 hidden max-h-44 space-y-1.5 overflow-y-auto rounded-xl border border-slate-200 bg-slate-950 p-3 font-mono text-[11px] text-emerald-300"></div>
        </section>

        {{-- 3. Quick Route Preview Form (preserved 100% for A* + Dijkstra check & automated tests) --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-4 flex items-start justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-teal-700">Uji Algoritma Cepat</p>
                    <h2 class="mt-0.5 text-lg font-bold tracking-tight text-slate-900">Uji Pencarian Slot &amp; Rute</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Masukkan panjang kendaraan untuk melihat slot terpilih (A*) dan jalur terpendek (Dijkstra) tanpa membuka sesi gerbang.
                    </p>
                </div>
            </div>

            <form method="POST" action="{{ route('parking.preview') }}" class="space-y-3">
                @csrf
                <label for="length" class="block text-sm font-semibold text-slate-800">
                    Panjang kendaraan (meter)
                </label>
                <div class="flex flex-col gap-2.5 sm:flex-row">
                    <input
                        id="length"
                        name="length_m"
                        type="number"
                        inputmode="decimal"
                        min="0.01"
                        step="any"
                        required
                        value="{{ old('length_m', $length ?? '') }}"
                        placeholder="4.5"
                        class="tap-target w-full rounded-xl border border-slate-300 bg-white px-4 text-base text-slate-900 shadow-xs placeholder:text-slate-400 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20 sm:max-w-[14rem]"
                    >
                    <button
                        type="submit"
                        class="tap-target inline-flex items-center justify-center rounded-xl bg-teal-700 px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2"
                    >
                        Cari rute parkir
                    </button>
                </div>
                @error('length_m')
                    <p class="text-sm font-medium text-red-700" role="alert">{{ $message }}</p>
                @enderror
                @php
                    $clsSettings = \App\Http\Controllers\OperatorSettingsController::currentSettings();
                @endphp
                <p class="text-xs text-slate-500">
                    Aturan klasifikasi aktif: &lt; {{ $clsSettings['vehicle_large_min_length_m'] }} m = <span class="font-semibold text-slate-700">SMALL</span>,
                    &gt; {{ $clsSettings['vehicle_large_min_length_m'] }} m = <span class="font-semibold text-slate-700">LARGE</span>
                    (ubah di <a href="{{ route('operator.settings') }}" class="font-semibold text-[#5664d2] hover:underline">Parameter Global</a>).
                </p>
            </form>
        </section>

        @isset($message)
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm font-medium text-amber-900" role="status">
                {{ $message }}
            </div>
        @endisset

        @isset($destination)
            <section class="rounded-2xl border border-teal-200 bg-white p-5 shadow-sm" aria-labelledby="destination">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-teal-700">Hasil Simulasi</p>
                        <h2 id="destination" class="mt-0.5 text-2xl font-bold text-slate-900">
                            Slot {{ $destination }}
                        </h2>
                        <p class="mt-0.5 text-sm text-slate-600">
                            Panjang kendaraan: <span class="font-semibold text-slate-900">{{ $length ?? '—' }} m</span>
                        </p>
                    </div>
                    <div class="rounded-xl bg-teal-50 px-4 py-2 text-center ring-1 ring-teal-200">
                        <span class="block text-xl font-bold text-teal-800 tabular-nums">{{ $distance }} m</span>
                        <span class="block text-[10px] font-semibold uppercase tracking-wide text-teal-700">Total jarak</span>
                    </div>
                </div>

                @isset($steps)
                    <div class="mt-4">
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Urutan simpang</p>
                        <ol class="mt-2 flex flex-wrap items-center gap-2">
                            @foreach ($steps as $step)
                                <li class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-800">
                                    {{ $step->code }} <span class="font-normal text-slate-500">({{ $step->floor }})</span>
                                </li>
                                @if (!$loop->last)
                                    <li class="text-slate-400" aria-hidden="true">→</li>
                                @endif
                            @endforeach
                        </ol>
                    </div>
                @endisset
            </section>
        @endisset
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const dot = document.getElementById('sys-overall-dot');
            const label = document.getElementById('sys-overall-label');
            const recheckBtn = document.getElementById('sys-recheck-btn');
            const sensorSelect = document.getElementById('sim-sensor');
            const statusSelect = document.getElementById('sim-status');
            const lengthInput = document.getElementById('sim-length');
            const simForm = document.getElementById('sys-sim-form');
            const simLog = document.getElementById('sys-sim-log');
            const simBtn = document.getElementById('sim-send-btn');

            function appendLog(text, isErr = false) {
                simLog.classList.remove('hidden');
                const row = document.createElement('div');
                row.className = isErr ? 'text-rose-400' : 'text-emerald-300';
                row.textContent = `[${new Date().toLocaleTimeString('id-ID')}] ${text}`;
                simLog.prepend(row);
            }

            function renderService(key, svc, metaFormatter) {
                const badge = document.getElementById(`svc-badge-${key}`);
                const meta = document.getElementById(`svc-meta-${key}`);
                if (!badge || !meta || !svc) return;
                if (svc.ok) {
                    badge.className = 'rounded-full bg-[#1cbb8c]/20 px-2 py-0.5 text-[10px] font-bold text-[#86f2cf] tabular-nums';
                    badge.textContent = `OK · ${svc.latency_ms}ms`;
                    meta.textContent = metaFormatter(svc.meta || {});
                } else {
                    badge.className = 'rounded-full bg-[#ff3d60]/25 px-2 py-0.5 text-[10px] font-bold text-rose-200';
                    badge.textContent = 'GAGAL';
                    meta.textContent = svc.error || 'Tidak dapat dijangkau';
                }
            }

            async function runHealthCheck() {
                recheckBtn.disabled = true;
                label.textContent = 'Memeriksa layanan…';
                dot.className = 'h-2 w-2 rounded-full bg-[#fcb92c] animate-pulse';
                try {
                    const res = await fetch('/api/system/health', { headers: { Accept: 'application/json' }, cache: 'no-store' });
                    const data = await res.json();
                    const s = data.services || {};
                    renderService('database', s.database, (m) => `${m.version || '—'} · ${m.floors} lantai, ${m.slots} slot, ${m.sensors} sensor`);
                    renderService('redis', s.redis, (m) => `Driver: ${m.driver || 'redis'}`);
                    renderService('planner', s.planner, () => 'Endpoint /health merespons OK');
                    renderService('mqtt', s.mqtt, (m) => `Broker ${m.host}:${m.port} aktif`);

                    if (data.ok) {
                        dot.className = 'h-2 w-2 rounded-full bg-[#1cbb8c]';
                        label.textContent = 'Semua Sistem Siap';
                    } else {
                        dot.className = 'h-2 w-2 rounded-full bg-[#ff3d60]';
                        label.textContent = 'Ada Layanan Bermasalah';
                    }

                    if (Array.isArray(data.sensors) && sensorSelect) {
                        const prev = sensorSelect.value;
                        sensorSelect.innerHTML = '';
                        data.sensors.forEach((sn) => {
                            const opt = document.createElement('option');
                            opt.value = sn.code;
                            opt.textContent = `${sn.code} (${sn.type})`;
                            sensorSelect.appendChild(opt);
                        });
                        if (prev) sensorSelect.value = prev;
                    }
                } catch (err) {
                    dot.className = 'h-2 w-2 rounded-full bg-[#ff3d60]';
                    label.textContent = 'Gagal Memeriksa Sistem';
                } finally {
                    recheckBtn.disabled = false;
                }
            }

            simForm?.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (!sensorSelect.value) return;
                simBtn.disabled = true;
                const payload = {
                    sensor_code: sensorSelect.value,
                    status: statusSelect.value,
                };
                if (statusSelect.value === 'MEASURED') {
                    payload.length_m = parseFloat(lengthInput.value || '4.5');
                }
                try {
                    const res = await fetch('/api/system/simulate', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                        body: JSON.stringify(payload),
                    });
                    const body = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(body.message || `HTTP ${res.status}`);
                    appendLog(`OK -> ${payload.sensor_code} [${payload.status}]${payload.length_m ? ` (${payload.length_m}m)` : ''} diterima.`);
                    window.dispatchEvent(new CustomEvent('smart-parking:sim-updated'));
                } catch (err) {
                    appendLog(`ERROR -> ${err.message}`, true);
                } finally {
                    simBtn.disabled = false;
                }
            });

            recheckBtn?.addEventListener('click', runHealthCheck);
            runHealthCheck();
        });
    </script>
@endsection
