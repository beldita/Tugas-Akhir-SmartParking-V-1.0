<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $title ?? 'Smart Parking' }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-950 text-slate-100 antialiased">
    <header class="border-b border-slate-800 bg-slate-950/90 backdrop-blur">
        <nav class="mx-auto flex max-w-7xl items-center justify-between px-5 py-4 sm:px-8">
            <a href="{{ route('driver.start') }}" class="flex items-center gap-3 font-bold tracking-wide"><span class="grid h-9 w-9 place-items-center rounded-xl bg-cyan-400 text-slate-950">P</span><span>SMART PARKING</span></a>
            <div class="flex items-center gap-3 text-sm text-slate-300">
                @auth
                    <a href="{{ route('operator.dashboard') }}" class="rounded-lg px-3 py-2 hover:bg-slate-800">Dashboard</a>
                    <form method="POST" action="{{ route('operator.logout') }}">@csrf<button class="rounded-lg border border-slate-700 px-3 py-2 hover:border-cyan-400 hover:text-cyan-300">Keluar</button></form>
                @else
                    <a href="{{ route('login') }}" class="rounded-lg border border-slate-700 px-3 py-2 hover:border-cyan-400 hover:text-cyan-300">Operator</a>
                @endauth
            </div>
        </nav>
    </header>
    <main class="mx-auto max-w-7xl px-5 py-8 sm:px-8">{{ $slot }}</main>
</body>
</html>
