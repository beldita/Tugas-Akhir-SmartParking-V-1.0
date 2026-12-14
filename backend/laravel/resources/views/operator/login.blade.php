<!doctype html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#252b3b">
    <title>Login Operator — Smart Parking IoT</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-white text-[#505d69] antialiased">
    <div class="grid min-h-screen grid-cols-1 lg:grid-cols-12">
        {{-- Left Column: White Auth Panel (Nazox 4/12 split-screen) --}}
        <div class="flex flex-col justify-between bg-white px-6 py-8 sm:px-12 lg:col-span-5 xl:col-span-4">
            <div class="flex items-center justify-between">
                <a href="{{ route('parking.navigate') }}" class="inline-flex items-center gap-2 text-xs font-semibold text-[#74788d] transition hover:text-[#5664d2]">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                    </svg>
                    <span>Kembali ke Web Pengemudi</span>
                </a>
            </div>

            <div class="mx-auto my-10 w-full max-w-sm">
                <div class="text-center">
                    <span class="mx-auto inline-flex h-12 w-12 items-center justify-center rounded-xl bg-[#5664d2] text-white shadow-md shadow-[#5664d2]/25">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M5 18V6h7a4 4 0 0 1 0 8H5"/>
                            <circle cx="18" cy="18" r="2.5"/>
                        </svg>
                    </span>
                    <h1 class="mt-4 text-xl font-bold text-[#343a40]">Selamat Datang Kembali!</h1>
                    <p class="mt-1 text-sm text-[#74788d]">Masuk untuk mengelola panel Smart Parking IoT.</p>
                </div>

                <form method="POST" action="{{ route('operator.login.submit') }}" class="mt-8 space-y-5">
                    @csrf

                    <div>
                        <label for="email" class="block text-xs font-semibold uppercase tracking-wide text-[#505d69]">Email Operator</label>
                        <div class="relative mt-1.5">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-[#5664d2]">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM12 14a7 7 0 0 0-7 7h14a7 7 0 0 0-7-7Z"/>
                                </svg>
                            </span>
                            <input
                                id="email"
                                name="email"
                                type="email"
                                value="{{ old('email') }}"
                                required
                                autofocus
                                autocomplete="email"
                                placeholder="operator@smartparking.local"
                                class="tap-target w-full rounded-lg border border-[#ced4da] bg-white pl-10 pr-4 text-sm text-[#343a40] placeholder:text-[#adb5bd] focus:border-[#5664d2] focus:outline-none focus:ring-2 focus:ring-[#5664d2]/15"
                            >
                        </div>
                        @error('email')
                            <p class="mt-1.5 text-xs font-medium text-[#ff3d60]" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password" class="block text-xs font-semibold uppercase tracking-wide text-[#505d69]">Kata Sandi</label>
                        <div class="relative mt-1.5">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-[#5664d2]">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="5" y="11" width="14" height="10" rx="2"/>
                                    <path stroke-linecap="round" d="M8 11V7a4 4 0 0 1 8 0v4"/>
                                </svg>
                            </span>
                            <input
                                id="password"
                                name="password"
                                type="password"
                                required
                                autocomplete="current-password"
                                placeholder="Masukkan kata sandi"
                                class="tap-target w-full rounded-lg border border-[#ced4da] bg-white pl-10 pr-4 text-sm text-[#343a40] placeholder:text-[#adb5bd] focus:border-[#5664d2] focus:outline-none focus:ring-2 focus:ring-[#5664d2]/15"
                            >
                        </div>
                        @error('password')
                            <p class="mt-1.5 text-xs font-medium text-[#ff3d60]" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex items-center justify-between">
                        <label class="inline-flex items-center gap-2 text-xs text-[#505d69]">
                            <input type="checkbox" name="remember" class="rounded border-[#ced4da] text-[#5664d2] focus:ring-[#5664d2]">
                            <span>Ingat saya</span>
                        </label>
                    </div>

                    <button
                        type="submit"
                        class="tap-target w-full rounded-lg bg-[#5664d2] px-5 text-sm font-semibold text-white shadow-md shadow-[#5664d2]/25 transition hover:bg-[#4552bd] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#5664d2] focus-visible:ring-offset-2"
                    >
                        Masuk ke Dashboard
                    </button>
                </form>
            </div>

            <div class="text-center text-xs text-[#74788d]">
                © {{ date('Y') }} Smart Parking IoT · Panel Operator
            </div>
        </div>

        {{-- Right Column: Dark Navy Visual Panel (Nazox 8/12 overlay) --}}
        <div class="relative hidden overflow-hidden bg-[#252b3b] lg:col-span-7 lg:flex lg:flex-col lg:justify-between xl:col-span-8">
            {{-- Decorative grid & radial glow --}}
            <div class="pointer-events-none absolute inset-0 opacity-20" style="background-image: radial-gradient(#8590a5 1px, transparent 1px); background-size: 28px 28px;"></div>
            <div class="pointer-events-none absolute -right-24 -top-24 h-96 w-96 rounded-full bg-[#5664d2]/30 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-24 -left-24 h-96 w-96 rounded-full bg-[#1cbb8c]/20 blur-3xl"></div>

            <div class="relative z-10 p-10">
                <span class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3.5 py-1.5 text-xs font-medium text-[#d7e4ec] backdrop-blur">
                    <span class="h-2 w-2 rounded-full bg-[#1cbb8c]"></span>
                    Sistem Manajemen Parkir Multi-Lantai
                </span>
            </div>

            <div class="relative z-10 max-w-xl px-10 pb-14">
                <h2 class="text-3xl font-bold leading-tight text-white xl:text-4xl">
                    Pantau sensor IoT & atur denah parkir dalam satu kendali terpusat.
                </h2>
                <p class="mt-4 text-sm leading-relaxed text-[#adb5bd]">
                    Kelola panjang & lebar slot, koordinat denah indoor, jarak ruas Dijkstra, pemetaan sensor ultrasonik/LDR, serta pantau riwayat revisi rute pengemudi secara langsung.
                </p>

                <div class="mt-8 grid grid-cols-3 gap-4">
                    <div class="rounded-xl border border-white/10 bg-white/5 p-4 backdrop-blur">
                        <span class="block text-lg font-bold text-white">A*</span>
                        <span class="mt-0.5 block text-xs text-[#adb5bd]">Pemilihan Slot</span>
                    </div>
                    <div class="rounded-xl border border-white/10 bg-white/5 p-4 backdrop-blur">
                        <span class="block text-lg font-bold text-white">Dijkstra</span>
                        <span class="mt-0.5 block text-xs text-[#adb5bd]">Rute Terpendek</span>
                    </div>
                    <div class="rounded-xl border border-white/10 bg-white/5 p-4 backdrop-blur">
                        <span class="block text-lg font-bold text-[#1cbb8c]">MQTT</span>
                        <span class="mt-0.5 block text-xs text-[#adb5bd]">Telemetri Sensor</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
