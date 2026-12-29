<!doctype html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#252b3b">
    <title>@yield('title', 'Operator — Smart Parking IoT')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-[#f1f5f7] text-[#505d69] antialiased">
    {{-- Mobile overlay --}}
    <div id="admin-sidebar-backdrop" class="fixed inset-0 z-40 hidden bg-slate-900/50 backdrop-blur-[1px] lg:hidden"></div>

    {{-- Dark Left Sidebar (Nazox style) --}}
    <aside
        id="admin-sidebar"
        class="fixed inset-y-0 left-0 z-50 flex w-[240px] -translate-x-full flex-col bg-[#252b3b] text-[#8590a5] shadow-xl transition-transform duration-200 ease-out lg:translate-x-0"
    >
        {{-- Brand Logo --}}
        <div class="flex h-[70px] shrink-0 items-center justify-between border-b border-white/5 px-5">
            <a href="{{ route('operator.dashboard') }}" class="flex items-center gap-2.5 text-white">
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-[#5664d2] text-white shadow-sm">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M5 18V6h7a4 4 0 0 1 0 8H5"/>
                        <circle cx="18" cy="18" r="2.5"/>
                    </svg>
                </span>
                <div class="leading-tight">
                    <span class="block text-sm font-bold tracking-wide text-white">SMART PARKING</span>
                    <span class="block text-[10px] font-medium uppercase tracking-widest text-[#8590a5]">Admin Panel</span>
                </div>
            </a>
            <button
                type="button"
                id="admin-sidebar-close"
                class="rounded-lg p-1.5 text-[#8590a5] hover:bg-white/5 hover:text-white lg:hidden"
                aria-label="Tutup menu"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- Navigation --}}
        <nav class="flex-1 overflow-y-auto px-3 py-5 space-y-6" aria-label="Menu operator">
            <div>
                <p class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-wider text-[#6b768c]">Menu Utama</p>
                <div class="space-y-1">
                    <a href="{{ route('operator.dashboard') }}"
                       class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-[13.5px] font-medium transition {{ request()->routeIs('operator.dashboard') ? 'bg-[#2f374b] text-white' : 'text-[#8590a5] hover:bg-white/5 hover:text-[#d7e4ec]' }}">
                        <svg class="h-[18px] w-[18px] shrink-0 {{ request()->routeIs('operator.dashboard') ? 'text-[#5664d2]' : 'text-[#8590a5]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="3" width="7" height="7" rx="1.5"/>
                            <rect x="14" y="3" width="7" height="7" rx="1.5"/>
                            <rect x="14" y="14" width="7" height="7" rx="1.5"/>
                            <rect x="3" y="14" width="7" height="7" rx="1.5"/>
                        </svg>
                        <span>Dashboard IoT</span>
                    </a>

                    <a href="{{ route('operator.topology') }}"
                       class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-[13.5px] font-medium transition {{ request()->routeIs('operator.topology') ? 'bg-[#2f374b] text-white' : 'text-[#8590a5] hover:bg-white/5 hover:text-[#d7e4ec]' }}">
                        <svg class="h-[18px] w-[18px] shrink-0 {{ request()->routeIs('operator.topology') ? 'text-[#5664d2]' : 'text-[#8590a5]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 1 0 0 4m0-4a2 2 0 1 1 0 4m-6 8a2 2 0 1 0 0-4m0 4a2 2 0 1 1 0-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 1 0 0-4m0 4a2 2 0 1 1 0-4m0 4v2m0-6V4"/>
                        </svg>
                        <span>Parameter & Denah</span>
                    </a>

                    <a href="{{ route('operator.mqtt') }}"
                       class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-[13.5px] font-medium transition {{ request()->routeIs('operator.mqtt') ? 'bg-[#2f374b] text-white' : 'text-[#8590a5] hover:bg-white/5 hover:text-[#d7e4ec]' }}">
                        <svg class="h-[18px] w-[18px] shrink-0 {{ request()->routeIs('operator.mqtt') ? 'text-[#5664d2]' : 'text-[#8590a5]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.111 16.404a5.5 5.5 0 0 1 7.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/>
                        </svg>
                        <span>MQTT &amp; Device</span>
                    </a>

                    <a href="{{ route('operator.sensors-health') }}"
                       class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-[13.5px] font-medium transition {{ request()->routeIs('operator.sensors-health') ? 'bg-[#2f374b] text-white' : 'text-[#8590a5] hover:bg-white/5 hover:text-[#d7e4ec]' }}">
                        <svg class="h-[18px] w-[18px] shrink-0 {{ request()->routeIs('operator.sensors-health') ? 'text-[#5664d2]' : 'text-[#8590a5]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M22 12h-4l-3 9L9 3l-3 9H2"/>
                        </svg>
                        <span>Sensor &amp; LED</span>
                    </a>

                    <a href="{{ route('operator.settings') }}"
                       class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-[13.5px] font-medium transition {{ request()->routeIs('operator.settings') ? 'bg-[#2f374b] text-white' : 'text-[#8590a5] hover:bg-white/5 hover:text-[#d7e4ec]' }}">
                        <svg class="h-[18px] w-[18px] shrink-0 {{ request()->routeIs('operator.settings') ? 'text-[#5664d2]' : 'text-[#8590a5]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="3"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.01a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51h.01a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.01a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
                        </svg>
                        <span>Parameter Global</span>
                    </a>

                    <a href="{{ route('operator.algorithm') }}"
                       class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-[13.5px] font-medium transition {{ request()->routeIs('operator.algorithm*') ? 'bg-[#2f374b] text-white' : 'text-[#8590a5] hover:bg-white/5 hover:text-[#d7e4ec]' }}">
                        <svg class="h-[18px] w-[18px] shrink-0 {{ request()->routeIs('operator.algorithm*') ? 'text-[#5664d2]' : 'text-[#8590a5]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="5" cy="6" r="2.5"/>
                            <circle cx="19" cy="6" r="2.5"/>
                            <circle cx="12" cy="18" r="2.5"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 6h9M6.5 8.2 10.6 15.8M17.5 8.2 13.4 15.8"/>
                        </svg>
                        <span>Algoritma A* &amp; Dijkstra</span>
                    </a>
                </div>
            </div>

            <div>
                <p class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-wider text-[#6b768c]">Halaman Publik</p>
                <div class="space-y-1">
                    <a href="{{ route('parking.navigate') }}" target="_blank" rel="noopener"
                       class="flex items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-[13.5px] font-medium text-[#8590a5] transition hover:bg-white/5 hover:text-[#d7e4ec]">
                        <span class="flex items-center gap-3">
                            <svg class="h-[18px] w-[18px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5.447-2.724A1 1 0 0 1 3 16.382V5.618a1 1 0 0 1 1.447-.894L9 7m0 13 6-3m-6 3V7m6 10 4.553 2.276A1 1 0 0 0 21 18.382V7.618a1 1 0 0 0-.553-.894L15 4m0 13V4m0 0L9 7"/>
                            </svg>
                            <span>Web Pengemudi</span>
                        </span>
                        <svg class="h-3.5 w-3.5 opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14 21 3"/>
                        </svg>
                    </a>

                    <a href="{{ route('parking.show') }}" target="_blank" rel="noopener"
                       class="flex items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-[13.5px] font-medium text-[#8590a5] transition hover:bg-white/5 hover:text-[#d7e4ec]">
                        <span class="flex items-center gap-3">
                            <svg class="h-[18px] w-[18px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m14.752 11.168-3.197-2.132A1 1 0 0 0 10 9.87v4.263a1 1 0 0 0 1.555.832l3.197-2.132a1 1 0 0 0 0-1.664Z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                            </svg>
                            <span>Simulasi Sistem</span>
                        </span>
                        <svg class="h-3.5 w-3.5 opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14 21 3"/>
                        </svg>
                    </a>
                </div>
            </div>
        </nav>

        {{-- Sidebar Footer --}}
        <div class="border-t border-white/5 p-4 text-[11px] text-[#6b768c]">
            <div class="flex items-center gap-2 text-[#d7e4ec]">
                <span class="h-2 w-2 rounded-full bg-[#1cbb8c]"></span>
                <span class="font-medium">Smart Parking IoT</span>
            </div>
            <p class="mt-1">A* slot · Dijkstra rute · MQTT</p>
        </div>
    </aside>

    {{-- Main Content Shell --}}
    <div class="flex min-h-screen flex-col lg:pl-[240px]">
        {{-- White Topbar (Nazox style) --}}
        <header class="sticky top-0 z-30 flex h-[70px] items-center justify-between gap-4 bg-white px-4 shadow-[0_2px_4px_rgba(0,0,0,0.04)] sm:px-6">
            <div class="flex items-center gap-3">
                <button
                    type="button"
                    id="admin-sidebar-toggle"
                    class="rounded-lg p-2 text-[#505d69] hover:bg-[#f1f5f7] lg:hidden"
                    aria-label="Buka menu"
                >
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                <div class="hidden sm:flex items-center gap-2 rounded-full bg-[#f1f5f7] px-3.5 py-1.5 text-xs font-medium text-[#505d69]">
                    <span class="h-2 w-2 rounded-full bg-[#1cbb8c]"></span>
                    <span>Panel Operasional Parkir</span>
                </div>
            </div>

            <div class="flex items-center gap-3">
                @auth
                    <a href="{{ route('operator.profile') }}" class="flex items-center gap-2.5 rounded-lg px-2 py-1 transition hover:bg-[#f1f5f7]" title="Kelola profil & kata sandi">
                        <div class="hidden text-right sm:block">
                            <span class="block text-xs font-semibold text-[#343a40]">{{ Auth::user()->name }}</span>
                            <span class="block text-[11px] text-[#74788d]">{{ Auth::user()->email }}</span>
                        </div>
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-[#5664d2]/10 text-xs font-bold uppercase text-[#5664d2]">
                            {{ substr(Auth::user()->name, 0, 2) }}
                        </span>
                    </a>
                    <form method="POST" action="{{ route('operator.logout') }}">
                        @csrf
                        <button
                            type="submit"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-[#eff2f7] bg-[#f8f9fa] px-3 py-2 text-xs font-semibold text-[#505d69] transition hover:border-red-200 hover:bg-red-50 hover:text-red-700"
                        >
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0-4-4m4 4H7m6 4v1a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3V7a3 3 0 0 1 3-3h4a3 3 0 0 1 3 3v1"/>
                            </svg>
                            <span class="hidden sm:inline">Keluar</span>
                        </button>
                    </form>
                @endauth
            </div>
        </header>

        {{-- Page Body --}}
        <main class="flex-1 px-4 py-6 sm:px-6">
            {{-- Page Title / Breadcrumb Row --}}
            <div class="mb-5 flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-[15px] font-bold uppercase tracking-wide text-[#343a40]">
                    @yield('page_title', 'Dashboard')
                </h1>
                <div class="text-xs text-[#74788d]">
                    @yield('breadcrumb')
                </div>
            </div>

            @yield('content')
        </main>

        <footer class="border-t border-[#eff2f7] bg-white px-6 py-4 text-xs text-[#74788d]">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span>Smart Parking IoT · Panel Operator</span>
                <span>Akses terproteksi Laravel Auth</span>
            </div>
        </footer>
    </div>

    <script>
        (function () {
            const sidebar = document.getElementById('admin-sidebar');
            const backdrop = document.getElementById('admin-sidebar-backdrop');
            const openBtn = document.getElementById('admin-sidebar-toggle');
            const closeBtn = document.getElementById('admin-sidebar-close');
            if (!sidebar || !backdrop) return;
            const open = () => {
                sidebar.classList.remove('-translate-x-full');
                backdrop.classList.remove('hidden');
            };
            const close = () => {
                sidebar.classList.add('-translate-x-full');
                backdrop.classList.add('hidden');
            };
            openBtn?.addEventListener('click', open);
            closeBtn?.addEventListener('click', close);
            backdrop.addEventListener('click', close);
        })();
    </script>
</body>
</html>
