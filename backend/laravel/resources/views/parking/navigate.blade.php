@extends('layouts.app')

@section('title', 'Smart Parking')

@section('content')
    <div
        id="driver-app"
        data-driver-app
        data-default-gate="{{ $defaultGate }}"
        data-session-minutes="{{ $sessionMinutes }}"
        class="space-y-4 sm:space-y-5"
    >
        {{-- Initial server snapshot for instant render on weak garage signal --}}
        <script type="application/json" id="initial-topology">@json($topology)</script>

        {{-- Connection warning (only when offline) --}}
        <div
            id="connection-banner"
            class="hidden rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-950 shadow-sm sm:text-sm"
            role="status"
            aria-live="polite"
        >
            <div class="flex items-center gap-2.5">
                <svg class="h-4 w-4 shrink-0 text-amber-600 sm:h-5 sm:w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/>
                </svg>
                <div class="min-w-0 flex-1">
                    <span id="connection-message" class="font-semibold">Sinyal terputus.</span>
                    <span id="connection-meta" class="ml-1 opacity-85">Rute terakhir tetap aktif.</span>
                </div>
            </div>
        </div>

        {{-- Reroute / revision change toast --}}
        <div
            id="revision-banner"
            class="hidden rounded-2xl bg-[#5664d2] px-4 py-3 text-white shadow-lg shadow-[#5664d2]/25"
            role="status"
            aria-live="polite"
        >
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-start gap-2.5">
                    <svg class="mt-0.5 h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 0 0 4.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 0 1-15.357-2m15.357 2H15"/>
                    </svg>
                    <div>
                        <p id="revision-banner-title" class="text-sm font-bold">Rute diperbarui</p>
                        <p id="revision-banner-body" class="mt-0.5 text-xs text-white/85"></p>
                    </div>
                </div>
                <button
                    type="button"
                    id="dismiss-revision-banner"
                    class="rounded-lg bg-white/15 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-white/25"
                >
                    OK
                </button>
            </div>
        </div>

        {{-- Interactive Slot Detail Card (shown when tapping any slot on map) --}}
        <div
            id="slot-detail-card"
            class="hidden fixed inset-x-4 bottom-24 z-30 mx-auto max-w-md rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl lg:bottom-6 lg:right-6 lg:left-auto lg:mx-0"
            role="dialog"
            aria-label="Detail slot parkir"
        >
            <div class="flex items-start justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2">
                        <h3 id="slot-detail-title" class="text-base font-extrabold text-[#1e2433]">Slot —</h3>
                        <span id="slot-detail-badge" class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800">Kosong</span>
                    </div>
                    <p id="slot-detail-meta" class="mt-1 text-xs text-[#74788d]"></p>
                </div>
                <button
                    type="button"
                    id="close-slot-detail"
                    class="rounded-lg bg-slate-100 px-2 py-1 text-xs font-bold text-slate-500 hover:bg-slate-200"
                    aria-label="Tutup detail slot"
                >
                    ✕
                </button>
            </div>
        </div>

        {{-- ====================================================== --}}
        {{-- START SCREEN — Clean Production MVP Driver Experience  --}}
        {{-- ====================================================== --}}
        <section id="start-panel" class="space-y-4 sm:space-y-5">
            {{-- Smart "Cari Mobil Saya" Reminder Card (shown when driver previously parked here) --}}
            <div
                id="last-parked-card"
                class="hidden rounded-2xl border border-teal-200 bg-teal-50/90 px-4 py-3.5 text-teal-950 shadow-xs"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-teal-700 text-white shadow-xs">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-6-5.33-6-10a6 6 0 1 1 12 0c0 4.67-6 10-6 10Z"/>
                                <circle cx="12" cy="11" r="2"/>
                            </svg>
                        </span>
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-wider text-teal-700">Cari Mobil Saya</p>
                            <p id="last-parked-text" class="text-sm font-extrabold text-teal-950">Slot —</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        id="clear-last-parked-btn"
                        class="rounded-xl bg-white px-3 py-1.5 text-xs font-bold text-teal-800 ring-1 ring-teal-200 hover:bg-teal-100"
                    >
                        Hapus
                    </button>
                </div>
            </div>
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-12 lg:items-stretch lg:gap-6">
                {{-- Live Availability Hero --}}
                <div class="relative flex flex-col justify-between overflow-hidden rounded-3xl bg-gradient-to-br from-[#1e2436] via-[#252b3b] to-[#1a2234] p-5 text-white shadow-xl shadow-[#1e2436]/15 ring-1 ring-white/10 sm:p-7 lg:col-span-7">
                    <div class="pointer-events-none absolute -right-14 -top-14 h-56 w-56 rounded-full bg-[#5664d2]/35 blur-3xl"></div>
                    <div class="pointer-events-none absolute -bottom-14 -left-14 h-44 w-44 rounded-full bg-[#1cbb8c]/25 blur-3xl"></div>

                    <div class="relative z-10">
                        <div class="flex items-center justify-between gap-2">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[11px] font-medium text-[#d7e4ec]">
                                <span class="h-1.5 w-1.5 rounded-full bg-[#1cbb8c] animate-pulse"></span>
                                Ketersediaan Real-Time
                            </span>
                            <span id="preview-updated-at" class="text-[11px] text-[#adb5bd] tabular-nums">Live</span>
                        </div>

                        <div class="mt-5 flex items-baseline gap-2.5 tabular-nums sm:mt-7">
                            <span id="hero-free-count" class="text-5xl font-extrabold leading-none tracking-tight text-white sm:text-6xl">—</span>
                            <span id="hero-total-count" class="text-sm font-medium text-[#adb5bd] sm:text-base">slot kosong</span>
                        </div>
                        <h1 class="mt-3 text-lg font-bold leading-snug text-white sm:text-2xl">
                            Panduan parkir otomatis langsung ke slot kosong terdekat.
                        </h1>
                        <p class="mt-1.5 max-w-md text-xs leading-relaxed text-[#cfd6e0] sm:text-sm">
                            Pilih gerbang masuk Anda, lalu peta langsung menampilkan jalur tercepat dan otomatis mengalihkan rute bila ada jalur terhalang.
                        </p>
                    </div>

                    {{-- Per-floor occupancy bars --}}
                    <div id="floor-summary-cards" class="relative z-10 mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-2 xl:grid-cols-3"></div>
                </div>

                {{-- Gate Selection Card --}}
                <div class="flex flex-col justify-between rounded-3xl bg-white p-5 shadow-[0_4px_20px_rgba(37,43,59,0.06)] sm:p-7 lg:col-span-5">
                    @if (count($gates) > 0)
                        <div class="space-y-5">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-wider text-[#74788d]">Pilih Gerbang Masuk</p>
                                <p class="mt-1 text-xs text-[#8590a5]">Sesuaikan dengan pintu masuk tempat kendaraan Anda berada.</p>

                                <select id="gate-select" class="sr-only" aria-label="Gerbang masuk">
                                    @foreach ($gates as $gate)
                                        <option value="{{ $gate['code'] }}" @selected($gate['code'] === $defaultGate)>
                                            {{ $gate['code'] }}
                                        </option>
                                    @endforeach
                                </select>

                                <div id="gate-buttons" class="mt-3.5 grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-1">
                                    @foreach ($gates as $gate)
                                        <button
                                            type="button"
                                            data-gate-option="{{ $gate['code'] }}"
                                            class="gate-option-btn flex w-full items-center justify-between rounded-2xl border-2 px-4 py-3.5 text-left transition {{ $gate['code'] === $defaultGate ? 'border-[#5664d2] bg-[#5664d2]/[0.06]' : 'border-slate-200 bg-slate-50 hover:border-slate-300' }}"
                                        >
                                            <div class="flex items-center gap-3">
                                                <span class="flex h-10 w-10 items-center justify-center rounded-xl {{ $gate['code'] === $defaultGate ? 'bg-[#5664d2] text-white' : 'bg-white text-slate-500 ring-1 ring-slate-200' }}">
                                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-6-5.33-6-10a6 6 0 1 1 12 0c0 4.67-6 10-6 10Z"/>
                                                        <circle cx="12" cy="11" r="2"/>
                                                    </svg>
                                                </span>
                                                <div>
                                                    <span class="block text-sm font-bold text-[#1e2433]">{{ $gate['code'] === 'Entrance' ? 'Gerbang Utama' : $gate['code'] }}</span>
                                                    <span class="block text-xs text-[#74788d]">Pintu Masuk · {{ $gate['floor_code'] }}</span>
                                                </div>
                                            </div>
                                            <span class="gate-check flex h-5 w-5 items-center justify-center rounded-full {{ $gate['code'] === $defaultGate ? 'bg-[#5664d2] text-white' : 'border border-slate-300 bg-white text-transparent' }}">
                                                <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/>
                                                </svg>
                                            </span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            <div class="space-y-3 pt-1">
                                <button
                                    type="button"
                                    id="start-session-btn"
                                    class="tap-target flex h-14 w-full items-center justify-center gap-2 rounded-2xl bg-[#5664d2] px-5 text-[15px] font-bold text-white shadow-lg shadow-[#5664d2]/30 transition hover:bg-[#4552bd] active:scale-[0.985] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#5664d2] focus-visible:ring-offset-2 disabled:opacity-60"
                                >
                                    <span>Mulai Sesi Parkir</span>
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6"/>
                                    </svg>
                                </button>

                                <p class="text-center text-[11px] text-[#8590a5]">
                                    Gratis · Tanpa login · Otomatis update saat jalur berubah
                                </p>
                            </div>
                        </div>
                    @else
                        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                            Gerbang parkir belum tersedia saat ini. Silakan hubungi petugas di lokasi.
                        </div>
                    @endif

                    <div
                        id="start-error"
                        class="hidden mt-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-950 shadow-xs"
                        role="alert"
                    >
                        <div class="flex items-start gap-3">
                            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                                <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3a9 9 0 1 0 9 9"/>
                                </svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p id="start-error-text" class="font-bold text-amber-950"></p>
                                <div id="start-retry-row" class="hidden mt-1.5 flex items-center justify-between gap-2 text-[11px] text-amber-800">
                                    <span id="start-retry-countdown"></span>
                                    <button type="button" id="cancel-retry-btn" class="font-bold underline hover:text-amber-950">Batalkan</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- How it works strip (4 clear steps) --}}
            <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4 sm:gap-3">
                @foreach ([
                    ['1', 'Pilih Gerbang', 'Masuk lewat pintu sesuai lokasi Anda'],
                    ['2', 'Deteksi Mobil', 'Ukuran kendaraan dikenali otomatis'],
                    ['3', 'Ikuti Rute', 'Garis biru memandu ke slot kosong'],
                    ['4', 'Parkir Aman', 'Status slot diperbarui otomatis'],
                ] as [$num, $title, $desc])
                    <div class="flex items-start gap-2.5 rounded-2xl bg-white p-3.5 shadow-[0_2px_8px_rgba(37,43,59,0.04)]">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#5664d2]/10 text-[11px] font-extrabold text-[#5664d2]">{{ $num }}</span>
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-[#1e2433]">{{ $title }}</p>
                            <p class="mt-0.5 text-[11px] leading-snug text-[#74788d]">{{ $desc }}</p>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Live Floor Plan Preview BEFORE starting session --}}
            <div class="overflow-hidden rounded-3xl bg-white shadow-[0_4px_20px_rgba(37,43,59,0.06)]">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3.5 sm:px-6">
                    <div>
                        <h2 class="text-sm font-bold text-[#1e2433] sm:text-base">Denah Parkir Live</h2>
                        <p class="text-[11px] text-[#74788d]">Ketuk kotak slot untuk melihat ukuran dan status terbaru.</p>
                    </div>
                    <div id="preview-floor-tabs" class="flex flex-wrap items-center gap-1 rounded-2xl bg-slate-100 p-1"></div>
                </div>

                {{-- Filter chips --}}
                <div id="preview-filter-bar" class="flex flex-wrap items-center gap-1.5 border-b border-slate-100 bg-slate-50/70 px-4 py-2.5 sm:px-6">
                    <span class="mr-1 text-[11px] font-semibold text-[#74788d]">Filter:</span>
                    <button type="button" data-slot-filter="ALL" class="rounded-full bg-[#252b3b] px-3 py-1 text-[11px] font-bold text-white">Semua</button>
                    <button type="button" data-slot-filter="AVAILABLE" class="rounded-full bg-slate-100 px-3 py-1 text-[11px] font-bold text-slate-600">Kosong</button>
                    <button type="button" data-slot-filter="SMALL" class="rounded-full bg-slate-100 px-3 py-1 text-[11px] font-bold text-slate-600">Kecil (S)</button>
                    <button type="button" data-slot-filter="MEDIUM" class="rounded-full bg-slate-100 px-3 py-1 text-[11px] font-bold text-slate-600">Sedang (M)</button>
                    <button type="button" data-slot-filter="LARGE" class="rounded-full bg-slate-100 px-3 py-1 text-[11px] font-bold text-slate-600">Besar (L)</button>
                </div>

                <div class="bg-[#f1f5f9]">
                    <svg
                        id="preview-floor-map-svg"
                        viewBox="0 0 820 560"
                        class="block h-[300px] w-full sm:h-[380px] lg:h-[430px]"
                        role="img"
                        aria-label="Pratinjau denah parkir live"
                    ></svg>
                </div>

                <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1.5 border-t border-slate-100 bg-white px-4 py-2.5 text-[11px] font-semibold text-[#74788d]">
                    <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm border border-slate-600 bg-[#fef08a]"></span> L1 Kosong</span>
                    <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm border border-cyan-700 bg-[#22d3ee]"></span> L2 Kosong</span>
                    <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm border border-amber-500 bg-amber-100"></span> Dipesan</span>
                    <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm border border-slate-500 bg-slate-200"></span> Terisi</span>
                </div>
            </div>
        </section>

        {{-- ====================================================== --}}
        {{-- ACTIVE NAVIGATION — Stepper + Turn Banner + Live Map   --}}
        {{-- ====================================================== --}}
        <section id="session-panel" class="hidden pb-24 lg:pb-0">
            {{-- 4-Step IoT Progress Stepper --}}
            <div class="mb-3 flex items-center justify-between gap-2 rounded-2xl bg-white px-4 py-3 shadow-[0_2px_8px_rgba(37,43,59,0.04)]">
                @foreach ([
                    [1, 'Gerbang'],
                    [2, 'Deteksi Mobil'],
                    [3, 'Navigasi'],
                    [4, 'Selesai'],
                ] as [$num, $label])
                    <div data-iot-step="{{ $num }}" class="flex items-center gap-1.5 sm:gap-2">
                        <span data-step-dot class="flex h-5 w-5 items-center justify-center rounded-full bg-slate-200 text-[10px] font-bold text-slate-500">{{ $num }}</span>
                        <span data-step-label class="text-[10px] font-medium text-slate-400 sm:text-[11px]">{{ $label }}</span>
                    </div>
                    @if ($num < 4)
                        <span class="h-px flex-1 bg-slate-200"></span>
                    @endif
                @endforeach
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-12 lg:items-start lg:gap-5">
                {{-- Left / Main Column: Turn Banner + Spacious Map --}}
                <div class="space-y-3 lg:col-span-8">
                    {{-- Top Turn-by-Turn Instruction Bar --}}
                    <div id="turn-banner" class="rounded-3xl bg-[#252b3b] p-4 text-white shadow-lg sm:p-5">
                        <div class="flex items-center gap-3.5 sm:gap-4">
                            <div id="turn-icon-box" class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-[#1cbb8c] text-white shadow-sm sm:h-14 sm:w-14">
                                <svg id="turn-icon-svg" class="h-6 w-6 sm:h-7 sm:w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 19V5m0 0-6 6m6-6 6 6"/>
                                </svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2">
                                    <span id="status-badge" class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-[#d7e4ec]">
                                        <span id="status-dot" class="h-1.5 w-1.5 rounded-full bg-[#1cbb8c]"></span>
                                        <span id="status-label">Memuat</span>
                                    </span>
                                    <span id="revision-pill" class="hidden text-[10px] font-semibold text-[#adb5bd] tabular-nums"></span>
                                </div>
                                <h2 id="destination-heading" class="mt-1 truncate text-lg font-bold leading-snug text-white sm:text-2xl">
                                    Menyiapkan sesi…
                                </h2>
                                <p id="status-description" class="mt-0.5 text-xs text-[#adb5bd] sm:text-sm"></p>
                            </div>
                            <div id="distance-block" class="hidden shrink-0 rounded-2xl bg-white/10 px-3.5 py-2.5 text-center backdrop-blur">
                                <span id="distance-value" class="block text-base font-extrabold text-white tabular-nums sm:text-xl">—</span>
                                <span id="eta-value" class="block text-[9px] font-semibold text-[#86f2cf] tabular-nums">jarak</span>
                            </div>
                        </div>
                    </div>

                    {{-- Floor Transition Banner (Ramp) --}}
                    <div id="transition-banner" class="hidden rounded-2xl bg-[#fcb92c] px-4 py-3 text-[#2c2200] shadow-sm">
                        <div class="flex items-center gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-black/10">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 17 17 7m0 0H8m9 0v9"/>
                                </svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-bold sm:text-sm">Pindah Lantai melalui Ramp</p>
                                <p id="transition-text" class="truncate text-[11px] font-medium opacity-85 sm:text-xs"></p>
                            </div>
                        </div>
                    </div>

                    {{-- Blocked Edge Alert --}}
                    <div id="blocked-banner" class="hidden rounded-2xl border border-[#ff3d60]/30 bg-[#ff3d60]/10 px-4 py-2.5 text-xs text-[#9c1932] sm:text-sm">
                        <span class="font-bold">Jalur terhalang:</span>
                        <span id="blocked-edges-text"></span>
                    </div>

                    {{-- Center-Stage Interactive Map --}}
                    <div class="relative overflow-hidden rounded-3xl bg-white shadow-[0_4px_20px_rgba(37,43,59,0.08)]">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-3 py-2.5 sm:px-4">
                            <div id="floor-tabs" class="flex flex-wrap items-center gap-1 rounded-2xl bg-slate-100 p-1" role="tablist" aria-label="Pilih lantai"></div>

                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    id="wakelock-btn"
                                    class="hidden inline-flex h-8 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-2.5 text-[11px] font-semibold text-[#505d69] transition hover:text-[#5664d2]"
                                    title="Jaga layar tetap menyala"
                                >
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <rect x="6" y="2" width="12" height="20" rx="2"/>
                                        <path d="M12 18h.01"/>
                                    </svg>
                                    <span id="wakelock-label">Layar On</span>
                                </button>
                            </div>
                        </div>

                        <div id="session-filter-bar" class="flex flex-wrap items-center gap-1.5 border-b border-slate-100 bg-slate-50/70 px-3 py-2 sm:px-4">
                            <span class="mr-1 text-[10px] font-semibold text-[#74788d]">Filter:</span>
                            <button type="button" data-slot-filter="ALL" class="rounded-full bg-[#252b3b] px-2.5 py-0.5 text-[11px] font-bold text-white">Semua</button>
                            <button type="button" data-slot-filter="AVAILABLE" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-600">Kosong</button>
                            <button type="button" data-slot-filter="SMALL" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-600">S</button>
                            <button type="button" data-slot-filter="MEDIUM" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-600">M</button>
                            <button type="button" data-slot-filter="LARGE" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-600">L</button>
                        </div>

                        <div class="bg-[#f1f5f9]">
                            <svg
                                id="floor-map-svg"
                                viewBox="0 0 820 560"
                                class="block h-[310px] w-full sm:h-[390px] lg:h-[460px]"
                                role="img"
                                aria-label="Peta navigasi parkir indoor"
                            ></svg>
                        </div>

                        <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1.5 border-t border-slate-100 bg-white px-4 py-2.5 text-[11px] font-semibold text-[#74788d]">
                            <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-sky-600"></span> Anda</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-1 w-3.5 rounded-full bg-sky-600"></span> Rute</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-emerald-600"></span> Kosong</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-teal-700"></span> Tujuan</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-amber-500"></span> Ramp</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-1 w-3.5 rounded-full bg-red-600"></span> Blokir</span>
                        </div>
                    </div>
                </div>

                {{-- Right Sidebar Column on Desktop: Digital Ticket Pass, Status, Steps & Actions --}}
                <div class="space-y-3 lg:col-span-4">
                    {{-- Digital Parking Session Card --}}
                    <div class="overflow-hidden rounded-2xl bg-white shadow-[0_4px_16px_rgba(37,43,59,0.06)] ring-1 ring-slate-100">
                        <div class="flex items-center justify-between border-b border-dashed border-slate-200 bg-slate-50/70 px-4 py-2.5 text-[11px] font-semibold text-[#74788d]">
                            <span class="uppercase tracking-wider">Info Parkir Anda</span>
                            <span class="inline-flex items-center gap-1.5 tabular-nums">
                                <span id="live-dot" class="h-2 w-2 rounded-full bg-[#1cbb8c]"></span>
                                <span id="last-sync-label">Terhubung</span>
                            </span>
                        </div>
                        <div class="grid grid-cols-2 divide-x divide-slate-100 px-2 py-3 text-xs">
                            <div class="px-2.5">
                                <span class="block text-[10px] font-semibold uppercase tracking-wide text-[#8590a5]">Posisi Saat Ini</span>
                                <strong id="current-node-label" class="mt-0.5 block truncate text-sm font-extrabold text-[#1e2433]">—</strong>
                            </div>
                            <div class="px-2.5">
                                <span class="block text-[10px] font-semibold uppercase tracking-wide text-[#8590a5]">Kendaraan</span>
                                <span id="vehicle-meta" class="hidden"><strong id="vehicle-label" class="mt-0.5 block truncate text-sm font-extrabold text-[#1e2433]">—</strong></span>
                                <span id="vehicle-placeholder" class="mt-0.5 block text-xs font-medium text-[#8590a5]">Menunggu deteksi</span>
                            </div>
                        </div>
                        <div class="border-t border-slate-100 bg-slate-50/50 px-3 py-2.5">
                            <button
                                type="button"
                                id="copy-slot-btn"
                                class="hidden w-full items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-[#1e2433] transition hover:border-[#5664d2] hover:text-[#5664d2]"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                    <rect x="9" y="9" width="13" height="13" rx="2"/>
                                    <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>
                                </svg>
                                <span id="copy-slot-label">Salin Info Slot Parkir</span>
                            </button>
                        </div>
                    </div>

                    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-slate-200/80 bg-white/95 px-4 py-3 shadow-[0_-8px_24px_rgba(30,36,51,0.08)] backdrop-blur lg:static lg:rounded-2xl lg:border-0 lg:p-4 lg:shadow-[0_2px_8px_rgba(37,43,59,0.04)]">
                        <div class="mx-auto flex max-w-2xl items-center gap-2 lg:flex-col lg:items-stretch">
                            <button
                                type="button"
                                id="confirm-next-btn"
                                class="tap-target hidden h-12 flex-1 items-center justify-center gap-2 rounded-2xl bg-[#1cbb8c] px-4 text-sm font-bold text-white shadow-md shadow-[#1cbb8c]/25 transition hover:bg-[#17a37a] active:scale-[0.985] disabled:opacity-60 lg:flex-none"
                            >
                                <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/>
                                </svg>
                                <span id="confirm-next-label">Saya Tiba</span>
                            </button>

                            <div class="flex shrink-0 items-center gap-2 lg:w-full">
                                <button
                                    type="button"
                                    id="confirm-current-btn"
                                    class="hidden h-12 items-center justify-center rounded-2xl border border-slate-200 bg-slate-50 px-3.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-60 lg:flex-1"
                                    title="Perbarui posisi dan rute Anda"
                                >
                                    Perbarui Rute
                                </button>

                                <button
                                    type="button"
                                    id="end-session-btn"
                                    class="h-12 items-center justify-center rounded-2xl border border-red-200 bg-red-50 px-3.5 text-xs font-bold text-red-600 hover:bg-red-100 disabled:opacity-60 lg:flex-1"
                                >
                                    Selesai
                                </button>
                            </div>
                        </div>
                        <p id="action-feedback" class="mt-1.5 hidden text-center text-xs font-medium text-red-600"></p>
                    </div>

                    <button
                        type="button"
                        id="new-session-btn"
                        class="hidden tap-target h-12 w-full items-center justify-center rounded-2xl bg-[#5664d2] px-4 text-sm font-bold text-white shadow-md shadow-[#5664d2]/25 hover:bg-[#4552bd]"
                    >
                        Mulai Sesi Baru
                    </button>

                    <details class="group rounded-2xl bg-white shadow-[0_2px_8px_rgba(37,43,59,0.04)]" open>
                        <summary class="flex cursor-pointer list-none items-center justify-between px-4 py-3.5 text-sm font-bold text-[#1e2433]">
                            <span>Detail Langkah Rute</span>
                            <div class="flex items-center gap-2">
                                <span id="steps-count" class="text-xs font-medium text-[#74788d] tabular-nums"></span>
                                <svg class="h-4 w-4 text-[#74788d] transition group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                </svg>
                            </div>
                        </summary>
                        <div class="border-t border-slate-100 px-4 pb-4 pt-3">
                            <ol id="route-steps-list" class="space-y-2"></ol>
                            <p id="route-steps-empty" class="py-2 text-center text-xs text-[#74788d]">
                                Panduan arah akan muncul otomatis begitu kendaraan masuk gerbang.
                            </p>
                        </div>
                    </details>
                </div>
            </div>
        </section>
    </div>
@endsection
