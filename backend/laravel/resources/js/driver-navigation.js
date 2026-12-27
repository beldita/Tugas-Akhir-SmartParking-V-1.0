import {
    friendlyNodeLabel,
    friendlySlotClass,
    friendlyStatusLabel,
    renderParkingFloorMap,
} from './parking-map';

const STORAGE_KEY = 'smart_parking_driver_session_v1';
const LAST_PARKED_KEY = 'smart_parking_last_parked_v1';
const BASE_POLL_MS = 3000;
const POLL_JITTER_MS = 500;
const MAX_BACKOFF_MS = 15000;
const QUEUE_RETRY_SECONDS = 5;

function formatTime(date = new Date()) {
    return date.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
}

function loadStoredSession() {
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        if (!raw) return null;
        const parsed = JSON.parse(raw);
        if (parsed && typeof parsed.id === 'string' && typeof parsed.token === 'string') {
            return parsed;
        }
    } catch {
        // Ignore storage errors (private mode / quota).
    }
    return null;
}

function saveStoredSession(session) {
    try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(session));
    } catch {
        // Ignore storage errors.
    }
}

function clearStoredSession() {
    try {
        window.localStorage.removeItem(STORAGE_KEY);
    } catch {
        // Ignore storage errors.
    }
}

const STATUS_META = {
    WAITING_FOR_MEASUREMENT: {
        label: 'Menunggu di Gerbang',
        badge: 'bg-sky-400/20 text-sky-200',
        dot: 'bg-sky-300 animate-pulse',
        iconBg: 'bg-sky-500',
        heading: 'Mendeteksi kendaraan Anda…',
        description: 'Silakan berhenti sejenak di gerbang masuk, sistem sedang menyiapkan slot terbaik.',
        step: 2,
    },
    PENDING: {
        label: 'Menyiapkan Rute',
        badge: 'bg-indigo-400/20 text-indigo-200',
        dot: 'bg-indigo-300 animate-pulse',
        iconBg: 'bg-[#5664d2]',
        heading: 'Mencari slot terbaik…',
        description: 'Sistem sedang memilih slot kosong terdekat untuk kendaraan Anda.',
        step: 2,
    },
    SUCCESS: {
        label: 'Navigasi Aktif',
        badge: 'bg-[#1cbb8c]/20 text-[#86f2cf]',
        dot: 'bg-[#1cbb8c]',
        iconBg: 'bg-[#1cbb8c]',
        heading: 'Rute tersedia',
        description: 'Ikuti garis biru pada denah menuju slot tujuan Anda.',
        step: 3,
    },
    NO_ROUTE: {
        label: 'Jalur Tertutup',
        badge: 'bg-rose-400/20 text-rose-200',
        dot: 'bg-rose-400',
        iconBg: 'bg-[#ff3d60]',
        heading: 'Belum ada slot terbuka',
        description: 'Rute akan diperbarui otomatis begitu jalur atau slot kembali kosong.',
        step: 3,
    },
    PLANNER_UNAVAILABLE: {
        label: 'Gangguan Koneksi',
        badge: 'bg-amber-400/20 text-amber-200',
        dot: 'bg-amber-300 animate-pulse',
        iconBg: 'bg-[#fcb92c]',
        heading: 'Mencoba menghubungkan ulang',
        description: 'Rute terakhir tetap tampil di layar Anda.',
        step: 3,
    },
    EXPIRED: {
        label: 'Berakhir',
        badge: 'bg-white/15 text-slate-200',
        dot: 'bg-slate-300',
        iconBg: 'bg-slate-500',
        heading: 'Sesi parkir berakhir',
        description: 'Mulai sesi baru jika Anda masih berada di area gerbang.',
        step: 4,
    },
    ENDED: {
        label: 'Selesai',
        badge: 'bg-[#1cbb8c]/20 text-[#86f2cf]',
        dot: 'bg-[#1cbb8c]',
        iconBg: 'bg-[#1cbb8c]',
        heading: 'Terima kasih telah parkir!',
        description: 'Sesi navigasi telah selesai.',
        step: 4,
    },
};

function computeTurnArrowPath(prevNode, currNode, nextNode) {
    if (!nextNode) {
        // Arrived checkmark
        return { d: 'm5 13 4 4L19 7', label: 'Tiba' };
    }
    if (nextNode.type === 'RAMP') {
        // Diagonal up ramp arrow
        return { d: 'M7 17 17 7m0 0H8m9 0v9', label: 'Ramp' };
    }
    if (!prevNode || !currNode) {
        // Straight up
        return { d: 'M12 19V5m0 0-6 6m6-6 6 6', label: 'Lurus' };
    }
    const v1x = Number(currNode.x) - Number(prevNode.x);
    const v1y = Number(currNode.y) - Number(prevNode.y);
    const v2x = Number(nextNode.x) - Number(currNode.x);
    const v2y = Number(nextNode.y) - Number(currNode.y);
    const cross = v1x * v2y - v1y * v2x;
    const dot = v1x * v2x + v1y * v2y;
    const mag = (Math.hypot(v1x, v1y) * Math.hypot(v2x, v2y)) || 1;
    const cos = dot / mag;

    if (cos < 0.72) {
        if (cross > 0) {
            // Turn left
            return { d: 'M17 19v-8a4 4 0 0 0-4-4H5m0 0 4-4M5 7l4 4', label: 'Belok Kiri' };
        }
        // Turn right
        return { d: 'M7 19v-8a4 4 0 0 1 4-4h8m0 0-4-4m4 4-4 4', label: 'Belok Kanan' };
    }
    return { d: 'M12 19V5m0 0-6 6m6-6 6 6', label: 'Lurus' };
}

export function initDriverNavigation(root) {
    const initialTopoScript = document.getElementById('initial-topology');
    let topology = null;
    try {
        topology = initialTopoScript ? JSON.parse(initialTopoScript.textContent || '{}') : null;
    } catch {
        topology = null;
    }

    const els = {
        startPanel: document.getElementById('start-panel'),
        sessionPanel: document.getElementById('session-panel'),
        gateSelect: document.getElementById('gate-select'),
        startBtn: document.getElementById('start-session-btn'),
        startError: document.getElementById('start-error'),
        startErrorText: document.getElementById('start-error-text'),
        startRetryRow: document.getElementById('start-retry-row'),
        startRetryCountdown: document.getElementById('start-retry-countdown'),
        cancelRetryBtn: document.getElementById('cancel-retry-btn'),
        floorSummaryCards: document.getElementById('floor-summary-cards'),
        heroFreeCount: document.getElementById('hero-free-count'),
        heroTotalCount: document.getElementById('hero-total-count'),
        previewUpdatedAt: document.getElementById('preview-updated-at'),
        previewFloorTabs: document.getElementById('preview-floor-tabs'),
        previewSvg: document.getElementById('preview-floor-map-svg'),
        previewFilterBar: document.getElementById('preview-filter-bar'),
        sessionFilterBar: document.getElementById('session-filter-bar'),
        slotDetailCard: document.getElementById('slot-detail-card'),
        slotDetailTitle: document.getElementById('slot-detail-title'),
        slotDetailBadge: document.getElementById('slot-detail-badge'),
        slotDetailMeta: document.getElementById('slot-detail-meta'),
        closeSlotDetail: document.getElementById('close-slot-detail'),
        turnIconBox: document.getElementById('turn-icon-box'),
        turnIconSvg: document.getElementById('turn-icon-svg'),
        stepperItems: document.querySelectorAll('[data-iot-step]'),
        connectionBanner: document.getElementById('connection-banner'),
        connectionMessage: document.getElementById('connection-message'),
        connectionMeta: document.getElementById('connection-meta'),
        revisionBanner: document.getElementById('revision-banner'),
        revisionBannerTitle: document.getElementById('revision-banner-title'),
        revisionBannerBody: document.getElementById('revision-banner-body'),
        dismissRevisionBanner: document.getElementById('dismiss-revision-banner'),
        statusBadge: document.getElementById('status-badge'),
        statusDot: document.getElementById('status-dot'),
        statusLabel: document.getElementById('status-label'),
        revisionPill: document.getElementById('revision-pill'),
        destinationHeading: document.getElementById('destination-heading'),
        statusDescription: document.getElementById('status-description'),
        distanceBlock: document.getElementById('distance-block'),
        distanceValue: document.getElementById('distance-value'),
        etaValue: document.getElementById('eta-value'),
        lastParkedCard: document.getElementById('last-parked-card'),
        lastParkedText: document.getElementById('last-parked-text'),
        clearLastParkedBtn: document.getElementById('clear-last-parked-btn'),
        copySlotBtn: document.getElementById('copy-slot-btn'),
        copySlotLabel: document.getElementById('copy-slot-label'),
        currentNodeLabel: document.getElementById('current-node-label'),
        vehicleMeta: document.getElementById('vehicle-meta'),
        vehiclePlaceholder: document.getElementById('vehicle-placeholder'),
        vehicleLabel: document.getElementById('vehicle-label'),
        liveDot: document.getElementById('live-dot'),
        lastSyncLabel: document.getElementById('last-sync-label'),
        wakeLockBtn: document.getElementById('wakelock-btn'),
        wakeLockLabel: document.getElementById('wakelock-label'),
        newSessionBtn: document.getElementById('new-session-btn'),
        transitionBanner: document.getElementById('transition-banner'),
        transitionText: document.getElementById('transition-text'),
        blockedBanner: document.getElementById('blocked-banner'),
        blockedEdgesText: document.getElementById('blocked-edges-text'),
        floorTabs: document.getElementById('floor-tabs'),
        svg: document.getElementById('floor-map-svg'),
        stepsCount: document.getElementById('steps-count'),
        stepsList: document.getElementById('route-steps-list'),
        stepsEmpty: document.getElementById('route-steps-empty'),
        confirmNextBtn: document.getElementById('confirm-next-btn'),
        confirmNextLabel: document.getElementById('confirm-next-label'),
        confirmCurrentBtn: document.getElementById('confirm-current-btn'),
        endSessionBtn: document.getElementById('end-session-btn'),
        actionFeedback: document.getElementById('action-feedback'),
    };

    let stored = loadStoredSession();
    let sessionData = null;
    let selectedFloor = null;
    let previewFloor = null;
    let activeSlotFilter = 'ALL';
    let manualFloorSelected = false;
    let lastRevisionNo = null;
    let pollTimer = null;
    let retryTimer = null;
    let backoffMs = BASE_POLL_MS;
    let wakeLockSentinel = null;
    let previousDriverFloor = null;
    let previousDriverPos = null;
    let topologyTick = 0;

    function syncGateButtons(selectedCode) {
        document.querySelectorAll('.gate-option-btn').forEach((btn) => {
            const active = btn.dataset.gateOption === selectedCode;
            btn.className = `gate-option-btn flex w-full items-center justify-between rounded-2xl border-2 px-4 py-3.5 text-left transition ${
                active
                    ? 'border-[#5664d2] bg-[#5664d2]/[0.06]'
                    : 'border-slate-200 bg-slate-50 hover:border-slate-300'
            }`;
            const check = btn.querySelector('.gate-check');
            if (check) {
                check.className = `gate-check flex h-5 w-5 items-center justify-center rounded-full ${
                    active ? 'bg-[#5664d2] text-white' : 'border border-slate-300 bg-white text-transparent'
                }`;
            }
        });
    }

    function syncFilterChips() {
        document.querySelectorAll('[data-slot-filter]').forEach((chip) => {
            const isActive = chip.dataset.slotFilter === activeSlotFilter;
            chip.className = `rounded-full px-3 py-1 text-[11px] font-bold transition ${
                isActive
                    ? 'bg-[#252b3b] text-white shadow-xs'
                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
            }`;
        });
    }

    function showSlotDetail(slot) {
        if (!els.slotDetailCard || !slot) return;
        const st = String(slot.status || 'AVAILABLE').toUpperCase();
        const badgeStyle = st === 'AVAILABLE'
            ? 'bg-emerald-100 text-emerald-800'
            : (st === 'RESERVED' ? 'bg-amber-100 text-amber-800' : 'bg-slate-200 text-slate-700');

        els.slotDetailTitle.textContent = `Slot ${slot.code}`;
        els.slotDetailBadge.textContent = friendlyStatusLabel(st);
        els.slotDetailBadge.className = `rounded-full px-2.5 py-0.5 text-[11px] font-bold ${badgeStyle}`;

        const dimText = slot.length_m && slot.width_m ? `${slot.length_m} × ${slot.width_m} m` : 'Ukuran standar';
        els.slotDetailMeta.textContent = `${friendlySlotClass(slot.slot_type)} · ${dimText}`;
        els.slotDetailCard.classList.remove('hidden');
    }

    function hideSlotDetail() {
        els.slotDetailCard?.classList.add('hidden');
    }

    // Bind filter chips
    document.querySelectorAll('[data-slot-filter]').forEach((chip) => {
        chip.addEventListener('click', () => {
            activeSlotFilter = chip.dataset.slotFilter || 'ALL';
            syncFilterChips();
            renderPreviewMap();
            if (sessionData) renderMap();
        });
    });
    syncFilterChips();

    els.closeSlotDetail?.addEventListener('click', hideSlotDetail);

    // Select gate from ?gate=... query param if present (QR deep link).
    const urlParams = new URLSearchParams(window.location.search);
    const gateParam = urlParams.get('gate');
    if (gateParam && els.gateSelect) {
        const option = Array.from(els.gateSelect.options).find((opt) => opt.value === gateParam);
        if (option) els.gateSelect.value = gateParam;
    }
    if (els.gateSelect) syncGateButtons(els.gateSelect.value);
    document.querySelectorAll('.gate-option-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!els.gateSelect) return;
            els.gateSelect.value = btn.dataset.gateOption;
            syncGateButtons(els.gateSelect.value);
        });
    });

    function computeJitteredDelay(base) {
        const jitter = Math.floor(Math.random() * POLL_JITTER_MS * 2) - POLL_JITTER_MS;
        return Math.max(1500, base + jitter);
    }

    function showConnectionError(message, meta) {
        els.connectionBanner.classList.remove('hidden');
        els.connectionMessage.textContent = message;
        els.connectionMeta.textContent = meta;
        els.liveDot.className = 'h-1.5 w-1.5 rounded-full bg-amber-500';
    }

    function clearConnectionError() {
        els.connectionBanner.classList.add('hidden');
        els.liveDot.className = 'h-1.5 w-1.5 rounded-full bg-emerald-500';
        els.lastSyncLabel.textContent = `Terhubung · ${formatTime()}`;
        backoffMs = BASE_POLL_MS;
    }

    function showActionFeedback(message, isError = true) {
        if (!message) {
            els.actionFeedback.classList.add('hidden');
            return;
        }
        els.actionFeedback.textContent = message;
        els.actionFeedback.className = `mx-auto mt-1.5 max-w-3xl text-center text-xs font-medium ${isError ? 'text-red-700' : 'text-teal-700'}`;
        els.actionFeedback.classList.remove('hidden');
    }

    function clearQueueRetry() {
        if (retryTimer) {
            window.clearInterval(retryTimer);
            retryTimer = null;
        }
        els.startRetryRow.classList.add('hidden');
    }

    function getFloorSlotCounts() {
        const nodesByCode = new Map((topology?.nodes || []).map((n) => [n.code, n]));
        const counts = new Map((topology?.floors || []).map((f) => [f.code, { floor: f, free: 0, total: 0 }]));

        (topology?.slots || []).forEach((slot) => {
            const ownNode = nodesByCode.get(slot.code);
            const node = (ownNode && ownNode.type === 'SLOT') ? ownNode : nodesByCode.get(slot.anchor_node_code);
            if (!node || !counts.has(node.floor_code)) return;
            const entry = counts.get(node.floor_code);
            entry.total += 1;
            if (slot.status === 'AVAILABLE') entry.free += 1;
        });

        return counts;
    }

    function renderFloorSummary() {
        if (!els.floorSummaryCards || !topology) return;
        const counts = getFloorSlotCounts();

        let totalFree = 0;
        let totalSlots = 0;
        els.floorSummaryCards.innerHTML = '';
        counts.forEach(({ floor, free, total }) => {
            totalFree += free;
            totalSlots += total;
            const pct = total > 0 ? Math.round(((total - free) / total) * 100) : 0;
            const barColor = free === 0 ? 'bg-[#ff3d60]' : (pct >= 70 ? 'bg-[#fcb92c]' : 'bg-[#1cbb8c]');
            const card = document.createElement('div');
            card.className = 'rounded-2xl border border-white/10 bg-white/[0.06] p-3 backdrop-blur';
            card.innerHTML = `
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-white">${floor.name || floor.code}</span>
                    <span class="text-xs font-bold tabular-nums ${free > 0 ? 'text-[#86f2cf]' : 'text-rose-300'}">${free}/${total}</span>
                </div>
                <span class="mt-0.5 block truncate text-[10px] text-[#adb5bd]">${free > 0 ? `${free} slot kosong` : 'Penuh'}</span>
                <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-white/10">
                    <div class="h-full rounded-full transition-all duration-500 ${barColor}" style="width: ${pct}%"></div>
                </div>
            `;
            els.floorSummaryCards.appendChild(card);
        });

        if (els.heroFreeCount) els.heroFreeCount.textContent = String(totalFree);
        if (els.heroTotalCount) els.heroTotalCount.textContent = `dari ${totalSlots} slot kosong`;
        if (els.previewUpdatedAt) els.previewUpdatedAt.textContent = `Live · ${formatTime()}`;

        renderPreviewMap();
    }

    function renderPreviewMap() {
        if (!els.previewSvg || !topology) return;
        const floors = topology.floors || [];
        const counts = getFloorSlotCounts();

        if (!previewFloor && floors.length > 0) {
            previewFloor = floors[0].code;
        }

        if (els.previewFloorTabs) {
            els.previewFloorTabs.innerHTML = '';
            floors.forEach((floor) => {
                const isActive = floor.code === previewFloor;
                const free = counts.get(floor.code)?.free ?? 0;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = `inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-[11px] font-bold transition ${
                    isActive ? 'bg-[#252b3b] text-white shadow-xs' : 'text-[#505d69] hover:bg-slate-100'
                }`;
                btn.textContent = `${floor.name || floor.code} · ${free} kosong`;
                btn.addEventListener('click', () => {
                    previewFloor = floor.code;
                    renderPreviewMap();
                });
                els.previewFloorTabs.appendChild(btn);
            });
        }

        renderParkingFloorMap(els.previewSvg, topology, previewFloor, {
            slotFilter: activeSlotFilter,
            driverView: true,
            onSlotClick: showSlotDetail,
        });
    }

    async function fetchTopology() {
        const res = await fetch('/api/parking/topology', {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        topology = await res.json();
        renderFloorSummary();
    }

    function renderFloorTabs() {
        const floors = topology?.floors || [];
        const counts = getFloorSlotCounts();
        const nodesByCode = new Map((topology?.nodes || []).map((n) => [n.code, n]));
        const currentNode = nodesByCode.get(sessionData?.current_node_code);
        const destSlot = (topology?.slots || []).find((s) => s.code === sessionData?.revision?.slot_code);
        const destOwn = destSlot ? nodesByCode.get(destSlot.code) : null;
        const destNode = (destOwn && destOwn.type === 'SLOT')
            ? destOwn
            : (destSlot ? nodesByCode.get(destSlot.anchor_node_code) : null);

        if (!selectedFloor && floors.length > 0) {
            selectedFloor = currentNode?.floor_code || floors[0].code;
        }

        els.floorTabs.innerHTML = '';
        floors.forEach((floor) => {
            const isActive = floor.code === selectedFloor;
            const free = counts.get(floor.code)?.free ?? 0;
            const isHere = currentNode?.floor_code === floor.code;
            const isDest = destNode?.floor_code === floor.code;

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.setAttribute('role', 'tab');
            btn.setAttribute('aria-selected', String(isActive));
            btn.className = `inline-flex items-center gap-1.5 rounded-xl px-2.5 py-1.5 text-[11px] font-bold transition ${
                isActive ? 'bg-[#252b3b] text-white shadow-xs' : 'text-[#505d69] hover:bg-slate-100'
            }`;

            const badge = isHere ? ' · Anda' : (isDest ? ' · Tujuan' : '');
            btn.textContent = `${floor.code} (${free})${badge}`;

            btn.addEventListener('click', () => {
                manualFloorSelected = true;
                selectedFloor = floor.code;
                renderFloorTabs();
                renderMap();
            });
            els.floorTabs.appendChild(btn);
        });
    }

    function renderMap() {
        const result = renderParkingFloorMap(els.svg, topology, selectedFloor, {
            blockedEdgeCodes: sessionData?.revision?.blocked_edge_codes || [],
            routeEdgeCodes: sessionData?.revision?.edge_codes || [],
            selectedSlotCode: sessionData?.revision?.slot_code || null,
            currentNodeCode: sessionData?.current_node_code || null,
            slotFilter: activeSlotFilter,
            driverView: true,
            previousDriverFloor,
            previousDriverPos,
            onSlotClick: showSlotDetail,
        });

        if (result) {
            previousDriverFloor = result.driverFloor;
            previousDriverPos = result.driverPos;
        }
    }

    function updateStepper(activeStep) {
        if (!els.stepperItems || els.stepperItems.length === 0) return;
        els.stepperItems.forEach((item) => {
            const num = Number(item.dataset.iotStep);
            const dot = item.querySelector('[data-step-dot]');
            const label = item.querySelector('[data-step-label]');
            if (num < activeStep) {
                if (dot) dot.className = 'flex h-5 w-5 items-center justify-center rounded-full bg-[#1cbb8c] text-[10px] font-bold text-white';
                if (dot) dot.textContent = '✓';
                if (label) label.className = 'text-[10px] font-semibold text-[#1cbb8c] sm:text-[11px]';
            } else if (num === activeStep) {
                if (dot) dot.className = 'flex h-5 w-5 items-center justify-center rounded-full bg-[#5664d2] text-[10px] font-bold text-white ring-4 ring-[#5664d2]/20';
                if (dot) dot.textContent = String(num);
                if (label) label.className = 'text-[10px] font-bold text-[#1e2433] sm:text-[11px]';
            } else {
                if (dot) dot.className = 'flex h-5 w-5 items-center justify-center rounded-full bg-slate-200 text-[10px] font-bold text-slate-500';
                if (dot) dot.textContent = String(num);
                if (label) label.className = 'text-[10px] font-medium text-slate-400 sm:text-[11px]';
            }
        });
    }

    function renderStepsAndActions() {
        const rev = sessionData?.revision;
        const steps = rev?.steps || [];
        const currentCode = sessionData?.current_node_code;
        const currentIndex = steps.findIndex((s) => s.code === currentCode);
        const isTerminal = sessionData?.status === 'EXPIRED' || sessionData?.status === 'ENDED';

        els.stepsList.innerHTML = '';

        if (steps.length === 0) {
            els.stepsEmpty.classList.remove('hidden');
            els.stepsCount.textContent = '';
            els.confirmNextBtn.classList.add('hidden');
            els.confirmCurrentBtn.classList.add('hidden');
            return;
        }

        els.stepsEmpty.classList.add('hidden');
        els.stepsCount.textContent = `${steps.length} titik`;

        steps.forEach((step, idx) => {
            const isPast = currentIndex !== -1 && idx < currentIndex;
            const isCurrent = step.code === currentCode;
            const isLast = idx === steps.length - 1;

            const li = document.createElement('li');
            li.className = `flex items-center gap-3 rounded-xl border px-3.5 py-2.5 transition ${
                isCurrent
                    ? 'border-sky-300 bg-sky-50'
                    : (isPast ? 'border-slate-100 bg-slate-50/60 opacity-70' : 'border-slate-200 bg-white')
            }`;

            const circleClass = isCurrent
                ? 'bg-sky-600 text-white'
                : (isPast ? 'bg-emerald-100 text-emerald-700' : (isLast ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-700'));

            const roleLabel = isCurrent
                ? 'Posisi Anda saat ini'
                : (isLast ? `Tujuan parkir${rev.slot_code ? ` · Slot ${rev.slot_code}` : ''}` : (step.type === 'RAMP' ? 'Ramp antar lantai' : 'Ikuti jalur ini'));

            li.innerHTML = `
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold tabular-nums ${circleClass}">
                    ${isPast ? '✓' : idx + 1}
                </span>
                <div class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold text-slate-900">${friendlyNodeLabel(step)}</span>
                    <span class="block text-xs text-slate-500">${step.floor_code} · ${roleLabel}</span>
                </div>
            `;
            els.stepsList.appendChild(li);
        });

        const nextStep = currentIndex !== -1 ? steps[currentIndex + 1] : null;
        if (!isTerminal && sessionData?.status === 'SUCCESS' && nextStep) {
            els.confirmNextBtn.classList.remove('hidden');
            els.confirmNextBtn.classList.add('inline-flex');
            els.confirmNextLabel.textContent = nextStep.code === steps[steps.length - 1]?.code && rev.slot_code
                ? `Saya Tiba di Slot ${rev.slot_code}`
                : `Sudah di ${nextStep.code}`;
            els.confirmNextBtn.dataset.nodeCode = nextStep.code;
            els.confirmCurrentBtn.classList.remove('hidden');
            els.confirmCurrentBtn.classList.add('inline-flex');
        } else if (!isTerminal && sessionData?.status === 'SUCCESS' && currentCode) {
            els.confirmNextBtn.classList.add('hidden');
            els.confirmNextBtn.classList.remove('inline-flex');
            els.confirmCurrentBtn.classList.remove('hidden');
            els.confirmCurrentBtn.classList.add('inline-flex');
        } else {
            els.confirmNextBtn.classList.add('hidden');
            els.confirmNextBtn.classList.remove('inline-flex');
            els.confirmCurrentBtn.classList.add('hidden');
            els.confirmCurrentBtn.classList.remove('inline-flex');
        }
    }

    function renderSession() {
        if (!sessionData) {
            els.startPanel.classList.remove('hidden');
            els.sessionPanel.classList.add('hidden');
            renderFloorSummary();
            return;
        }

        els.startPanel.classList.add('hidden');
        els.sessionPanel.classList.remove('hidden');

        const status = sessionData.status || 'WAITING_FOR_MEASUREMENT';
        const meta = STATUS_META[status] || STATUS_META.WAITING_FOR_MEASUREMENT;
        const rev = sessionData.revision;
        const isTerminal = status === 'EXPIRED' || status === 'ENDED';
        const nodesByCode = new Map((topology?.nodes || []).map((n) => [n.code, n]));

        updateStepper(meta.step || 2);

        els.statusBadge.className = `inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide ${meta.badge}`;
        els.statusDot.className = `h-1.5 w-1.5 rounded-full ${meta.dot}`;
        els.statusLabel.textContent = meta.label;
        if (els.turnIconBox) {
            els.turnIconBox.className = `flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl text-white shadow-sm sm:h-14 sm:w-14 ${meta.iconBg || 'bg-[#1cbb8c]'}`;
        }

        // Dynamic turn-by-turn arrow
        if (status === 'SUCCESS' && rev?.slot_code) {
            const steps = rev.steps || [];
            const currIdx = steps.findIndex((s) => s.code === sessionData.current_node_code);
            const prevNode = currIdx > 0 ? nodesByCode.get(steps[currIdx - 1].code) : null;
            const currNode = currIdx !== -1 ? nodesByCode.get(steps[currIdx].code) : null;
            const nextStep = currIdx !== -1 ? steps[currIdx + 1] : null;
            const nextNode = nextStep ? nodesByCode.get(nextStep.code) : null;

            const arrow = computeTurnArrowPath(prevNode, currNode, nextNode);
            if (els.turnIconSvg) {
                els.turnIconSvg.innerHTML = `<path d="${arrow.d}"/>`;
            }

            els.destinationHeading.textContent = `Slot ${rev.slot_code}`;
            els.statusDescription.textContent = nextNode
                ? (nextNode.type === 'RAMP' ? `Arahkan ke Ramp (${nextNode.code})` : `${arrow.label} menuju ${friendlyNodeLabel(nextNode)}`)
                : 'Anda telah tiba di slot tujuan. Silakan parkir dengan aman.';
        } else {
            if (els.turnIconSvg) {
                const iconPath = status === 'NO_ROUTE'
                    ? 'M6 18 18 6M6 6l12 12'
                    : (status === 'ENDED' ? 'm5 13 4 4L19 7' : 'M12 19V5m0 0-6 6m6-6 6 6');
                els.turnIconSvg.innerHTML = `<path d="${iconPath}"/>`;
            }
            els.destinationHeading.textContent = meta.heading;
            els.statusDescription.textContent = meta.description;
        }

        // Hide internal revision number from public drivers
        if (els.revisionPill) {
            els.revisionPill.classList.add('hidden');
        }

        if (rev?.total_cost_m !== null && rev?.total_cost_m !== undefined) {
            els.distanceValue.textContent = `${rev.total_cost_m} m`;
            if (els.etaValue) {
                const etaSec = Math.max(5, Math.round(Number(rev.total_cost_m) / 1.5));
                els.etaValue.textContent = `~${etaSec} dtk`;
            }
            els.distanceBlock.classList.remove('hidden');
        } else {
            els.distanceBlock.classList.add('hidden');
        }

        // Save last parked slot ("Cari Mobil Saya") & show 1-tap Copy button
        if (status === 'SUCCESS' && rev?.slot_code) {
            const destFloor = rev.steps?.[rev.steps.length - 1]?.floor_code || '';
            try {
                window.localStorage.setItem(LAST_PARKED_KEY, JSON.stringify({
                    slot: rev.slot_code,
                    floor: destFloor,
                    at: formatTime(),
                }));
            } catch {}
            if (els.copySlotBtn) {
                els.copySlotBtn.classList.remove('hidden');
                els.copySlotBtn.classList.add('inline-flex');
                els.copySlotBtn.dataset.copyText = `Parkir di Slot ${rev.slot_code}${destFloor ? ` (${destFloor})` : ''}`;
            }
        } else if (els.copySlotBtn) {
            els.copySlotBtn.classList.add('hidden');
            els.copySlotBtn.classList.remove('inline-flex');
        }

        const currentNode = nodesByCode.get(sessionData.current_node_code);
        els.currentNodeLabel.textContent = currentNode ? friendlyNodeLabel(currentNode) : (sessionData.current_node_code || '—');

        if (sessionData.length_m) {
            const vType = String(sessionData.vehicle_type || '').toUpperCase();
            const friendlyType = vType === 'LARGE' ? 'Mobil Besar' : (vType === 'SMALL' ? 'Mobil Kecil' : (vType || 'Kendaraan'));
            els.vehicleLabel.textContent = `${friendlyType} · ${sessionData.length_m} m`;
            els.vehicleMeta.classList.remove('hidden');
            els.vehiclePlaceholder?.classList.add('hidden');
        } else {
            els.vehicleMeta.classList.add('hidden');
            els.vehiclePlaceholder?.classList.remove('hidden');
        }

        // Ramp transition banner (driver-friendly wording without internal edge codes)
        const transitions = rev?.floor_transitions || [];
        if (transitions.length > 0 && status === 'SUCCESS') {
            els.transitionText.textContent = transitions
                .map((t) => `Menuju ${t.to_floor_code === 'L2' ? 'Lantai 2' : (t.to_floor_code === 'L1' ? 'Lantai 1' : t.to_floor_code)} melalui jalur Ramp`)
                .join(', ');
            els.transitionBanner.classList.remove('hidden');
        } else {
            els.transitionBanner.classList.add('hidden');
        }

        // Blocked edge banner (driver-friendly wording without internal graph edge codes)
        const blocked = Array.isArray(topology?.blocked_edge_codes)
            ? topology.blocked_edge_codes
            : (rev?.blocked_edge_codes || []);
        if (blocked.length > 0) {
            els.blockedEdgesText.textContent = 'Sebagian jalur sedang terhalang. Sistem otomatis mengarahkan Anda lewat jalur alternatif.';
            els.blockedBanner.classList.remove('hidden');
        } else {
            els.blockedBanner.classList.add('hidden');
        }

        // Detect revision update (without exposing technical Rev #)
        if (rev?.number && lastRevisionNo !== null && rev.number > lastRevisionNo) {
            els.revisionBannerTitle.textContent = 'Rute perjalanan diperbarui';
            els.revisionBannerBody.textContent = rev.slot_code
                ? `Tujuan Anda saat ini: Slot ${rev.slot_code} (${rev.total_cost_m ?? '—'} m).`
                : 'Silakan periksa arah terbaru pada peta.';
            els.revisionBanner.classList.remove('hidden');
        }
        if (rev?.number) {
            lastRevisionNo = rev.number;
        }

        if (currentNode && !manualFloorSelected) {
            selectedFloor = currentNode.floor_code;
        }

        els.newSessionBtn.classList.toggle('hidden', !isTerminal);
        els.newSessionBtn.classList.toggle('inline-flex', isTerminal);
        els.endSessionBtn.classList.toggle('hidden', isTerminal);
        els.endSessionBtn.classList.toggle('inline-flex', !isTerminal);

        renderFloorTabs();
        renderMap();
        renderStepsAndActions();
    }

    function scheduleNextPoll(delay = computeJitteredDelay(backoffMs)) {
        if (pollTimer) window.clearTimeout(pollTimer);
        if (document.hidden) return;
        pollTimer = window.setTimeout(poll, delay);
    }

    async function poll() {
        try {
            if (!stored) {
                await fetchTopology();
                clearConnectionError();
                scheduleNextPoll(computeJitteredDelay(8000));
                return;
            }

            const res = await fetch(`/api/parking/sessions/${stored.id}`, {
                headers: {
                    Accept: 'application/json',
                    Authorization: `Bearer ${stored.token}`,
                },
                cache: 'no-store',
            });

            if (res.status === 404) {
                clearStoredSession();
                stored = null;
                sessionData = null;
                lastRevisionNo = null;
                renderSession();
                scheduleNextPoll(computeJitteredDelay(8000));
                return;
            }

            if (!res.ok) throw new Error(`HTTP ${res.status}`);

            sessionData = await res.json();

            topologyTick += 1;
            if (!topology || topologyTick % 2 === 1) {
                await fetchTopology();
            }

            clearConnectionError();
            renderSession();

            if (sessionData.status === 'EXPIRED' || sessionData.status === 'ENDED') {
                if (pollTimer) window.clearTimeout(pollTimer);
                return;
            }

            scheduleNextPoll();
        } catch {
            backoffMs = Math.min(Math.round(backoffMs * 1.6), MAX_BACKOFF_MS);
            showConnectionError(
                'Koneksi terputus sementara.',
                `Rute terakhir tetap ditampilkan. Mencoba lagi dalam ${Math.round(backoffMs / 1000)} detik…`,
            );
            scheduleNextPoll(computeJitteredDelay(backoffMs));
        }
    }

    async function openSession() {
        clearQueueRetry();
        els.startError.classList.add('hidden');
        const gateCode = els.gateSelect?.value || root.dataset.defaultGate;
        if (!gateCode) return;

        els.startBtn.disabled = true;
        try {
            const res = await fetch('/api/parking/sessions', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify({ gate_code: gateCode }),
            });

            if (res.status === 409) {
                els.startErrorText.textContent = `Gerbang ${gateCode} sedang mengukur kendaraan di depan Anda.`;
                els.startError.classList.remove('hidden');
                els.startRetryRow.classList.remove('hidden');
                let remaining = QUEUE_RETRY_SECONDS;
                els.startRetryCountdown.textContent = `Mencoba otomatis dalam ${remaining} detik…`;
                retryTimer = window.setInterval(() => {
                    remaining -= 1;
                    if (remaining <= 0) {
                        clearQueueRetry();
                        openSession();
                    } else {
                        els.startRetryCountdown.textContent = `Mencoba otomatis dalam ${remaining} detik…`;
                    }
                }, 1000);
                return;
            }

            if (!res.ok) {
                const payload = await res.json().catch(() => ({}));
                throw new Error(payload.message || `Gagal membuka sesi (HTTP ${res.status})`);
            }

            const data = await res.json();
            stored = { id: data.id, token: data.token, gate_code: gateCode };
            saveStoredSession(stored);
            sessionData = data;
            lastRevisionNo = data.revision?.number ?? null;
            manualFloorSelected = false;
            previousDriverFloor = null;
            previousDriverPos = null;
            await fetchTopology().catch(() => {});
            renderSession();
            scheduleNextPoll();
        } catch (err) {
            els.startErrorText.textContent = err.message || 'Gagal menghubungi server.';
            els.startError.classList.remove('hidden');
        } finally {
            els.startBtn.disabled = false;
        }
    }

    async function confirmNode(nodeCode) {
        if (!stored || !nodeCode) return;
        showActionFeedback('');
        els.confirmNextBtn.disabled = true;
        els.confirmCurrentBtn.disabled = true;

        try {
            const res = await fetch(`/api/parking/sessions/${stored.id}/position`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    Authorization: `Bearer ${stored.token}`,
                },
                body: JSON.stringify({ node_code: nodeCode }),
            });

            if (!res.ok) {
                const payload = await res.json().catch(() => ({}));
                throw new Error(payload.message || `Gagal mengonfirmasi posisi (HTTP ${res.status})`);
            }

            sessionData = await res.json();
            manualFloorSelected = false;
            clearConnectionError();
            renderSession();
            showActionFeedback(`Posisi dikonfirmasi di ${nodeCode}.`, false);
            window.setTimeout(() => showActionFeedback(''), 2500);
        } catch (err) {
            showActionFeedback(err.message || 'Konfirmasi gagal. Periksa koneksi Anda.');
        } finally {
            els.confirmNextBtn.disabled = false;
            els.confirmCurrentBtn.disabled = false;
        }
    }

    async function endSession() {
        if (!stored) return;
        els.endSessionBtn.disabled = true;
        try {
            await fetch(`/api/parking/sessions/${stored.id}`, {
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    Authorization: `Bearer ${stored.token}`,
                },
            });
        } catch {
            // Clear local session regardless.
        } finally {
            clearStoredSession();
            stored = null;
            sessionData = null;
            lastRevisionNo = null;
            manualFloorSelected = false;
            previousDriverFloor = null;
            previousDriverPos = null;
            els.endSessionBtn.disabled = false;
            releaseWakeLock();
            renderSession();
            scheduleNextPoll(computeJitteredDelay(8000));
        }
    }

    async function toggleWakeLock() {
        if (!('wakeLock' in navigator)) return;
        if (wakeLockSentinel) {
            await releaseWakeLock();
            return;
        }
        try {
            wakeLockSentinel = await navigator.wakeLock.request('screen');
            els.wakeLockLabel.textContent = 'Layar dijaga menyala';
            wakeLockSentinel.addEventListener('release', () => {
                wakeLockSentinel = null;
                els.wakeLockLabel.textContent = 'Jaga layar menyala';
            });
        } catch {
            // Ignore permission/battery denial.
        }
    }

    async function releaseWakeLock() {
        if (wakeLockSentinel) {
            try { await wakeLockSentinel.release(); } catch {}
            wakeLockSentinel = null;
        }
        if (els.wakeLockLabel) els.wakeLockLabel.textContent = 'Jaga layar menyala';
    }

    // Bind events
    els.startBtn?.addEventListener('click', openSession);
    els.cancelRetryBtn?.addEventListener('click', clearQueueRetry);
    els.confirmNextBtn?.addEventListener('click', () => {
        confirmNode(els.confirmNextBtn.dataset.nodeCode);
    });
    els.confirmCurrentBtn?.addEventListener('click', () => {
        confirmNode(sessionData?.current_node_code);
    });
    els.endSessionBtn?.addEventListener('click', endSession);
    els.newSessionBtn?.addEventListener('click', () => {
        clearStoredSession();
        stored = null;
        sessionData = null;
        lastRevisionNo = null;
        renderSession();
        scheduleNextPoll(computeJitteredDelay(8000));
    });
    els.dismissRevisionBanner?.addEventListener('click', () => {
        els.revisionBanner.classList.add('hidden');
    });

    if ('wakeLock' in navigator && els.wakeLockBtn) {
        els.wakeLockBtn.classList.remove('hidden');
        els.wakeLockBtn.addEventListener('click', toggleWakeLock);
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            if (pollTimer) window.clearTimeout(pollTimer);
        } else {
            poll();
        }
    });

    // Render "Cari Mobil Saya" reminder if present
    const renderLastParked = () => {
        if (!els.lastParkedCard || !els.lastParkedText) return;
        try {
            const raw = window.localStorage.getItem(LAST_PARKED_KEY);
            if (!raw) {
                els.lastParkedCard.classList.add('hidden');
                return;
            }
            const item = JSON.parse(raw);
            if (item?.slot) {
                els.lastParkedText.textContent = `Slot ${item.slot}${item.floor ? ` · ${item.floor}` : ''}${item.at ? ` (${item.at})` : ''}`;
                els.lastParkedCard.classList.remove('hidden');
            }
        } catch {
            els.lastParkedCard.classList.add('hidden');
        }
    };

    els.clearLastParkedBtn?.addEventListener('click', () => {
        try { window.localStorage.removeItem(LAST_PARKED_KEY); } catch {}
        els.lastParkedCard?.classList.add('hidden');
    });

    els.copySlotBtn?.addEventListener('click', async () => {
        const text = els.copySlotBtn.dataset.copyText;
        if (!text) return;
        try {
            await navigator.clipboard.writeText(text);
            if (els.copySlotLabel) els.copySlotLabel.textContent = 'Tersalin!';
            window.setTimeout(() => {
                if (els.copySlotLabel) els.copySlotLabel.textContent = 'Salin Info Slot Parkir';
            }, 2000);
        } catch {}
    });

    // Initial render + start polling loop
    renderLastParked();
    renderFloorSummary();
    if (stored) {
        poll();
    } else {
        scheduleNextPoll(computeJitteredDelay(8000));
    }

    // Optional temporary manual sensor panel (PARKING_MANUAL_SENSOR_PANEL=true)
    const manualPanel = document.getElementById('manual-sensor-panel');
    const manualList = document.getElementById('manual-sensor-list');
    const manualFeedback = document.getElementById('manual-sensor-feedback');

    if (manualPanel && manualList) {
        let manualLoaded = false;

        const showManualFeedback = (msg, isError = false) => {
            if (!manualFeedback) return;
            manualFeedback.textContent = msg;
            manualFeedback.className = `rounded-xl px-3 py-2 text-[11px] font-medium ${
                isError ? 'bg-red-50 text-red-700' : 'bg-[#1cbb8c]/10 text-[#0f7a5a]'
            }`;
            manualFeedback.classList.remove('hidden');
        };

        const sendManualTrigger = async (payload, triggerBtn) => {
            if (triggerBtn) triggerBtn.disabled = true;
            try {
                const res = await fetch('/api/parking/manual-sensors/trigger', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                    },
                    body: JSON.stringify(payload),
                });
                const body = await res.json().catch(() => ({}));
                if (!res.ok) {
                    throw new Error(body.message || `Gagal mengirim sensor (HTTP ${res.status})`);
                }
                showManualFeedback(
                    payload.status === 'MEASURED'
                        ? `Sensor ${payload.sensor_code}: ${payload.length_m} m terkirim.`
                        : `Sensor ${payload.sensor_code} → ${payload.status}.`,
                );
                await loadManualSensors();
                await fetchTopology().catch(() => {});
                if (stored) {
                    await poll();
                } else {
                    renderFloorSummary();
                }
            } catch (err) {
                showManualFeedback(err.message || 'Gagal mengirim telemetri manual.', true);
            } finally {
                if (triggerBtn) triggerBtn.disabled = false;
            }
        };

        const renderManualSensors = (sensors) => {
            manualList.innerHTML = '';
            if (!sensors || sensors.length === 0) {
                manualList.innerHTML = '<p class="text-center text-[11px] text-[#74788d]">Tidak ada sensor terdaftar.</p>';
                return;
            }

            sensors.forEach((sensor) => {
                const row = document.createElement('div');
                row.className = 'rounded-xl border border-slate-200 bg-slate-50 p-3';

                if (sensor.type === 'GATE_LENGTH') {
                    row.innerHTML = `
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-[#1e2433]">${sensor.code}</span>
                            <span class="rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-semibold text-sky-800">Ukur Kendaraan</span>
                        </div>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <input type="number" step="0.1" min="0.5" max="15" value="4.5" data-length-input="${sensor.code}"
                                class="w-20 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs tabular-nums">
                            <button type="button" data-preset="4.5" class="rounded-lg bg-white px-2 py-1.5 text-[10px] font-semibold text-slate-700 ring-1 ring-slate-200 hover:bg-slate-100">Kecil 4.5m</button>
                            <button type="button" data-preset="5.2" class="rounded-lg bg-white px-2 py-1.5 text-[10px] font-semibold text-slate-700 ring-1 ring-slate-200 hover:bg-slate-100">Besar 5.2m</button>
                            <button type="button" data-send-measure class="ml-auto rounded-lg bg-[#5664d2] px-3 py-1.5 text-[11px] font-bold text-white hover:bg-[#4552bd]">Kirim</button>
                        </div>
                    `;
                    const input = row.querySelector('input');
                    row.querySelectorAll('[data-preset]').forEach((presetBtn) => {
                        presetBtn.addEventListener('click', () => {
                            input.value = presetBtn.dataset.preset;
                        });
                    });
                    const sendBtn = row.querySelector('[data-send-measure]');
                    sendBtn.addEventListener('click', () => {
                        sendManualTrigger({
                            sensor_code: sensor.code,
                            status: 'MEASURED',
                            length_m: parseFloat(input.value),
                        }, sendBtn);
                    });
                } else if (sensor.type === 'INTERSECTION_OBSTACLE') {
                    const isBlocked = sensor.status === 'BLOCKED';
                    const edgeLabel = (sensor.mapped_edge_codes || []).join(', ') || '—';
                    row.innerHTML = `
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="block font-bold text-[#1e2433]">${sensor.code}</span>
                                <span class="block text-[10px] text-[#74788d]">Titik: ${sensor.node_code || '—'} · Ruas: ${edgeLabel}</span>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <button type="button" data-set="PASSING" class="rounded-lg bg-sky-600 px-2.5 py-1.5 text-[10px] font-bold text-white hover:bg-sky-700" title="Simulasi mobil melintas (tracking live)">LEWAT</button>
                                <button type="button" data-set="CLEAR" class="rounded-lg px-2.5 py-1.5 text-[10px] font-bold transition ${!isBlocked ? 'bg-[#1cbb8c] text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-100'}">LANCAR</button>
                                <button type="button" data-set="BLOCKED" class="rounded-lg px-2.5 py-1.5 text-[10px] font-bold transition ${isBlocked ? 'bg-[#ff3d60] text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-100'}">MACET</button>
                            </div>
                        </div>
                    `;
                    row.querySelectorAll('[data-set]').forEach((btn) => {
                        btn.addEventListener('click', () => {
                            sendManualTrigger({ sensor_code: sensor.code, status: btn.dataset.set }, btn);
                        });
                    });
                } else if (sensor.type === 'SLOT_OCCUPANCY') {
                    const isOccupied = sensor.status === 'OCCUPIED';
                    row.innerHTML = `
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <span class="block font-bold text-[#1e2433]">${sensor.code}</span>
                                <span class="block text-[10px] text-[#74788d]">Slot: ${sensor.slot_code || '—'}</span>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <button type="button" data-set="AVAILABLE" class="rounded-lg px-2.5 py-1.5 text-[10px] font-bold transition ${!isOccupied ? 'bg-[#1cbb8c] text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-100'}">KOSONG</button>
                                <button type="button" data-set="OCCUPIED" class="rounded-lg px-2.5 py-1.5 text-[10px] font-bold transition ${isOccupied ? 'bg-[#ff3d60] text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-100'}">TERISI</button>
                            </div>
                        </div>
                    `;
                    row.querySelectorAll('[data-set]').forEach((btn) => {
                        btn.addEventListener('click', () => {
                            sendManualTrigger({ sensor_code: sensor.code, status: btn.dataset.set }, btn);
                        });
                    });
                }

                manualList.appendChild(row);
            });
        };

        const loadManualSensors = async () => {
            try {
                const res = await fetch('/api/parking/manual-sensors', {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                });
                if (!res.ok) throw new Error(`HTTP ${res.status}`);
                const data = await res.json();
                renderManualSensors(data.sensors || []);
            } catch {
                manualList.innerHTML = '<p class="text-center text-[11px] text-red-600">Panel sensor manual tidak tersedia.</p>';
            }
        };

        manualPanel.addEventListener('toggle', () => {
            if (manualPanel.open && !manualLoaded) {
                manualLoaded = true;
                loadManualSensors();
            }
        });
    }
}
