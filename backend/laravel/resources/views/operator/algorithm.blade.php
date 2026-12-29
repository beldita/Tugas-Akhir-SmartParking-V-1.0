@extends('layouts.operator')

@section('title', 'Algoritma A* & Dijkstra — Operator Smart Parking IoT')
@section('page_title', 'Kontrol Parameter Algoritma A* & Dijkstra')

@section('breadcrumb')
    <a href="{{ route('operator.dashboard') }}" class="font-medium text-[#5664d2] hover:underline">Dashboard</a>
    <span class="mx-1.5">/</span>
    <span>Algoritma A* &amp; Dijkstra</span>
@endsection

@section('content')
    @php
        $initialTab = session('algo_tab', 'params');
        $metricLabels = [
            'manhattan' => 'Manhattan (|dx| + |dy|)',
            'euclidean' => 'Euclidean (√(dx² + dy²))',
            'zero' => 'Nol (0 · Nonaktif)',
        ];
        $graphModeLabels = [
            'auto' => 'Otomatis (Admissible)',
            'euclidean' => 'Selalu Euclidean',
            'zero' => 'Nol (Dijkstra Murni)',
        ];
    @endphp

    <div class="space-y-5" data-algo-tabs data-initial-tab="{{ $initialTab }}">
        {{-- Tab Navigation Header --}}
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-white p-3.5 shadow-[0_2px_4px_rgba(0,0,0,0.05)] sm:px-5">
            <div class="flex flex-wrap items-center gap-2 overflow-x-auto pb-1 sm:pb-0">
                <button type="button" data-algo-tab="params"
                        class="inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs font-bold transition whitespace-nowrap">
                    Parameter A* &amp; Dijkstra
                </button>
                <button type="button" data-algo-tab="edges"
                        class="inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs font-bold transition whitespace-nowrap">
                    Bobot Jarak Antar Titik ({{ $edges->count() }})
                </button>
                <button type="button" data-algo-tab="nodes"
                        class="inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs font-bold transition whitespace-nowrap">
                    Koordinat Heuristik Node ({{ $nodes->count() }})
                </button>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('parking.show') }}" target="_blank" rel="noopener"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-[#5664d2]/30 bg-[#5664d2]/[0.06] px-3 py-2 text-xs font-semibold text-[#5664d2] hover:bg-[#5664d2]/15 whitespace-nowrap">
                    Uji di Simulator ↗
                </a>
                <a href="{{ route('operator.dashboard') }}"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-[#eff2f7] bg-[#f8f9fa] px-3 py-2 text-xs font-semibold text-[#505d69] hover:bg-[#eff2f7] whitespace-nowrap">
                    ← Dashboard
                </a>
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-[#1cbb8c]/30 bg-[#1cbb8c]/10 px-4 py-3 text-sm font-medium text-[#0f7a5a]" role="status">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-[#ff3d60]/30 bg-[#ff3d60]/10 px-4 py-3 text-sm text-[#a61c36]" role="alert">
                <p class="font-semibold">Periksa kembali nilai yang dimasukkan:</p>
                <ul class="mt-1 list-disc pl-5 text-xs space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- TAB 1: PARAMETER A* & DIJKSTRA --}}
        <div data-algo-panel="params" class="space-y-5">
            {{-- Live Formula Summary Banner --}}
            <div class="rounded-2xl bg-[#252b3b] p-5 text-white shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-0.5 text-[10.5px] font-bold text-[#86f2cf]">
                            <span class="h-1.5 w-1.5 rounded-full bg-[#1cbb8c]"></span>
                            Rumus Aktif Real-Time
                        </span>
                        <h2 class="mt-2 text-base font-extrabold tracking-tight text-white">
                            A* Pemilihan Slot &amp; Dijkstra Rute Terpendek
                        </h2>
                        <p class="mt-1 font-mono text-xs text-[#cfd6e0]">
                            score(slot) = ({{ $params['astar_access_cost_weight'] }} × g) + ({{ $params['astar_heuristic_weight'] }} × h<sub>{{ $params['astar_heuristic_metric'] }}</sub>) + ({{ $params['astar_fit_penalty_weight'] }} × fit) + P<sub>res</sub>({{ $params['astar_reservation_penalty'] }})
                        </p>
                    </div>
                    <div class="grid grid-cols-2 gap-2 text-[11px] sm:flex sm:items-center">
                        <div class="rounded-xl bg-white/[0.07] px-3 py-2">
                            <span class="block text-[9.5px] uppercase tracking-wider text-[#adb5bd]">Heuristik Slot</span>
                            <strong class="font-bold text-white">{{ $metricLabels[$params['astar_heuristic_metric']] ?? $params['astar_heuristic_metric'] }}</strong>
                        </div>
                        <div class="rounded-xl bg-white/[0.07] px-3 py-2">
                            <span class="block text-[9.5px] uppercase tracking-wider text-[#adb5bd]">Mode Graf A*</span>
                            <strong class="font-bold text-white">{{ $graphModeLabels[$params['astar_graph_heuristic_mode']] ?? $params['astar_graph_heuristic_mode'] }}</strong>
                        </div>
                        <div class="rounded-xl bg-white/[0.07] px-3 py-2">
                            <span class="block text-[9.5px] uppercase tracking-wider text-[#adb5bd]">Skala Jarak Dijkstra</span>
                            <strong class="font-bold text-[#86f2cf] tabular-nums">×{{ $params['dijkstra_edge_multiplier'] }}</strong>
                        </div>
                    </div>
                </div>
            </div>

            <form method="POST" action="{{ route('operator.algorithm.params.update') }}" class="space-y-5">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
                    {{-- A* Slot Selection Parameters --}}
                    <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)] ring-1 ring-[#eff2f7]">
                        <div class="mb-4 border-b border-[#eff2f7] pb-3">
                            <span class="inline-flex rounded-full bg-[#5664d2]/12 px-2.5 py-0.5 text-[10px] font-bold uppercase text-[#5664d2]">Algoritma A*</span>
                            <h3 class="mt-1.5 text-[15px] font-bold text-[#343a40]">1. Parameter Pemilihan Slot (A*)</h3>
                            <p class="text-xs text-[#74788d]">Mengatur cara A* menghitung heuristik dan bobot skor setiap kandidat slot parkir.</p>
                        </div>

                        <div class="space-y-4">
                            <div>
                                <label class="block text-xs font-semibold text-[#505d69]">Metode Heuristik Pemilihan Slot (h)</label>
                                <select name="astar_heuristic_metric"
                                        class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs text-[#343a40] focus:border-[#5664d2] focus:outline-none">
                                    <option value="manhattan" @selected(old('astar_heuristic_metric', $params['astar_heuristic_metric']) === 'manhattan')>Manhattan Distance (|x₁ - x₂| + |y₁ - y₂|) — Default</option>
                                    <option value="euclidean" @selected(old('astar_heuristic_metric', $params['astar_heuristic_metric']) === 'euclidean')>Euclidean Distance (√((x₁ - x₂)² + (y₁ - y₂)²))</option>
                                    <option value="zero" @selected(old('astar_heuristic_metric', $params['astar_heuristic_metric']) === 'zero')>Nol (h = 0 · Tanpa heuristik koordinat)</option>
                                </select>
                            </div>

                            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                <div>
                                    <label class="block text-xs font-semibold text-[#505d69]">Bobot Biaya Akses (w<sub>g</sub>)</label>
                                    <input type="number" step="0.1" min="0" max="10" name="astar_access_cost_weight"
                                           value="{{ old('astar_access_cost_weight', $params['astar_access_cost_weight']) }}" required
                                           class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                                    <p class="mt-1 text-[10.5px] text-[#74788d]">Default: <code>1.0</code>. Makin besar makin memprioritaskan jarak tempuh terpendek.</p>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-[#505d69]">Bobot Heuristik (w<sub>h</sub>)</label>
                                    <input type="number" step="0.1" min="0" max="10" name="astar_heuristic_weight"
                                           value="{{ old('astar_heuristic_weight', $params['astar_heuristic_weight']) }}" required
                                           class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                                    <p class="mt-1 text-[10.5px] text-[#74788d]">Default: <code>1.0</code>. Set <code>0</code> untuk mematikan pengaruh heuristik.</p>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-[#505d69]">Bobot Penalti Fit Ukuran (w<sub>f</sub>)</label>
                                    <input type="number" step="0.1" min="0" max="10" name="astar_fit_penalty_weight"
                                           value="{{ old('astar_fit_penalty_weight', $params['astar_fit_penalty_weight']) }}" required
                                           class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                                    <p class="mt-1 text-[10.5px] text-[#74788d]">Default: <code>1.0</code>. Penalti selisih ukuran slot dengan ukuran kendaraan.</p>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-[#505d69]">Penalti Slot Direservasi</label>
                                    <input type="number" step="1" min="0" max="100000" name="astar_reservation_penalty"
                                           value="{{ old('astar_reservation_penalty', $params['astar_reservation_penalty']) }}" required
                                           class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                                    <p class="mt-1 text-[10.5px] text-[#74788d]">Default: <code>1000</code>. Penalti tambahan jika slot berstatus reserved.</p>
                                </div>
                            </div>
                        </div>
                    </section>

                    {{-- Dijkstra & Graph Search Parameters --}}
                    <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)] ring-1 ring-[#eff2f7]">
                        <div class="mb-4 border-b border-[#eff2f7] pb-3">
                            <span class="inline-flex rounded-full bg-[#1cbb8c]/15 px-2.5 py-0.5 text-[10px] font-bold uppercase text-[#0f7a5a]">Algoritma Dijkstra &amp; Graf</span>
                            <h3 class="mt-1.5 text-[15px] font-bold text-[#343a40]">2. Parameter Pencarian Graf &amp; Dijkstra</h3>
                            <p class="text-xs text-[#74788d]">Mengatur heuristik pencarian graf A* dan skala bobot jarak ruas untuk penentuan rute terpendek Dijkstra.</p>
                        </div>

                        <div class="space-y-4">
                            <div>
                                <label class="block text-xs font-semibold text-[#505d69]">Mode Heuristik Pencarian Graf A*</label>
                                <select name="astar_graph_heuristic_mode"
                                        class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs text-[#343a40] focus:border-[#5664d2] focus:outline-none">
                                    <option value="auto" @selected(old('astar_graph_heuristic_mode', $params['astar_graph_heuristic_mode']) === 'auto')>Otomatis Admissible (Euclidean jika ≤ jarak ruas, else 0) — Default</option>
                                    <option value="euclidean" @selected(old('astar_graph_heuristic_mode', $params['astar_graph_heuristic_mode']) === 'euclidean')>Selalu Euclidean (hypot dx, dy)</option>
                                    <option value="zero" @selected(old('astar_graph_heuristic_mode', $params['astar_graph_heuristic_mode']) === 'zero')>Nol (h = 0 · Pencarian graf identik Dijkstra)</option>
                                </select>
                                <p class="mt-1 text-[10.5px] text-[#74788d]">Mode <code>auto</code> menjamin biaya akses graf tetap optimal meski skala koordinat denah berbeda dari jarak meter.</p>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-[#505d69]">Pengali Bobot Jarak Ruas Dijkstra (Multiplier)</label>
                                <input type="number" step="0.05" min="0.05" max="10" name="dijkstra_edge_multiplier"
                                       value="{{ old('dijkstra_edge_multiplier', $params['dijkstra_edge_multiplier']) }}" required
                                       class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                                <p class="mt-1 text-[10.5px] text-[#74788d]">Default: <code>1.0</code>. Mengalikan seluruh nilai jarak <code>distance_m</code> antar titik saat dihitung Dijkstra. Untuk mengubah jarak tiap ruas secara spesifik, gunakan tab <strong>Bobot Jarak Antar Titik</strong>.</p>
                            </div>

                            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-xs text-[#505d69]">
                                <p class="font-bold text-[#1e2433]">Tips Kontrol Bobot Antar Titik (Dijkstra)</p>
                                <p class="mt-1 leading-relaxed">
                                    Untuk mengubah nilai jarak antar simpang (misalnya <code>ENTRY → N1</code>, <code>N1 → N2</code>, atau <code>L1-RAMP-UP → L2-RAMP-UP</code>) maupun menonaktifkan ruas tertentu, buka tab
                                    <button type="button" data-jump-algo-tab="edges" class="font-bold text-[#5664d2] hover:underline">Bobot Jarak Antar Titik</button>.
                                </p>
                            </div>
                        </div>
                    </section>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-white p-4 shadow-[0_2px_4px_rgba(0,0,0,0.05)] ring-1 ring-[#eff2f7]">
                    <p class="text-xs text-[#74788d]">Perubahan langsung dikirim ke engine FastAPI pada setiap pencarian rute berikutnya tanpa restart container.</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="submit" form="reset-algo-params-form"
                                onclick="return confirm('Kembalikan semua parameter algoritma A* & Dijkstra ke nilai default?')"
                                class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-50">
                            Reset Default
                        </button>
                        <button type="submit"
                                class="rounded-lg bg-[#5664d2] px-5 py-2.5 text-xs font-bold text-white shadow-sm shadow-[#5664d2]/25 hover:bg-[#4552bd]">
                            Simpan Parameter Algoritma
                        </button>
                    </div>
                </div>
            </form>

            <form id="reset-algo-params-form" method="POST" action="{{ route('operator.algorithm.params.reset') }}" class="hidden">
                @csrf
            </form>
        </div>

        {{-- TAB 2: BOBOT JARAK ANTAR TITIK (DIJKSTRA) --}}
        <div data-algo-panel="edges" class="hidden space-y-4">
            <form method="POST" action="{{ route('operator.algorithm.edges.update') }}" class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)] ring-1 ring-[#eff2f7]">
                @csrf
                @method('PUT')

                <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-[#eff2f7] pb-4">
                    <div>
                        <h2 class="text-[15px] font-bold text-[#343a40]">Bobot Jarak Antar Titik (Graf Dijkstra)</h2>
                        <p class="text-xs text-[#74788d]">Ubah jarak (meter) atau status aktif tiap ruas antar simpang/ramp/slot secara massal lalu klik Simpan.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="search" id="algo-edge-search" placeholder="Cari ruas (mis. N1, N8, RAMP)…"
                               class="rounded-lg border border-[#ced4da] bg-white px-3 py-1.5 text-xs focus:border-[#5664d2] focus:outline-none">
                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-[#eff2f7] bg-[#f8f9fa] px-2.5 py-1.5 text-[11px] font-semibold text-[#505d69]">
                            <input type="checkbox" id="algo-edge-corridor-only" class="rounded border-[#ced4da] text-[#5664d2]">
                            <span>Hanya koridor utama</span>
                        </label>
                        <button type="submit"
                                class="rounded-lg bg-[#1cbb8c] px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-[#17a37a]">
                            Simpan Semua Bobot Jarak
                        </button>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[620px] text-left text-xs">
                        <thead>
                            <tr class="border-b border-[#eff2f7] bg-[#f8f9fa] text-[11px] uppercase tracking-wider text-[#74788d]">
                                <th class="px-3 py-2.5 font-semibold">Kode Ruas</th>
                                <th class="px-3 py-2.5 font-semibold">Titik Asal → Tujuan</th>
                                <th class="px-3 py-2.5 font-semibold">Lantai</th>
                                <th class="px-3 py-2.5 font-semibold">Bobot Jarak (m)</th>
                                <th class="px-3 py-2.5 font-semibold text-center">Status Aktif</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#eff2f7]">
                            @foreach ($edges as $edge)
                                @php
                                    $isSlotSpur = $edge->from_type === 'SLOT' || $edge->to_type === 'SLOT';
                                @endphp
                                <tr class="hover:bg-[#f8f9fa]"
                                    data-algo-edge-row="{{ strtolower($edge->code.' '.$edge->from_code.' '.$edge->to_code.' '.$edge->from_floor.' '.$edge->to_floor) }}"
                                    data-is-slot-spur="{{ $isSlotSpur ? '1' : '0' }}">
                                    <td class="px-3 py-2 font-mono font-bold text-[#1e2433]">{{ $edge->code }}</td>
                                    <td class="px-3 py-2 text-[#505d69]">
                                        <span class="font-semibold text-[#1e2433]">{{ $edge->from_code }}</span>
                                        <span class="mx-1 text-slate-400">→</span>
                                        <span class="font-semibold text-[#1e2433]">{{ $edge->to_code }}</span>
                                        @if ($isSlotSpur)
                                            <span class="ml-1.5 rounded bg-slate-100 px-1.5 py-0.5 text-[9.5px] font-semibold text-slate-500">Slot</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-[#74788d]">
                                        {{ $edge->from_floor === $edge->to_floor ? $edge->from_floor : "{$edge->from_floor} → {$edge->to_floor}" }}
                                    </td>
                                    <td class="px-3 py-2">
                                        <input type="number" step="0.1" min="0.1" max="10000"
                                               name="edges[{{ $edge->id }}][distance_m]"
                                               value="{{ (float) $edge->distance_m }}" required
                                               class="w-24 rounded-lg border border-[#ced4da] bg-white px-2.5 py-1 text-xs font-bold tabular-nums text-[#1e2433] focus:border-[#5664d2] focus:outline-none">
                                    </td>
                                    <td class="px-3 py-2 text-center">
                                        <input type="checkbox" name="edges[{{ $edge->id }}][is_active]" value="1"
                                               @checked($edge->is_active)
                                               class="h-4 w-4 rounded border-[#ced4da] text-[#1cbb8c] focus:ring-[#1cbb8c]">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </form>
        </div>

        {{-- TAB 3: KOORDINAT HEURISTIK NODE (A*) --}}
        <div data-algo-panel="nodes" class="hidden space-y-4">
            <form method="POST" action="{{ route('operator.algorithm.nodes.update') }}" class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)] ring-1 ring-[#eff2f7]">
                @csrf
                @method('PUT')

                <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-[#eff2f7] pb-4">
                    <div>
                        <h2 class="text-[15px] font-bold text-[#343a40]">Koordinat Titik Heuristik (A*)</h2>
                        <p class="text-xs text-[#74788d]">Nilai koordinat <code>(x, y)</code> setiap node dipakai langsung oleh rumus heuristik Manhattan / Euclidean pada algoritma A*.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="search" id="algo-node-search" placeholder="Cari node (mis. ENTRY, N1, A)…"
                               class="rounded-lg border border-[#ced4da] bg-white px-3 py-1.5 text-xs focus:border-[#5664d2] focus:outline-none">
                        <button type="submit"
                                class="rounded-lg bg-[#5664d2] px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-[#4552bd]">
                            Simpan Semua Koordinat
                        </button>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[540px] text-left text-xs">
                        <thead>
                            <tr class="border-b border-[#eff2f7] bg-[#f8f9fa] text-[11px] uppercase tracking-wider text-[#74788d]">
                                <th class="px-3 py-2.5 font-semibold">Kode Node</th>
                                <th class="px-3 py-2.5 font-semibold">Tipe</th>
                                <th class="px-3 py-2.5 font-semibold">Lantai</th>
                                <th class="px-3 py-2.5 font-semibold">Koordinat X</th>
                                <th class="px-3 py-2.5 font-semibold">Koordinat Y</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#eff2f7]">
                            @foreach ($nodes as $node)
                                <tr class="hover:bg-[#f8f9fa]"
                                    data-algo-node-row="{{ strtolower($node->code.' '.$node->type.' '.$node->floor_code) }}">
                                    <td class="px-3 py-2 font-mono font-bold text-[#1e2433]">{{ $node->code }}</td>
                                    <td class="px-3 py-2">
                                        <span class="inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-700">{{ $node->type }}</span>
                                    </td>
                                    <td class="px-3 py-2 text-[#74788d]">{{ $node->floor_code }}</td>
                                    <td class="px-3 py-2">
                                        <input type="number" step="0.1" min="-10000" max="10000"
                                               name="nodes[{{ $node->id }}][x]"
                                               value="{{ (float) $node->x }}" required
                                               class="w-24 rounded-lg border border-[#ced4da] bg-white px-2.5 py-1 text-xs font-bold tabular-nums text-[#1e2433] focus:border-[#5664d2] focus:outline-none">
                                    </td>
                                    <td class="px-3 py-2">
                                        <input type="number" step="0.1" min="-10000" max="10000"
                                               name="nodes[{{ $node->id }}][y]"
                                               value="{{ (float) $node->y }}" required
                                               class="w-24 rounded-lg border border-[#ced4da] bg-white px-2.5 py-1 text-xs font-bold tabular-nums text-[#1e2433] focus:border-[#5664d2] focus:outline-none">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const root = document.querySelector('[data-algo-tabs]');
            if (!root) return;

            const tabs = root.querySelectorAll('[data-algo-tab]');
            const panels = root.querySelectorAll('[data-algo-panel]');

            function switchTab(name) {
                tabs.forEach((btn) => {
                    const active = btn.dataset.algoTab === name;
                    btn.className = `inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs font-bold transition whitespace-nowrap ${
                        active
                            ? 'bg-[#5664d2] text-white shadow-sm shadow-[#5664d2]/25'
                            : 'bg-white text-[#505d69] ring-1 ring-[#eff2f7] hover:bg-[#f8f9fa]'
                    }`;
                });
                panels.forEach((panel) => {
                    panel.classList.toggle('hidden', panel.dataset.algoPanel !== name);
                });
            }

            tabs.forEach((btn) => btn.addEventListener('click', () => switchTab(btn.dataset.algoTab)));
            root.querySelectorAll('[data-jump-algo-tab]').forEach((btn) => {
                btn.addEventListener('click', () => switchTab(btn.dataset.jumpAlgoTab));
            });

            switchTab(root.dataset.initialTab || 'params');

            // Edge search & corridor filter
            const edgeSearch = document.getElementById('algo-edge-search');
            const corridorOnly = document.getElementById('algo-edge-corridor-only');
            const filterEdges = () => {
                const q = (edgeSearch?.value || '').trim().toLowerCase();
                const onlyMain = Boolean(corridorOnly?.checked);
                document.querySelectorAll('[data-algo-edge-row]').forEach((row) => {
                    const matchQ = q === '' || (row.dataset.algoEdgeRow || '').includes(q);
                    const matchType = !onlyMain || row.dataset.isSlotSpur === '0';
                    row.classList.toggle('hidden', !(matchQ && matchType));
                });
            };
            edgeSearch?.addEventListener('input', filterEdges);
            corridorOnly?.addEventListener('change', filterEdges);

            // Node search filter
            const nodeSearch = document.getElementById('algo-node-search');
            nodeSearch?.addEventListener('input', () => {
                const q = nodeSearch.value.trim().toLowerCase();
                document.querySelectorAll('[data-algo-node-row]').forEach((row) => {
                    row.classList.toggle('hidden', q !== '' && !(row.dataset.algoNodeRow || '').includes(q));
                });
            });
        });
    </script>
@endsection
