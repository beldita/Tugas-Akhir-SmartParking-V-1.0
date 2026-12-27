<!doctype html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#252b3b">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>@yield('title', 'Smart Parking')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-[#f1f5f7] text-[#2c3442] antialiased">
    <div class="flex min-h-screen w-full flex-col">
        {{-- Responsive top navigation bar --}}
        <header class="sticky top-0 z-30 border-b border-slate-200/70 bg-white/95 shadow-[0_2px_6px_rgba(37,43,59,0.04)] backdrop-blur">
            <div class="mx-auto flex h-14 w-full max-w-6xl items-center justify-between px-4 sm:h-16 sm:px-6 lg:px-8">
                <a href="{{ route('parking.navigate') }}" class="flex items-center gap-2.5 focus:outline-none">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#252b3b] text-white shadow-sm sm:h-9 sm:w-9">
                        <svg class="h-4 w-4 sm:h-5 sm:w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M6 18V6h6.5a3.75 3.75 0 0 1 0 7.5H6"/>
                        </svg>
                    </span>
                    <div class="leading-tight">
                        <span class="block text-[15px] font-bold tracking-tight text-[#1e2433] sm:text-base">Smart Parking</span>
                        <span class="hidden text-[11px] font-medium text-[#74788d] sm:block">Panduan Parkir Indoor</span>
                    </div>
                </a>

                <div class="flex items-center gap-2.5">
                    <span class="hidden items-center gap-1.5 rounded-full bg-[#1cbb8c]/10 px-3 py-1 text-[11px] font-semibold text-[#0f7a5a] sm:inline-flex">
                        <span class="h-1.5 w-1.5 rounded-full bg-[#1cbb8c] animate-pulse"></span>
                        Parkir Aktif
                    </span>
                    <a href="{{ route('operator.dashboard') }}"
                       class="inline-flex h-8 items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-600 transition hover:border-[#5664d2]/30 hover:bg-[#5664d2]/5 hover:text-[#5664d2] sm:h-9 sm:px-3.5">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                            <rect x="5" y="11" width="14" height="10" rx="2"/>
                            <path stroke-linecap="round" d="M8 11V7a4 4 0 0 1 8 0v4"/>
                        </svg>
                        <span>Staff</span>
                    </a>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-5 sm:px-6 sm:py-7 lg:px-8">
            @yield('content')
        </main>

        <footer class="mt-auto border-t border-slate-200/70 bg-white/80">
            <div class="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-2 px-4 py-4 text-[11px] text-[#74788d] sm:px-6 lg:px-8">
                <div class="flex items-center gap-2">
                    <span class="h-1.5 w-1.5 rounded-full bg-[#1cbb8c]"></span>
                    <span class="font-semibold text-[#343a40]">Smart Parking</span>
                    <span class="text-slate-300">·</span>
                    <span>Panduan Parkir Indoor Real-Time</span>
                </div>
                <span>Tanpa aplikasi · Akses anonim &amp; aman</span>
            </div>
        </footer>
    </div>
</body>
</html>
