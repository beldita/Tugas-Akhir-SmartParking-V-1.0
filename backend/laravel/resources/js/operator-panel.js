import {
    friendlySlotClass,
    friendlyStatusLabel,
    renderParkingFloorMap,
} from './parking-map';

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function showToast(el, message, isError = false) {
    if (!el) return;
    el.textContent = message;
    el.className = `fixed bottom-5 right-5 z-50 rounded-xl px-4 py-3 text-xs font-bold shadow-xl transition ${
        isError ? 'bg-[#ff3d60] text-white' : 'bg-[#252b3b] text-white'
    }`;
    el.classList.remove('hidden');
    window.clearTimeout(el._timer);
    el._timer = window.setTimeout(() => el.classList.add('hidden'), 3200);
}

export function initOperatorDashboard(root) {
    const svg = document.getElementById('operator-dashboard-map');
    const tabsEl = document.getElementById('operator-dashboard-floor-tabs');
    const detailEl = document.getElementById('operator-dashboard-slot-info');
    const topoScript = document.getElementById('operator-initial-topology');

    let topology = null;
    try {
        topology = topoScript ? JSON.parse(topoScript.textContent || '{}') : null;
    } catch {
        topology = null;
    }

    let selectedFloor = topology?.floors?.[0]?.code || null;

    function render() {
        if (!svg || !topology) return;
        const floors = topology.floors || [];
        if (!selectedFloor && floors.length > 0) selectedFloor = floors[0].code;

        if (tabsEl) {
            tabsEl.innerHTML = '';
            floors.forEach((f) => {
                const active = f.code === selectedFloor;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = `rounded-lg px-3 py-1.5 text-xs font-bold transition ${
                    active ? 'bg-[#5664d2] text-white shadow-xs' : 'text-[#505d69] hover:bg-slate-200/70'
                }`;
                btn.textContent = f.name || f.code;
                btn.addEventListener('click', () => {
                    selectedFloor = f.code;
                    render();
                });
                tabsEl.appendChild(btn);
            });
        }

        renderParkingFloorMap(svg, topology, selectedFloor, {
            onSlotClick: (slot) => {
                if (!detailEl) return;
                detailEl.classList.remove('hidden');
                detailEl.innerHTML = `
                    <span class="font-bold text-[#343a40]">Slot ${slot.code}</span>
                    <span class="text-[#74788d]">· ${friendlySlotClass(slot.slot_type)}</span>
                    <span class="text-[#74788d]">· ${slot.length_m ?? '—'}×${slot.width_m ?? '—'}m</span>
                    <span class="rounded-full px-2 py-0.5 text-[10px] font-bold ${
                        slot.status === 'AVAILABLE' ? 'bg-[#1cbb8c]/15 text-[#0f7a5a]' : (slot.status === 'RESERVED' ? 'bg-[#fcb92c]/20 text-[#926100]' : 'bg-slate-200 text-slate-700')
                    }">${friendlyStatusLabel(slot.status)}</span>
                `;
            },
        });
    }

    render();
}

export function initOperatorTopology(root) {
    const topoScript = document.getElementById('operator-topology-data');
    const nodesScript = document.getElementById('operator-nodes-data');
    const slotsScript = document.getElementById('operator-slots-data');
    const toastEl = document.getElementById('operator-toast');

    let topology = null;
    let dbNodes = [];
    let dbSlots = [];

    try {
        topology = topoScript ? JSON.parse(topoScript.textContent || '{}') : null;
        dbNodes = nodesScript ? JSON.parse(nodesScript.textContent || '[]') : [];
        dbSlots = slotsScript ? JSON.parse(slotsScript.textContent || '[]') : [];
    } catch {
        // Fallback safely
    }

    const svg = document.getElementById('operator-topology-map');
    const floorTabsEl = document.getElementById('op-floor-tabs');
    const dragCoordsEl = document.getElementById('op-drag-coords');
    const inspectorEmpty = document.getElementById('op-inspector-empty');
    const nodeInspector = document.getElementById('op-node-inspector');
    const slotInspector = document.getElementById('op-slot-inspector');

    let selectedFloor = topology?.floors?.[0]?.code || null;
    let selectedNodeCode = null;
    let selectedSlotCode = null;

    // Tab switching
    const tabButtons = root.querySelectorAll('[data-op-tab]');
    const tabPanels = root.querySelectorAll('[data-op-panel]');

    function switchTab(name) {
        tabButtons.forEach((btn) => {
            const active = btn.dataset.opTab === name;
            btn.className = `inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs font-bold transition whitespace-nowrap ${
                active
                    ? 'bg-[#5664d2] text-white shadow-sm shadow-[#5664d2]/25'
                    : 'bg-white text-[#505d69] ring-1 ring-[#eff2f7] hover:bg-[#f8f9fa]'
            }`;
        });
        tabPanels.forEach((panel) => {
            panel.classList.toggle('hidden', panel.dataset.opPanel !== name);
        });
        if (name === 'map') renderMap();
    }

    tabButtons.forEach((btn) => {
        btn.addEventListener('click', () => switchTab(btn.dataset.opTab));
    });

    // Slot search filter
    const slotSearch = document.getElementById('op-slot-search');
    if (slotSearch) {
        slotSearch.addEventListener('input', () => {
            const q = slotSearch.value.trim().toLowerCase();
            document.querySelectorAll('[data-slot-row]').forEach((row) => {
                const text = (row.dataset.slotRow || '').toLowerCase();
                row.classList.toggle('hidden', q !== '' && !text.includes(q));
            });
        });
    }

    function openNodeInspector(node) {
        if (!node) return;
        const dbNode = dbNodes.find((n) => n.code === node.code);
        if (!dbNode) return;

        selectedNodeCode = node.code;
        selectedSlotCode = null;
        inspectorEmpty?.classList.add('hidden');
        slotInspector?.classList.add('hidden');
        nodeInspector?.classList.remove('hidden');

        document.getElementById('insp-node-code').textContent = dbNode.code;
        document.getElementById('insp-node-floor').textContent = dbNode.floor_code;
        document.getElementById('insp-node-type').value = dbNode.type;
        document.getElementById('insp-node-x').value = node.x;
        document.getElementById('insp-node-y').value = node.y;
        nodeInspector.dataset.nodeId = dbNode.id;
        renderMap();
    }

    function openSlotInspector(slot) {
        if (!slot) return;
        const dbSlot = dbSlots.find((s) => s.code === slot.code);
        if (!dbSlot) return;

        selectedSlotCode = slot.code;
        selectedNodeCode = null;
        inspectorEmpty?.classList.add('hidden');
        nodeInspector?.classList.add('hidden');
        slotInspector?.classList.remove('hidden');

        document.getElementById('insp-slot-code').textContent = dbSlot.code;
        document.getElementById('insp-slot-anchor').textContent = dbSlot.anchor_code || '—';
        document.getElementById('insp-slot-length').value = dbSlot.length_m;
        document.getElementById('insp-slot-width').value = dbSlot.width_m;
        document.getElementById('insp-slot-type').value = dbSlot.slot_type || '';
        document.getElementById('insp-slot-status').value = dbSlot.status === 'RESERVED' ? 'AVAILABLE' : dbSlot.status;
        const types = (() => {
            try { return JSON.parse(dbSlot.vehicle_types || '[]').join(', '); } catch { return ''; }
        })();
        document.getElementById('insp-slot-vtypes').value = types;
        slotInspector.dataset.slotId = dbSlot.id;

        // Also show node coordinates if this slot has a matching node
        const ownNode = dbNodes.find((n) => n.code === dbSlot.code);
        const slotNodeHint = document.getElementById('insp-slot-coords');
        if (slotNodeHint) {
            slotNodeHint.textContent = ownNode
                ? `Posisi denah: (${ownNode.x}, ${ownNode.y}) · bisa langsung diseret pada peta.`
                : `Menempel pada node ${dbSlot.anchor_code}.`;
        }

        renderMap();
    }

    async function saveNodeCoords(node, coords) {
        const dbNode = dbNodes.find((n) => n.code === node.code);
        if (!dbNode) return;

        try {
            const res = await fetch(`/operator/nodes/${dbNode.id}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                body: JSON.stringify({
                    x: coords.x,
                    y: coords.y,
                    type: dbNode.type,
                }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(data.message || `HTTP ${res.status}`);

            // Update local state immediately
            dbNode.x = coords.x;
            dbNode.y = coords.y;
            if (data.topology) topology = data.topology;

            showToast(toastEl, `Posisi ${dbNode.code} disimpan → (${coords.x}, ${coords.y})`);
            if (selectedNodeCode === dbNode.code) {
                document.getElementById('insp-node-x').value = coords.x;
                document.getElementById('insp-node-y').value = coords.y;
            }
            renderMap();
        } catch (err) {
            showToast(toastEl, `Gagal menyimpan posisi: ${err.message}`, true);
            renderMap();
        }
    }

    // Inspector Save Node Form
    nodeInspector?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const nodeId = nodeInspector.dataset.nodeId;
        if (!nodeId) return;
        const payload = {
            type: document.getElementById('insp-node-type').value,
            x: parseFloat(document.getElementById('insp-node-x').value),
            y: parseFloat(document.getElementById('insp-node-y').value),
        };
        try {
            const res = await fetch(`/operator/nodes/${nodeId}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                body: JSON.stringify(payload),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(data.message || `HTTP ${res.status}`);

            const dbNode = dbNodes.find((n) => n.id === nodeId);
            if (dbNode) {
                dbNode.type = payload.type;
                dbNode.x = payload.x;
                dbNode.y = payload.y;
            }
            if (data.topology) topology = data.topology;
            showToast(toastEl, 'Simpang berhasil diperbarui & cache disegarkan.');
            renderMap();
        } catch (err) {
            showToast(toastEl, `Gagal: ${err.message}`, true);
        }
    });

    // Inspector Save Slot Form
    slotInspector?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const slotId = slotInspector.dataset.slotId;
        if (!slotId) return;
        const payload = {
            length_m: parseFloat(document.getElementById('insp-slot-length').value),
            width_m: parseFloat(document.getElementById('insp-slot-width').value),
            slot_type: document.getElementById('insp-slot-type').value || null,
            status: document.getElementById('insp-slot-status').value,
            vehicle_types: document.getElementById('insp-slot-vtypes').value,
        };
        try {
            const res = await fetch(`/operator/slots/${slotId}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                body: JSON.stringify(payload),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(data.message || `HTTP ${res.status}`);

            const dbSlot = dbSlots.find((s) => s.id === slotId);
            if (dbSlot) {
                dbSlot.length_m = payload.length_m;
                dbSlot.width_m = payload.width_m;
                dbSlot.slot_type = payload.slot_type;
                dbSlot.status = payload.status;
                dbSlot.vehicle_types = JSON.stringify(
                    payload.vehicle_types.split(',').map((t) => t.trim().toUpperCase()).filter(Boolean),
                );
            }
            if (data.topology) topology = data.topology;
            showToast(toastEl, 'Slot berhasil diperbarui & cache disegarkan.');
            renderMap();
        } catch (err) {
            showToast(toastEl, `Gagal: ${err.message}`, true);
        }
    });

    function renderMap() {
        if (!svg || !topology) return;
        const floors = topology.floors || [];
        if (!selectedFloor && floors.length > 0) selectedFloor = floors[0].code;

        if (floorTabsEl) {
            floorTabsEl.innerHTML = '';
            floors.forEach((f) => {
                const active = f.code === selectedFloor;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = `rounded-lg px-3 py-1.5 text-xs font-bold transition ${
                    active ? 'bg-[#252b3b] text-white shadow-xs' : 'text-[#505d69] hover:bg-slate-200/70'
                }`;
                btn.textContent = f.name || f.code;
                btn.addEventListener('click', () => {
                    selectedFloor = f.code;
                    renderMap();
                });
                floorTabsEl.appendChild(btn);
            });
        }

        renderParkingFloorMap(svg, topology, selectedFloor, {
            editableNodes: true,
            selectedNodeCode,
            selectedSlotCode,
            onNodeClick: openNodeInspector,
            onSlotClick: openSlotInspector,
            onNodeDragMove: (node, coords) => {
                if (dragCoordsEl) {
                    dragCoordsEl.textContent = `${node.code}: (${coords.x}, ${coords.y})`;
                    dragCoordsEl.classList.remove('hidden');
                }
            },
            onNodeDragEnd: (node, coords) => {
                if (dragCoordsEl) dragCoordsEl.classList.add('hidden');
                saveNodeCoords(node, coords);
            },
        });
    }

    // Default to Denah Live tab
    switchTab('map');
}
