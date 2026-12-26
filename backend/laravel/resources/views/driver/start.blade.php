<x-layouts.app title="Cari Parkir">
    <section class="grid items-center gap-10 lg:grid-cols-[1.1fr_.9fr]">
        <div>
            <p class="mb-4 inline-flex rounded-full border border-cyan-400/30 bg-cyan-400/10 px-3 py-1 text-sm font-medium text-cyan-300">Navigasi parkir dua lantai</p>
            <h1 class="max-w-xl text-4xl font-black tracking-tight sm:text-5xl">Temukan slot parkir yang sesuai.</h1>
            <p class="mt-5 max-w-xl text-lg leading-8 text-slate-300">Masukkan ukuran kendaraan. Sistem akan memilih slot yang kompatibel dan membuat rute dari pintu masuk secara otomatis.</p>
            <div class="mt-8 grid max-w-xl grid-cols-3 gap-3 text-sm"><div class="rounded-xl border border-slate-800 bg-slate-900 p-4"><b class="block text-cyan-300">Anonim</b><span class="text-slate-400">Tanpa akun</span></div><div class="rounded-xl border border-slate-800 bg-slate-900 p-4"><b class="block text-cyan-300">A*</b><span class="text-slate-400">Pilih slot</span></div><div class="rounded-xl border border-slate-800 bg-slate-900 p-4"><b class="block text-cyan-300">Dijkstra</b><span class="text-slate-400">Cari rute</span></div></div>
        </div>
        <section class="rounded-3xl border border-slate-800 bg-slate-900 p-6 shadow-2xl shadow-cyan-950/20 sm:p-8">
            <h2 class="text-xl font-bold">Detail kendaraan</h2><p class="mt-1 text-sm text-slate-400">Data hanya dipakai untuk sesi navigasi ini.</p>
            <form method="POST" action="{{ route('driver.session.store') }}" class="mt-6 space-y-5">@csrf
                <label class="block text-sm font-medium">Jenis kendaraan<select name="vehicle_type" class="mt-2 w-full rounded-xl border border-slate-700 bg-slate-800 p-3 text-base outline-none focus:border-cyan-400"><option value="CAR">Mobil</option></select></label>
                <div class="grid gap-5 sm:grid-cols-2"><label class="block text-sm font-medium">Panjang (meter)<input name="length_m" type="number" min="0.1" max="20" step="0.1" value="4.5" required class="mt-2 w-full rounded-xl border border-slate-700 bg-slate-800 p-3 text-base outline-none focus:border-cyan-400"></label><label class="block text-sm font-medium">Lebar (meter)<input name="width_m" type="number" min="0.1" max="10" step="0.1" value="2" required class="mt-2 w-full rounded-xl border border-slate-700 bg-slate-800 p-3 text-base outline-none focus:border-cyan-400"></label></div>
                <label class="block text-sm font-medium">Titik masuk<select name="origin_node_id" class="mt-2 w-full rounded-xl border border-slate-700 bg-slate-800 p-3 text-base outline-none focus:border-cyan-400"><option value="L1-ENTRY">Pintu masuk lantai 1</option></select></label>
                <button class="w-full rounded-xl bg-cyan-400 p-3 font-bold text-slate-950 transition hover:bg-cyan-300">Cari rute parkir <span aria-hidden="true">→</span></button>
            </form>
        </section>
    </section>
</x-layouts.app>
