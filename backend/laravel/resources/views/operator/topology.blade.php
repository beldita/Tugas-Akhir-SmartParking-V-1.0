@extends('layouts.operator')

@section('title', 'Parameter & Denah Parkir — Operator Smart Parking IoT')
@section('page_title', 'Editor Dinamis Denah & Parameter')

@section('breadcrumb')
    <a href="{{ route('operator.dashboard') }}" class="font-medium text-[#5664d2] hover:underline">Dashboard</a>
    <span class="mx-1.5">/</span>
    <span>Parameter & Denah</span>
@endsection

@section('content')
    <div class="space-y-5" data-operator-topology>
        {{-- Embedded live datasets for instant interactive map & drag-drop inspector --}}
        <script type="application/json" id="operator-topology-data">@json($topology)</script>
        <script type="application/json" id="operator-nodes-data">@json($nodes)</script>
        <script type="application/json" id="operator-slots-data">@json($slots)</script>

        {{-- Toast feedback for AJAX drag-drop & inspector saves --}}
        <div id="operator-toast" class="hidden" role="status" aria-live="polite"></div>

        {{-- Header & Tab Switcher --}}
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-white p-4 shadow-[0_2px_4px_rgba(0,0,0,0.05)] sm:p-5">
            <div class="flex flex-wrap items-center gap-2 overflow-x-auto pb-1 sm:pb-0">
                <button type="button" data-op-tab="map" class="inline-flex items-center gap-1.5 rounded-lg bg-[#5664d2] px-3.5 py-2 text-xs font-bold text-white shadow-sm shadow-[#5664d2]/25 whitespace-nowrap">
                    Denah Live
                </button>
                <button type="button" data-op-tab="slots" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-xs font-bold text-[#505d69] ring-1 ring-[#eff2f7] hover:bg-[#f8f9fa] whitespace-nowrap">
                    Slot ({{ $slots->count() }})
                </button>
                <button type="button" data-op-tab="edges" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-xs font-bold text-[#505d69] ring-1 ring-[#eff2f7] hover:bg-[#f8f9fa] whitespace-nowrap">
                    Ruas ({{ $edges->count() }})
                </button>
                <button type="button" data-op-tab="nodes" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-xs font-bold text-[#505d69] ring-1 ring-[#eff2f7] hover:bg-[#f8f9fa] whitespace-nowrap">
                    Simpang & Lantai ({{ $nodes->count() }})
                </button>
                <button type="button" data-op-tab="sensors" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-xs font-bold text-[#505d69] ring-1 ring-[#eff2f7] hover:bg-[#f8f9fa] whitespace-nowrap">
                    Sensor IoT ({{ $sensors->count() }})
                </button>
            </div>
            <a href="{{ route('operator.dashboard') }}"
               class="inline-flex items-center gap-1.5 rounded-lg border border-[#eff2f7] bg-[#f8f9fa] px-3.5 py-2 text-xs font-semibold text-[#505d69] hover:bg-[#eff2f7] whitespace-nowrap">
                ← Dashboard
            </a>
        </div>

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

        {{-- ====================================================== --}}
        {{-- TAB 1: INTERACTIVE LIVE MAP + DRAG & DROP INSPECTOR    --}}
        {{-- ====================================================== --}}
        <section data-op-panel="map" class="grid grid-cols-1 gap-5 xl:grid-cols-12">
            <div class="overflow-hidden rounded-xl bg-white shadow-[0_2px_4px_rgba(0,0,0,0.05)] xl:col-span-8">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#eff2f7] px-5 py-3.5">
                    <div>
                        <h2 class="text-[15px] font-bold text-[#343a40]">Denah Parkir Live</h2>
                        <p class="text-xs text-[#74788d]">Klik kotak slot untuk mengedit ukuran, kelas, atau status langsung (auto-refresh cache Redis).</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span id="op-drag-coords" class="hidden rounded-lg bg-[#252b3b] px-2.5 py-1 text-[11px] font-bold text-white tabular-nums"></span>
                        <div id="op-floor-tabs" class="flex items-center gap-1 rounded-lg bg-[#f1f5f7] p-1"></div>
                    </div>
                </div>
                <div class="bg-[#f1f5f9]">
                    <svg id="operator-topology-map" viewBox="0 0 820 560" class="block h-[420px] w-full sm:h-[520px] select-none touch-none" role="img" aria-label="Editor denah parkir drag and drop"></svg>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[#eff2f7] bg-white px-5 py-2.5 text-[11px] text-[#74788d]">
                    <div class="flex flex-wrap items-center gap-3 font-semibold">
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm border border-emerald-500 bg-emerald-50"></span> Kosong</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm border border-slate-400 bg-slate-100"></span> Terisi</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-[#252b3b] ring-1 ring-[#1cbb8c]"></span> Gerbang</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-[#475569]"></span> Simpang</span>
                    </div>
                    <span>Slot baru otomatis tampil</span>
                </div>
            </div>

            {{-- Right Side Quick Inspector --}}
            <aside class="space-y-4 xl:col-span-4">
                <div id="op-inspector-empty" class="rounded-xl border border-dashed border-[#ced4da] bg-white p-6 text-center shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-[#5664d2]/10 text-[#5664d2]">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 15l-2 5L9 9l11 4-5 2zm0 0l5 5"/>
                        </svg>
                    </div>
                    <h3 class="mt-3 text-sm font-bold text-[#343a40]">Pilih Elemen pada Denah</h3>
                    <p class="mt-1 text-xs leading-relaxed text-[#74788d]">
                        Klik <strong>kotak slot</strong> pada denah untuk langsung mengubah panjang, lebar, kelas, atau statusnya.<br>
                        Gunakan tab <strong>Slot</strong>, <strong>Ruas</strong>, <strong>Simpang &amp; Lantai</strong>, dan <strong>Sensor IoT</strong> untuk menambah atau mengatur elemen baru.
                    </p>
                </div>

                {{-- Quick Node Inspector --}}
                <form id="op-node-inspector" class="hidden space-y-3 rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                    <div class="flex items-center justify-between border-b border-[#eff2f7] pb-3">
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-[#5664d2]">Edit Simpang</p>
                            <h3 id="insp-node-code" class="text-base font-bold text-[#343a40]">—</h3>
                        </div>
                        <span id="insp-node-floor" class="rounded-full bg-[#f1f5f7] px-2.5 py-0.5 text-xs font-semibold text-[#505d69]">—</span>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-[#505d69]">Tipe Node</label>
                        <select id="insp-node-type" class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs text-[#343a40] focus:border-[#5664d2] focus:outline-none">
                            @foreach (['ENTRY', 'INTERSECTION', 'RAMP', 'SLOT'] as $type)
                                <option value="{{ $type }}">{{ $type }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-[#505d69]">Koordinat X</label>
                            <input type="number" step="0.5" id="insp-node-x" required class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#505d69]">Koordinat Y</label>
                            <input type="number" step="0.5" id="insp-node-y" required class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                        </div>
                    </div>
                    <button type="submit" class="w-full rounded-lg bg-[#5664d2] px-4 py-2.5 text-xs font-bold text-white transition hover:bg-[#4552bd]">
                        Simpan Perubahan Simpang
                    </button>
                </form>

                {{-- Quick Slot Inspector --}}
                <form id="op-slot-inspector" class="hidden space-y-3 rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                    <div class="flex items-center justify-between border-b border-[#eff2f7] pb-3">
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-[#1cbb8c]">Edit Slot Parkir</p>
                            <h3 id="insp-slot-code" class="text-base font-bold text-[#343a40]">—</h3>
                        </div>
                        <span class="text-xs text-[#74788d]">Anchor: <strong id="insp-slot-anchor" class="text-[#343a40]">—</strong></span>
                    </div>
                    <p id="insp-slot-coords" class="rounded-lg bg-[#f8f9fa] px-3 py-2 text-[11px] text-[#74788d]"></p>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-[#505d69]">Panjang (m)</label>
                            <input type="number" step="0.01" min="0.1" id="insp-slot-length" required class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#505d69]">Lebar (m)</label>
                            <input type="number" step="0.01" min="0.1" id="insp-slot-width" required class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-[#505d69]">Kelas Slot</label>
                            <select id="insp-slot-type" class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                                <option value="">—</option>
                                @foreach ($slotTypes as $st)
                                    <option value="{{ $st['code'] }}">{{ $st['code'] }} ({{ $st['label'] }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#505d69]">Status Fisik</label>
                            <select id="insp-slot-status" class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                                <option value="AVAILABLE">AVAILABLE</option>
                                <option value="OCCUPIED">OCCUPIED</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-[#505d69]">Tipe Kendaraan (koma)</label>
                        <input type="text" id="insp-slot-vtypes" placeholder="SMALL, MEDIUM" class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                    </div>
                    <button type="submit" class="w-full rounded-lg bg-[#1cbb8c] px-4 py-2.5 text-xs font-bold text-white transition hover:bg-[#17a37a]">
                        Simpan Perubahan Slot
                    </button>
                </form>
            </aside>
        </section>

        {{-- ====================================================== --}}
        {{-- TAB 2: SLOT PARKIR                                     --}}
        {{-- ====================================================== --}}
        <section data-op-panel="slots" class="hidden space-y-5">
            <div class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-[#eff2f7] pb-3">
                    <div>
                        <h2 class="text-[15px] font-bold text-[#343a40]">Parameter Slot Parkir</h2>
                        <p class="text-xs text-[#74788d]">Atur dimensi, kelas, status fisik, dan tipe kendaraan yang diizinkan.</p>
                    </div>
                    <input type="search" id="op-slot-search" placeholder="Cari kode slot / anchor…"
                           class="w-full rounded-lg border border-[#ced4da] bg-[#f8f9fa] px-3 py-1.5 text-xs focus:border-[#5664d2] focus:bg-white focus:outline-none sm:w-56">
                </div>

                <div class="space-y-3">
                    @foreach ($slots as $slot)
                        @php
                            $types = json_decode($slot->vehicle_types ?: '[]', true) ?: [];
                        @endphp
                        <form method="POST" action="{{ route('operator.slots.update', $slot->id) }}"
                              data-slot-row="{{ $slot->code }} {{ $slot->anchor_code }} {{ $slot->slot_type }} {{ $slot->status }}"
                              class="rounded-xl border border-[#eff2f7] bg-[#f8f9fa] p-4 transition hover:border-[#ced4da]">
                            @csrf
                            @method('PUT')
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="text-sm font-bold text-[#343a40]">{{ $slot->code }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $slot->status === 'AVAILABLE' ? 'bg-[#1cbb8c]/15 text-[#0f7a5a]' : 'bg-[#74788d]/15 text-[#505d69]' }}">
                                        {{ $slot->status }}
                                    </span>
                                </div>
                                <span class="text-xs text-[#74788d]">Anchor: <strong class="font-semibold text-[#505d69]">{{ $slot->anchor_code }}</strong></span>
                            </div>
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-6">
                                <div>
                                    <label class="block text-[11px] font-semibold text-[#505d69]">Panjang (m)</label>
                                    <input type="number" step="0.01" min="0.1" name="length_m" value="{{ $slot->length_m }}" required
                                           class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-[#505d69]">Lebar (m)</label>
                                    <input type="number" step="0.01" min="0.1" name="width_m" value="{{ $slot->width_m }}" required
                                           class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-[#505d69]">Kelas Slot</label>
                                    <select name="slot_type" class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                                        <option value="" @selected(!$slot->slot_type)>—</option>
                                        @foreach ($slotTypes as $st)
                                            <option value="{{ $st['code'] }}" @selected($slot->slot_type === $st['code'])>{{ $st['code'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-[#505d69]">Status</label>
                                    <select name="status" class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                                        <option value="AVAILABLE" @selected($slot->status === 'AVAILABLE')>AVAILABLE</option>
                                        <option value="OCCUPIED" @selected($slot->status === 'OCCUPIED')>OCCUPIED</option>
                                    </select>
                                </div>
                                <div class="col-span-2 sm:col-span-1">
                                    <label class="block text-[11px] font-semibold text-[#505d69]">Tipe (koma)</label>
                                    <input type="text" name="vehicle_types" value="{{ implode(', ', $types) }}" placeholder="SMALL, MEDIUM"
                                           class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                                </div>
                                <div class="col-span-2 flex items-end gap-1.5 sm:col-span-1">
                                    <button type="submit" class="flex-1 rounded-lg bg-[#5664d2] px-3 py-2 text-xs font-semibold text-white hover:bg-[#4552bd]">
                                        Simpan
                                    </button>
                                    <button type="submit" form="del-slot-{{ $slot->id }}" onclick="return confirm('Hapus slot {{ $slot->code }}?')"
                                            class="rounded-lg border border-red-200 bg-red-50 px-2.5 py-2 text-xs font-bold text-red-600 hover:bg-red-100" title="Hapus slot">
                                        ×
                                    </button>
                                </div>
                            </div>
                        </form>
                        <form id="del-slot-{{ $slot->id }}" method="POST" action="{{ route('operator.slots.delete', $slot->id) }}" class="hidden">@csrf @method('DELETE')</form>
                    @endforeach
                </div>

                {{-- Add new slot --}}
                <form method="POST" action="{{ route('operator.slots.store') }}" class="mt-5 rounded-xl border border-dashed border-[#5664d2]/40 bg-[#5664d2]/[0.03] p-4">
                    @csrf
                    <h3 class="text-xs font-bold uppercase tracking-wide text-[#5664d2]">+ Tambah Slot Baru</h3>
                    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-6">
                        <div>
                            <label class="block text-[11px] font-semibold text-[#505d69]">Kode Slot</label>
                            <input type="text" name="code" placeholder="L1-B02" required
                                   class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                        </div>
                        <div class="col-span-2 sm:col-span-1">
                            <label class="block text-[11px] font-semibold text-[#505d69]">Anchor Node</label>
                            <select name="anchor_node_id" required class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                                @foreach ($nodes as $n)
                                    <option value="{{ $n->id }}">{{ $n->code }} ({{ $n->floor_code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#505d69]">Panjang (m)</label>
                            <input type="number" step="0.01" min="0.1" name="length_m" value="5.0" required
                                   class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#505d69]">Lebar (m)</label>
                            <input type="number" step="0.01" min="0.1" name="width_m" value="2.8" required
                                   class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#505d69]">Kelas</label>
                            <select name="slot_type" required class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                                @foreach ($slotTypes as $st)
                                    <option value="{{ $st['code'] }}" @selected($st['code'] === 'MEDIUM')>{{ $st['code'] }} ({{ $st['label'] }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-end">
                            <button type="submit" class="w-full rounded-lg bg-[#252b3b] px-3 py-2 text-xs font-semibold text-white hover:bg-[#343a40]">
                                Tambah Slot
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </section>

        {{-- ====================================================== --}}
        {{-- TAB 3: RUAS & JARAK                                    --}}
        {{-- ====================================================== --}}
        <section data-op-panel="edges" class="hidden space-y-5">
            <div class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <div class="mb-4 border-b border-[#eff2f7] pb-3">
                    <h2 class="text-[15px] font-bold text-[#343a40]">Parameter Ruas Jalan (Dijkstra)</h2>
                    <p class="text-xs text-[#74788d]">Sesuaikan bobot jarak (meter) atau nonaktifkan ruas sementara.</p>
                </div>

                <form method="POST" action="{{ route('operator.edges.store') }}" class="mb-5 rounded-xl border border-dashed border-[#5664d2]/40 bg-[#5664d2]/[0.03] p-4">
                    @csrf
                    <h3 class="text-xs font-bold uppercase tracking-wide text-[#5664d2]">+ Tambah Ruas Jalan Baru</h3>
                    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-6">
                        <div>
                            <label class="block text-[11px] font-semibold text-[#505d69]">Dari Node</label>
                            <select name="from_node_id" required class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                                @foreach ($nodes as $n)
                                    <option value="{{ $n->id }}">{{ $n->code }} ({{ $n->floor_code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#505d69]">Ke Node</label>
                            <select name="to_node_id" required class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                                @foreach ($nodes as $n)
                                    <option value="{{ $n->id }}">{{ $n->code }} ({{ $n->floor_code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#505d69]">Jarak (m)</label>
                            <input type="number" step="0.1" min="0.1" name="distance_m" value="5" required
                                   class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-[#505d69]">Kode (opsional)</label>
                            <input type="text" name="code" placeholder="otomatis"
                                   class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                        </div>
                        <div class="flex items-end pb-2">
                            <label class="inline-flex items-center gap-1.5 text-xs font-medium text-[#505d69]">
                                <input type="checkbox" name="bidirectional" value="1" checked class="rounded border-[#ced4da] text-[#5664d2]">
                                <span>Dua arah</span>
                            </label>
                        </div>
                        <div class="flex items-end">
                            <button type="submit" class="w-full rounded-lg bg-[#252b3b] px-3 py-2 text-xs font-semibold text-white hover:bg-[#343a40]">
                                Tambah Ruas
                            </button>
                        </div>
                    </div>
                </form>

                <div class="grid grid-cols-1 gap-2.5 lg:grid-cols-2">
                    @foreach ($edges as $edge)
                        <form method="POST" action="{{ route('operator.edges.update', $edge->id) }}"
                              class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#eff2f7] bg-[#f8f9fa] px-3.5 py-3">
                            @csrf
                            @method('PUT')
                            <div>
                                <span class="block text-xs font-bold text-[#343a40]">{{ $edge->code }}</span>
                                <span class="block text-[11px] text-[#74788d]">{{ $edge->from_code }} → {{ $edge->to_code }}</span>
                            </div>
                            <div class="flex items-center gap-2.5">
                                <input type="number" step="0.01" min="0.1" name="distance_m" value="{{ $edge->distance_m }}" required
                                       class="w-20 rounded-lg border border-[#ced4da] bg-white px-2.5 py-1.5 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                                <label class="inline-flex items-center gap-1 text-xs text-[#505d69]">
                                    <input type="checkbox" name="is_active" value="1" @checked($edge->is_active) class="rounded border-[#ced4da] text-[#5664d2]">
                                    <span>Aktif</span>
                                </label>
                                <button type="submit" class="rounded-lg bg-[#5664d2] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#4552bd]">
                                    Simpan
                                </button>
                                <button type="submit" form="del-edge-{{ $edge->id }}" onclick="return confirm('Hapus ruas {{ $edge->code }}?')"
                                        class="rounded-lg border border-red-200 bg-red-50 px-2.5 py-1.5 text-xs font-bold text-red-600 hover:bg-red-100" title="Hapus ruas">
                                    ×
                                </button>
                            </div>
                        </form>
                        <form id="del-edge-{{ $edge->id }}" method="POST" action="{{ route('operator.edges.delete', $edge->id) }}" class="hidden">@csrf @method('DELETE')</form>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ====================================================== --}}
        {{-- TAB 4: SIMPANG & LANTAI                                --}}
        {{-- ====================================================== --}}
        <section data-op-panel="nodes" class="hidden space-y-5">
            <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
                <form method="POST" action="{{ route('operator.floors.store') }}" class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                    @csrf
                    <h3 class="text-sm font-bold text-[#343a40]">+ Tambah Lantai Baru</h3>
                    <div class="mt-3 grid grid-cols-3 gap-2.5">
                        <input type="text" name="code" placeholder="L2" required class="rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs">
                        <input type="text" name="name" placeholder="Lantai 2" required class="rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs">
                        <input type="number" name="level" value="2" required class="rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs tabular-nums">
                    </div>
                    <button type="submit" class="mt-3 rounded-lg bg-[#252b3b] px-4 py-2 text-xs font-semibold text-white hover:bg-[#343a40]">
                        Tambah Lantai
                    </button>
                </form>

                <form method="POST" action="{{ route('operator.nodes.store') }}" class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                    @csrf
                    <h3 class="text-sm font-bold text-[#343a40]">+ Tambah Simpang / Gerbang / Ramp</h3>
                    <div class="mt-3 grid grid-cols-2 gap-2.5 sm:grid-cols-5">
                        <input type="text" name="code" placeholder="N8" required class="rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs">
                        <select name="floor_id" required class="rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs">
                            @foreach ($floors as $f)
                                <option value="{{ $f->id }}">{{ $f->code }}</option>
                            @endforeach
                        </select>
                        <select name="type" required class="rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs">
                            @foreach (['INTERSECTION', 'ENTRY', 'RAMP', 'SLOT'] as $type)
                                <option value="{{ $type }}">{{ $type }}</option>
                            @endforeach
                        </select>
                        <input type="number" step="0.5" name="x" placeholder="X" value="5" required class="rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs tabular-nums">
                        <input type="number" step="0.5" name="y" placeholder="Y" value="5" required class="rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs tabular-nums">
                    </div>
                    <button type="submit" class="mt-3 rounded-lg bg-[#252b3b] px-4 py-2 text-xs font-semibold text-white hover:bg-[#343a40]">
                        Tambah Simpang
                    </button>
                </form>
            </div>

            <div class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <div class="mb-4 border-b border-[#eff2f7] pb-3">
                    <h2 class="text-[15px] font-bold text-[#343a40]">Daftar Lantai (Edit &amp; Hapus)</h2>
                </div>
                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($floors as $floor)
                        <form method="POST" action="{{ route('operator.floors.update', $floor->id) }}"
                              class="flex flex-wrap items-center gap-2 rounded-xl border border-[#eff2f7] bg-[#f8f9fa] p-3">
                            @csrf
                            @method('PUT')
                            <span class="w-10 text-xs font-extrabold text-[#5664d2]">{{ $floor->code }}</span>
                            <input type="text" name="name" value="{{ $floor->name }}" required class="min-w-0 flex-1 rounded-lg border border-[#ced4da] bg-white px-2.5 py-1.5 text-xs">
                            <input type="number" name="level" value="{{ $floor->level }}" required class="w-14 rounded-lg border border-[#ced4da] bg-white px-2 py-1.5 text-xs tabular-nums">
                            <button type="submit" class="rounded-lg bg-[#5664d2] px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-[#4552bd]">Simpan</button>
                            <button type="submit" form="del-floor-{{ $floor->id }}" onclick="return confirm('Hapus lantai {{ $floor->code }}?')"
                                    class="rounded-lg border border-red-200 bg-red-50 px-2.5 py-1.5 text-xs font-bold text-red-600 hover:bg-red-100">×</button>
                        </form>
                        <form id="del-floor-{{ $floor->id }}" method="POST" action="{{ route('operator.floors.delete', $floor->id) }}" class="hidden">@csrf @method('DELETE')</form>
                    @endforeach
                </div>
            </div>

            <div class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <div class="mb-4 border-b border-[#eff2f7] pb-3">
                    <h2 class="text-[15px] font-bold text-[#343a40]">Daftar Koordinat Denah Simpang</h2>
                    <p class="text-xs text-[#74788d]">Tip: Anda juga dapat menyeret titik langsung pada tab <strong>Denah Live</strong>.</p>
                </div>
                <div class="grid grid-cols-1 gap-2.5 lg:grid-cols-2">
                    @foreach ($nodes as $node)
                        <form method="POST" action="{{ route('operator.nodes.update', $node->id) }}"
                              class="grid grid-cols-2 items-end gap-2 rounded-xl border border-[#eff2f7] bg-[#f8f9fa] p-3 sm:grid-cols-6">
                            @csrf
                            @method('PUT')
                            <div class="col-span-2">
                                <span class="block text-xs font-bold text-[#343a40]">{{ $node->code }}</span>
                                <span class="block text-[11px] text-[#74788d]">{{ $node->floor_code }}</span>
                            </div>
                            <select name="type" class="rounded-lg border border-[#ced4da] bg-white px-1.5 py-1.5 text-[11px] focus:border-[#5664d2] focus:outline-none">
                                @foreach (['ENTRY', 'INTERSECTION', 'RAMP', 'SLOT'] as $type)
                                    <option value="{{ $type }}" @selected($node->type === $type)>{{ $type }}</option>
                                @endforeach
                            </select>
                            <input type="number" step="0.1" name="x" value="{{ $node->x }}" required aria-label="X"
                                   class="rounded-lg border border-[#ced4da] bg-white px-2 py-1.5 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                            <input type="number" step="0.1" name="y" value="{{ $node->y }}" required aria-label="Y"
                                   class="rounded-lg border border-[#ced4da] bg-white px-2 py-1.5 text-xs tabular-nums focus:border-[#5664d2] focus:outline-none">
                            <div class="flex gap-1">
                                <button type="submit" class="flex-1 rounded-lg bg-[#5664d2] px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-[#4552bd]">
                                    Simpan
                                </button>
                                <button type="submit" form="del-node-{{ $node->id }}" onclick="return confirm('Hapus simpang {{ $node->code }}?')"
                                        class="rounded-lg border border-red-200 bg-red-50 px-2 py-1.5 text-xs font-bold text-red-600 hover:bg-red-100" title="Hapus simpang">
                                    ×
                                </button>
                            </div>
                        </form>
                        <form id="del-node-{{ $node->id }}" method="POST" action="{{ route('operator.nodes.delete', $node->id) }}" class="hidden">@csrf @method('DELETE')</form>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ====================================================== --}}
        {{-- TAB 5: SENSOR IoT                                      --}}
        {{-- ====================================================== --}}
        <section data-op-panel="sensors" class="hidden space-y-5">
            <div class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <div class="mb-4 border-b border-[#eff2f7] pb-3">
                    <h2 class="text-[15px] font-bold text-[#343a40]">Pemetaan Sensor IoT</h2>
                    <p class="text-xs text-[#74788d]">Hubungkan kode sensor fisik (LDR / Ultrasonik) ke simpang, slot, atau kode ruas.</p>
                </div>

                <form method="POST" action="{{ route('operator.sensors.store') }}" class="mb-5 rounded-xl border border-dashed border-[#5664d2]/40 bg-[#5664d2]/[0.03] p-4">
                    @csrf
                    <h3 class="text-xs font-bold uppercase tracking-wide text-[#5664d2]">+ Tambah Sensor IoT Baru</h3>
                    <div class="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-5">
                        <input type="text" name="code" placeholder="LDR-B01" required class="rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs">
                        <select name="type" required class="rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs">
                            <option value="SLOT_OCCUPANCY">SLOT_OCCUPANCY (LDR)</option>
                            <option value="INTERSECTION_OBSTACLE">INTERSECTION_OBSTACLE (US)</option>
                            <option value="GATE_LENGTH">GATE_LENGTH (US Gerbang)</option>
                        </select>
                        <select name="node_id" class="rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs">
                            <option value="">Node: —</option>
                            @foreach ($nodes as $n)
                                <option value="{{ $n->id }}">{{ $n->code }}</option>
                            @endforeach
                        </select>
                        <select name="slot_id" class="rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs">
                            <option value="">Slot: —</option>
                            @foreach ($slots as $s)
                                <option value="{{ $s->id }}">{{ $s->code }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="rounded-lg bg-[#252b3b] px-3 py-2 text-xs font-semibold text-white hover:bg-[#343a40]">
                            Tambah Sensor
                        </button>
                    </div>
                </form>

                <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
                    @foreach ($sensors as $sensor)
                        @php
                            $mapped = json_decode($sensor->mapped_edge_codes ?: '[]', true) ?: [];
                        @endphp
                        <form method="POST" action="{{ route('operator.sensors.update', $sensor->id) }}"
                              class="rounded-xl border border-[#eff2f7] bg-[#f8f9fa] p-4">
                            @csrf
                            @method('PUT')
                            <div class="mb-3 flex items-center justify-between gap-2">
                                <span class="text-sm font-bold text-[#343a40]">{{ $sensor->code }}</span>
                                <span class="rounded-full bg-white px-2.5 py-0.5 text-[10px] font-semibold text-[#5664d2] ring-1 ring-[#eff2f7]">{{ $sensor->type }}</span>
                            </div>
                            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                <div>
                                    <label class="block text-[11px] font-semibold text-[#505d69]">Node</label>
                                    <select name="node_id" class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                                        <option value="">—</option>
                                        @foreach ($nodes as $n)
                                            <option value="{{ $n->id }}" @selected($sensor->node_id === $n->id)>{{ $n->code }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-[#505d69]">Slot</label>
                                    <select name="slot_id" class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-2 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                                        <option value="">—</option>
                                        @foreach ($slots as $s)
                                            <option value="{{ $s->id }}" @selected($sensor->slot_id === $s->id)>{{ $s->code }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-[11px] font-semibold text-[#505d69]">Ruas Dipantau (pisahkan koma)</label>
                                    <div class="mt-1 flex gap-2">
                                        <input type="text" name="mapped_edge_codes" value="{{ implode(', ', $mapped) }}" placeholder="L1-RAMP-L2-RAMP"
                                               class="flex-1 rounded-lg border border-[#ced4da] bg-white px-2.5 py-2 text-xs focus:border-[#5664d2] focus:outline-none">
                                        <button type="submit" class="rounded-lg bg-[#5664d2] px-4 py-2 text-xs font-semibold text-white hover:bg-[#4552bd]">
                                            Simpan
                                        </button>
                                        <button type="submit" form="del-sensor-{{ $sensor->id }}" onclick="return confirm('Hapus sensor {{ $sensor->code }} beserta riwayat event-nya?')"
                                                class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-bold text-red-600 hover:bg-red-100" title="Hapus sensor">
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                        <form id="del-sensor-{{ $sensor->id }}" method="POST" action="{{ route('operator.sensors.delete', $sensor->id) }}" class="hidden">@csrf @method('DELETE')</form>
                    @endforeach
                </div>
            </div>
        </section>
    </div>
@endsection
