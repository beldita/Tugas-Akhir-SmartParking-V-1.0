<!doctype html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#252b3b">
    <title>Sedang Pemeliharaan — Smart Parking IoT</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-full items-center justify-center bg-[#f1f5f7] p-4 antialiased">
    <main class="w-full max-w-md overflow-hidden rounded-3xl bg-white shadow-[0_20px_50px_rgba(37,43,59,0.12)]">
        <div class="relative bg-[#252b3b] px-6 py-8 text-center text-white">
            <div class="pointer-events-none absolute -right-10 -top-10 h-32 w-32 rounded-full bg-[#5664d2]/35 blur-2xl"></div>
            <div class="relative mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-[#fcb92c]/15 text-[#fcb92c] ring-1 ring-[#fcb92c]/30">
                <svg class="h-8 w-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>
                </svg>
            </div>
            <span class="mt-4 inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-[#fde68a]">
                <span class="h-1.5 w-1.5 rounded-full bg-[#fcb92c] animate-pulse"></span>
                Mode Pemeliharaan (503)
            </span>
            <h1 class="mt-3 text-xl font-extrabold tracking-tight text-white">
                Sistem Sedang Maintenance
            </h1>
        </div>

        <div class="space-y-5 px-6 py-6 text-center">
            <p class="text-sm leading-relaxed text-[#505d69]">
                {{ $maintenanceMessage ?? 'Sistem parkir sedang dalam pemeliharaan berkala. Silakan coba beberapa saat lagi.' }}
            </p>

            <button
                type="button"
                onclick="window.location.reload()"
                class="inline-flex h-12 w-full items-center justify-center gap-2 rounded-2xl bg-[#5664d2] px-5 text-sm font-bold text-white shadow-md shadow-[#5664d2]/25 transition hover:bg-[#4552bd]"
            >
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 0 0 4.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 0 1-15.357-2m15.357 2H15"/>
                </svg>
                <span>Cek Kembali</span>
            </button>

            <div class="border-t border-slate-100 pt-4 text-[11px] text-[#8590a5]">
                Smart Parking IoT ·
                <a href="{{ route('login') }}" class="font-semibold text-[#5664d2] hover:underline">Akses Operator</a>
            </div>
        </div>
    </main>
</body>
</html>
