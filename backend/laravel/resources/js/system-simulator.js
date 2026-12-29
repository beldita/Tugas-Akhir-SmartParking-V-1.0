import { renderParkingFloorMap } from './parking-map';

export function initSystemSimulator() {
    const root = document.querySelector('[data-system-simulator]');
    if (!root) return;

    const svg = document.getElementById('sim-map-svg');
    const floorTabsEl = document.getElementById('sim-floor-tabs');
    const statusPill = document.getElementById('sim-session-status');
    const destLabel = document.getElementById('sim-dest-label');
    const distLabel = document.getElementById('sim-dist-label');
    const nodeLabel = document.getElementById('sim-node-label');
    const revLabel = document.getElementById('sim-rev-label');
    const logEl = document.getElementById('sys-sim-log');

    const btnOpen = document.getElementById('sim-btn-open');
    const btnMeasureSmall = document.getElementById('sim-btn-measure-small');
    const btnMeasureLarge = document.getElementById('sim-btn-measure-large');
    const btnMeasureCustom = document.getElementById('sim-btn-measure-custom');
    const customLenInput = document.getElementById('sim-custom-length');
    const btnStep = document.getElementById('sim-btn-step');
    const btnAutoDrive = document.getElementById('sim-btn-autodrive');
    const btnBlockN2 = document.getElementById('sim-btn-block-n2');
    const btnClearN2 = document.getElementById('sim-btn-clear-n2');
    const btnEnd = document.getElementById('sim-btn-end');
    const slotMatrixEl = document.getElementById('sim-slot-matrix');
    const btnAllFree = document.getElementById('sim-preset-all-free');
    const btnFillL1 = document.getElementById('sim-preset-fill-l1');
    const btnFillL2 = document.getElementById('sim-preset-fill-l2');
    const btnDefault = document.getElementById('sim-preset-default');
    const DEFAULT_OCCUPIED = new Set(['C', 'D', 'F', 'J', 'N']);

    let topology = null;
    let selectedFloor = 'L1';
    let session = null; // { id, token }
    let sessionData = null;
    let previousDriverFloor = null;
    let previousDriverPos = null;
    let autoDriveTimer = null;

    function log(msg, type = 'info') {
        if (!logEl) return;
        logEl.classList.remove('hidden');
        const row = document.createElement('div');
        row.className = type === 'err' ? 'text-rose-400' : (type === 'ok' ? 'text-emerald-300' : 'text-sky-300');
        row.textContent = `[${new Date().toLocaleTimeString('id-ID')}] ${msg}`;
        logEl.prepend(row);
    }

    async function refreshTopology() {
        const res = await fetch('/api/parking/topology', { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!res.ok) return;
        topology = await res.json();
        renderSlotMatrix();
        renderMap();
    }

    async function toggleSlot(slot) {
        const current = String(slot.physical_status || slot.status || 'AVAILABLE').toUpperCase();
        const nextStatus = current === 'OCCUPIED' ? 'AVAILABLE' : 'OCCUPIED';
        try {
            await sendSensor(`LDR-${slot.code}`, nextStatus);
        } catch (err) {
            log(`Gagal ubah slot ${slot.code}: ${err.message}`, 'err');
        }
    }

    function renderSlotMatrix() {
        if (!slotMatrixEl || !topology) return;
        const nodesByCode = new Map((topology.nodes || []).map((n) => [n.code, n]));
        slotMatrixEl.innerHTML = '';

        (topology.floors || []).forEach((floor) => {
            const floorSlots = (topology.slots || []).filter((s) => {
                const own = nodesByCode.get(s.code);
                const ref = (own && own.type === 'SLOT') ? own : nodesByCode.get(s.anchor_node_code);
                return ref?.floor_code === floor.code;
            });
            if (floorSlots.length === 0) return;

            const row = document.createElement('div');
            row.className = 'flex flex-wrap items-center gap-2';
            const title = document.createElement('span');
            title.className = 'w-16 shrink-0 text-[11px] font-bold text-slate-600';
            title.textContent = floor.name || floor.code;
            row.appendChild(title);

            floorSlots.forEach((slot) => {
                const effStatus = String(slot.status || slot.physical_status || 'AVAILABLE').toUpperCase();
                const physStatus = String(slot.physical_status || 'AVAILABLE').toUpperCase();
                const isOcc = physStatus === 'OCCUPIED' || effStatus === 'OCCUPIED';
                const isRes = !isOcc && effStatus === 'RESERVED';
                const btn = document.createElement('button');
                btn.type = 'button';
                let cls = 'border-emerald-300 bg-emerald-50 text-emerald-900 hover:bg-emerald-100';
                let label = 'KOSONG';
                if (isOcc) {
                    cls = 'border-slate-500 bg-slate-700 text-white hover:bg-slate-800';
                    label = 'TERISI';
                } else if (isRes) {
                    cls = 'border-amber-400 bg-amber-100 text-amber-900 hover:bg-amber-200';
                    label = 'DIPESAN';
                }
                btn.className = `inline-flex items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-extrabold transition ${cls}`;
                btn.innerHTML = `<span>${slot.code}</span><span class="text-[9px] font-semibold opacity-80">${label}</span>`;
                btn.addEventListener('click', () => toggleSlot(slot));
                row.appendChild(btn);
            });

            slotMatrixEl.appendChild(row);
        });
    }

    async function applySlotPreset(mode) {
        const nodesByCode = new Map((topology?.nodes || []).map((n) => [n.code, n]));
        const slots = topology?.slots || [];
        log(`Menerapkan preset slot: ${mode}…`, 'info');
        if (mode === 'all-free') {
            stopAutoDrive();
            await fetch('/api/system/simulate/reset-gate', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ include_active: true }),
            }).catch(() => {});
            session = null;
            sessionData = null;
            previousDriverFloor = null;
            previousDriverPos = null;
            updateHud();
        }
        const requests = [];
        for (const slot of slots) {
            const own = nodesByCode.get(slot.code);
            const ref = (own && own.type === 'SLOT') ? own : nodesByCode.get(slot.anchor_node_code);
            const floor = ref?.floor_code;
            let want = 'AVAILABLE';
            if (mode === 'fill-l1' && floor === 'L1') want = 'OCCUPIED';
            if (mode === 'fill-l2' && floor === 'L2') want = 'OCCUPIED';
            if (mode === 'default' && DEFAULT_OCCUPIED.has(slot.code)) want = 'OCCUPIED';
            const curr = String(slot.physical_status || slot.status).toUpperCase();
            if (curr !== want) {
                requests.push(
                    fetch('/api/system/simulate', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                        body: JSON.stringify({ sensor_code: `LDR-${slot.code}`, status: want }),
                    }),
                );
            }
        }
        await Promise.all(requests);
        await refreshTopology();
        await refreshSession();
        log(`Preset '${mode}' selesai diterapkan!`, 'ok');
    }

    async function refreshSession() {
        if (!session) return;
        const res = await fetch(`/api/parking/sessions/${session.id}`, {
            headers: { Accept: 'application/json', Authorization: `Bearer ${session.token}` },
            cache: 'no-store',
        });
        if (!res.ok) return;
        sessionData = await res.json();

        const currNode = (topology?.nodes || []).find((n) => n.code === sessionData.current_node_code);
        if (currNode && currNode.floor_code) {
            selectedFloor = currNode.floor_code;
        }
        updateHud();
        renderMap();
    }

    function updateHud() {
        if (!sessionData) {
            statusPill.textContent = 'BELUM MULAI';
            statusPill.className = 'rounded-full bg-slate-200 px-2.5 py-0.5 text-[10px] font-bold text-slate-700';
            destLabel.textContent = '—';
            distLabel.textContent = '—';
            nodeLabel.textContent = '—';
            revLabel.textContent = '—';
            btnOpen.disabled = false;
            btnMeasureSmall.disabled = true;
            btnMeasureLarge.disabled = true;
            btnMeasureCustom.disabled = true;
            btnStep.disabled = true;
            btnAutoDrive.disabled = true;
            btnEnd.disabled = true;
            return;
        }

        const st = sessionData.status || 'WAITING_FOR_MEASUREMENT';
        const rev = sessionData.revision;
        statusPill.textContent = st;
        statusPill.className = `rounded-full px-2.5 py-0.5 text-[10px] font-bold ${
            st === 'SUCCESS'
                ? 'bg-[#1cbb8c]/15 text-[#0f7a5a]'
                : (st === 'NO_ROUTE' ? 'bg-rose-100 text-rose-700' : 'bg-sky-100 text-sky-800')
        }`;
        destLabel.textContent = rev?.slot_code ? `Slot ${rev.slot_code}` : '—';
        distLabel.textContent = rev?.total_cost_m != null ? `${rev.total_cost_m} m` : '—';
        nodeLabel.textContent = sessionData.current_node_code || '—';
        revLabel.textContent = rev?.number ? `#${rev.number}` : '—';

        const waitingMeasure = st === 'WAITING_FOR_MEASUREMENT';
        const hasRoute = st === 'SUCCESS' && (rev?.steps || []).length > 0;
        btnOpen.disabled = true;
        btnMeasureSmall.disabled = !waitingMeasure;
        btnMeasureLarge.disabled = !waitingMeasure;
        btnMeasureCustom.disabled = !waitingMeasure;
        btnStep.disabled = !hasRoute;
        btnAutoDrive.disabled = !hasRoute;
        btnEnd.disabled = false;
    }

    function renderMap() {
        if (!svg || !topology) return;
        const floors = topology.floors || [];
        if (floorTabsEl) {
            floorTabsEl.innerHTML = '';
            const nodesByCode = new Map((topology.nodes || []).map((n) => [n.code, n]));
            const destSlot = (topology.slots || []).find((s) => s.code === sessionData?.revision?.slot_code);
            const destNode = destSlot ? (nodesByCode.get(destSlot.code) || nodesByCode.get(destSlot.anchor_node_code)) : null;
            const destFloor = destNode?.floor_code || null;

            floors.forEach((f) => {
                const active = f.code === selectedFloor;
                const isDest = destFloor === f.code;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = `rounded-lg px-3 py-1 text-[11px] font-bold transition ${
                    active
                        ? 'bg-[#252b3b] text-white'
                        : (isDest ? 'bg-teal-100 text-teal-900 ring-1 ring-teal-400 hover:bg-teal-200' : 'text-[#505d69] hover:bg-slate-200')
                }`;
                btn.textContent = `${f.name || f.code}${isDest ? ' ★ Tujuan' : ''}`;
                btn.addEventListener('click', () => {
                    selectedFloor = f.code;
                    renderMap();
                });
                floorTabsEl.appendChild(btn);
            });
        }

        if (btnBlockN2 && btnClearN2) {
            const nodeCode = selectedFloor === 'L2' ? 'N9' : 'N2';
            btnBlockN2.textContent = `Macetkan ${nodeCode}`;
            btnClearN2.textContent = `Buka ${nodeCode}`;
        }

        const result = renderParkingFloorMap(svg, topology, selectedFloor, {
            blockedEdgeCodes: sessionData?.revision?.blocked_edge_codes || [],
            routeEdgeCodes: sessionData?.revision?.edge_codes || [],
            selectedSlotCode: sessionData?.revision?.slot_code || null,
            currentNodeCode: sessionData?.current_node_code || null,
            previousDriverFloor,
            previousDriverPos,
            onSlotClick: toggleSlot,
        });
        if (result) {
            previousDriverFloor = result.driverFloor;
            previousDriverPos = result.driverPos;
        }
    }

    async function sendSensor(sensorCode, status, lengthM = null) {
        const payload = { sensor_code: sensorCode, status };
        if (status === 'MEASURED') payload.length_m = Number(lengthM);
        const res = await fetch('/api/system/simulate', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify(payload),
        });
        const body = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(body.message || `HTTP ${res.status}`);
        log(`Sensor ${sensorCode} → ${status}${lengthM ? ` (${lengthM}m)` : ''} OK`, 'ok');
        await refreshTopology();
        await refreshSession();
        return body;
    }

    function stopAutoDrive() {
        if (autoDriveTimer) {
            window.clearInterval(autoDriveTimer);
            autoDriveTimer = null;
        }
        if (btnAutoDrive) btnAutoDrive.textContent = '▶ Auto-Jalan';
    }

    async function stepForward() {
        const steps = sessionData?.revision?.steps || [];
        if (steps.length === 0) {
            stopAutoDrive();
            return false;
        }
        const currIdx = steps.findIndex((s) => s.code === sessionData?.current_node_code);
        const nextStep = currIdx !== -1
            ? steps[currIdx + 1]
            : (steps.find((s) => s.type !== 'ENTRY') || steps[0]);
        if (!nextStep) {
            stopAutoDrive();
            log('Kendaraan sudah tiba di slot tujuan!', 'ok');
            return false;
        }

        // Only fire ceiling ultrasonic sensors (INTERSECTION_OBSTACLE), never GATE_LENGTH (US-ENTRY)
        const candidateSensor = `US-${nextStep.code}`;
        const opt = document.querySelector(`#sim-sensor option[value="${candidateSensor}"]`);
        const isCeilingSensor = Boolean(
            opt
            && candidateSensor !== 'US-ENTRY'
            && candidateSensor !== 'US-L1-ENTRY'
            && opt.textContent?.includes('INTERSECTION_OBSTACLE'),
        );
        if (isCeilingSensor) {
            await sendSensor(candidateSensor, 'PASSING');
        } else {
            // Fallback to direct position confirmation (e.g. ramp or final slot bay)
            const res = await fetch(`/api/parking/sessions/${session.id}/position`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    Authorization: `Bearer ${session.token}`,
                },
                body: JSON.stringify({ node_code: nextStep.code }),
            });
            if (!res.ok) throw new Error(`Konfirmasi ${nextStep.code} gagal`);
            sessionData = await res.json();
            log(`Tiba di ${nextStep.code}${nextStep.code === sessionData.revision?.slot_code ? ' (Parkir!)' : ''}`, 'ok');
            await refreshTopology();
            updateHud();
            renderMap();
        }
        const newIdx = steps.findIndex((s) => s.code === sessionData?.current_node_code);
        return newIdx !== -1 && newIdx < steps.length - 1;
    }

    btnOpen?.addEventListener('click', async () => {
        try {
            const gate = (topology?.nodes || []).find((n) => n.type === 'ENTRY')?.code || 'ENTRY';
            const res = await fetch('/api/parking/sessions', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ gate_code: gate }),
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.message || `HTTP ${res.status}`);
            session = { id: data.id, token: data.token };
            sessionData = data;
            previousDriverFloor = null;
            previousDriverPos = null;
            log(`Sesi dibuka di gerbang ${gate} (Menunggu pengukuran US-ENTRY)`, 'info');
            updateHud();
            renderMap();
        } catch (err) {
            log(`Gagal buka sesi: ${err.message}`, 'err');
        }
    });

    const handleMeasure = async (len) => {
        try {
            const gateSensor = document.querySelector('#sim-sensor option[value="US-ENTRY"]')
                ? 'US-ENTRY'
                : 'US-L1-ENTRY';
            await sendSensor(gateSensor, 'MEASURED', len);
            if (sessionData?.revision?.slot_code) {
                log(`Algoritma A*+Dijkstra → Slot ${sessionData.revision.slot_code} (${sessionData.revision.total_cost_m} m)`, 'ok');
            }
        } catch (err) {
            log(`Gagal ukur: ${err.message}`, 'err');
        }
    };

    btnMeasureSmall?.addEventListener('click', () => handleMeasure(parseFloat(btnMeasureSmall.dataset.length || '4.5')));
    btnMeasureLarge?.addEventListener('click', () => handleMeasure(parseFloat(btnMeasureLarge.dataset.length || '11.2')));
    btnMeasureCustom?.addEventListener('click', () => handleMeasure(parseFloat(customLenInput?.value || '4.8')));

    btnStep?.addEventListener('click', async () => {
        try {
            await stepForward();
        } catch (err) {
            log(`Gagal melaju: ${err.message}`, 'err');
            stopAutoDrive();
        }
    });

    btnAutoDrive?.addEventListener('click', () => {
        if (autoDriveTimer) {
            stopAutoDrive();
            return;
        }
        btnAutoDrive.textContent = '⏸ Stop';
        autoDriveTimer = window.setInterval(async () => {
            try {
                const more = await stepForward();
                if (!more) stopAutoDrive();
            } catch (err) {
                log(`Auto-jalan berhenti: ${err.message}`, 'err');
                stopAutoDrive();
            }
        }, 1200);
    });

    btnBlockN2?.addEventListener('click', async () => {
        const nodeCode = selectedFloor === 'L2' ? 'N9' : 'N2';
        try {
            await sendSensor(`US-${nodeCode}`, 'BLOCKED');
            log(`Koridor ${nodeCode} diblokir → rute otomatis dihitung ulang!`, 'ok');
        } catch (err) {
            log(`Gagal blokir ${nodeCode}: ${err.message}`, 'err');
        }
    });

    btnClearN2?.addEventListener('click', async () => {
        const nodeCode = selectedFloor === 'L2' ? 'N9' : 'N2';
        try {
            await sendSensor(`US-${nodeCode}`, 'CLEAR');
        } catch (err) {
            log(`Gagal buka ${nodeCode}: ${err.message}`, 'err');
        }
    });

    btnAllFree?.addEventListener('click', () => applySlotPreset('all-free'));
    btnFillL1?.addEventListener('click', () => applySlotPreset('fill-l1'));
    btnFillL2?.addEventListener('click', () => applySlotPreset('fill-l2'));
    btnDefault?.addEventListener('click', () => applySlotPreset('default'));

    // One-click automated deep scenarios matching algorithm/worker/sensor_simulator.py
    const scenarioBadge = document.getElementById('sim-scenario-status');
    const scenarioFeedback = document.getElementById('sim-scenario-feedback');
    const scenarioBtns = document.querySelectorAll('[data-run-scenario]');

    const sleep = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms));

    const generateUuid = () => {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
            const r = (Math.random() * 16) | 0;
            const v = c === 'x' ? r : (r & 0x3) | 0x8;
            return v.toString(16);
        });
    };

    const showScenarioStatus = (msg, isErr = false) => {
        if (!scenarioFeedback) return;
        scenarioFeedback.textContent = msg;
        scenarioFeedback.className = `mt-2.5 rounded-xl px-3 py-2 text-[11px] font-semibold ${
            isErr ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-indigo-50 text-[#5664d2] border border-indigo-200'
        }`;
        scenarioFeedback.classList.remove('hidden');
    };

    const resetPendingGate = async (gateCode = '') => {
        try {
            await fetch('/api/system/simulate/reset-gate', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify(gateCode ? { gate_code: gateCode } : {}),
            });
        } catch {}
    };

    const openSessionNow = async () => {
        const gate = (topology?.nodes || []).find((n) => n.type === 'ENTRY')?.code || 'ENTRY';
        await resetPendingGate(gate);
        const res = await fetch('/api/parking/sessions', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ gate_code: gate }),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            if (res.status === 409) {
                throw new Error(`Gerbang ${gate} sedang ada sesi menunggu pengukuran. Selesaikan sesi tersebut dulu atau tunggu beberapa detik.`);
            }
            throw new Error(data.message || `HTTP ${res.status}`);
        }
        session = { id: data.id, token: data.token };
        sessionData = data;
        previousDriverFloor = null;
        previousDriverPos = null;
        updateHud();
        renderMap();
        log(`Sesi dibuka di ${gate}`, 'info');
    };

    let rawTelemetryOffsetSec = 2;
    const sendRawTelemetry = async (body, note) => {
        rawTelemetryOffsetSec += 1;
        const observedAt = new Date(Date.now() + rawTelemetryOffsetSec * 1000).toISOString();
        const res = await fetch('/api/telemetry/sensors', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({
                event_id: generateUuid(),
                source: 'web_scenario',
                observed_at: observedAt,
                ...body,
            }),
        });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        log(note, 'ok');
        showScenarioStatus(note);
        await refreshTopology();
        await refreshSession();
    };

    const clearAllCorridors = async () => {
        const corridorSensors = Array.from(document.querySelectorAll('#sim-sensor option'))
            .map((o) => o.value)
            .filter((code) => code.startsWith('US-') && code !== 'US-ENTRY' && code !== 'US-L1-ENTRY');
        const targets = corridorSensors.length > 0
            ? corridorSensors
            : ['US-RAMP-L1-L2', 'US-N1', 'US-N2', 'US-N3', 'US-N4', 'US-N5', 'US-N8', 'US-N9', 'US-N10', 'US-N11', 'US-N12'];
        await Promise.all(
            targets.map((code) => fetch('/api/system/simulate', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ sensor_code: code, status: 'CLEAR' }),
            }).catch(() => {})),
        );
        await refreshTopology();
    };

    const closeCurrentSession = async () => {
        if (!session) return;
        try {
            await fetch(`/api/parking/sessions/${session.id}`, {
                method: 'DELETE',
                headers: { Accept: 'application/json', Authorization: `Bearer ${session.token}` },
            });
        } catch {}
        session = null;
        sessionData = null;
        previousDriverFloor = null;
        previousDriverPos = null;
        updateHud();
    };

    const driveToSlot = async (delayMs = 550) => {
        for (let guard = 0; guard < 12; guard += 1) {
            const hasMore = await stepForward();
            if (!hasMore) break;
            await sleep(delayMs);
        }
    };

    const runScenario = async (name) => {
        stopAutoDrive();
        scenarioBtns.forEach((b) => { b.disabled = true; });
        if (scenarioBadge) {
            scenarioBadge.textContent = `Menjalankan: ${name}…`;
            scenarioBadge.classList.remove('hidden');
        }
        showScenarioStatus(`Menjalankan skenario "${name}"…`);
        log(`=== Mulai skenario '${name}' ===`, 'info');
        try {
            // Reset state cleanly before EVERY scenario so scenarios can run in ANY order
            await closeCurrentSession();
            await resetPendingGate();
            await clearAllCorridors();

            if (name === 'l1-small-car') {
                showScenarioStatus('[1/4] Menyiapkan denah Lantai 1 (kondisi normal)…');
                await applySlotPreset('default');
                await openSessionNow();
                showScenarioStatus('[2/4] Mobil Kecil (4.3m) masuk & diukur di gerbang US-ENTRY…');
                await sendSensor('US-ENTRY', 'MEASURED', 4.3);
                await sleep(650);
                showScenarioStatus(`[3/4] Rute ke Slot ${sessionData?.revision?.slot_code || 'L1'} siap — melaju mengikuti panduan…`);
                await driveToSlot(600);
                showScenarioStatus(`[4/4] Mobil Kecil tiba & parkir di Slot ${sessionData?.revision?.slot_code || 'tujuan'} (Lantai 1)!`);
            } else if (name === 'l1-large-car') {
                showScenarioStatus('[1/4] Menyiapkan denah Lantai 1 (kondisi normal)…');
                await applySlotPreset('default');
                await openSessionNow();
                showScenarioStatus('[2/4] Mobil Besar (11.2m) masuk & diukur di gerbang US-ENTRY…');
                await sendSensor('US-ENTRY', 'MEASURED', 11.2);
                await sleep(650);
                showScenarioStatus(`[3/4] Sistem memilih slot Besar (20×5m) → Slot ${sessionData?.revision?.slot_code || 'L1'}…`);
                await driveToSlot(600);
                showScenarioStatus(`[4/4] Mobil Besar tiba & parkir di Slot ${sessionData?.revision?.slot_code || 'tujuan'} (Lantai 1)!`);
            } else if (name === 'l1-small-far') {
                showScenarioStatus('[1/4] Mengisi slot dekat Lantai 1 (E & G) agar mobil diarahkan ke baris jauh atas…');
                await applySlotPreset('default');
                await sendSensor('LDR-E', 'OCCUPIED');
                await sendSensor('LDR-G', 'OCCUPIED');
                await sendSensor('LDR-B', 'AVAILABLE');
                await sendSensor('LDR-D', 'AVAILABLE');
                await openSessionNow();
                showScenarioStatus('[2/4] Mobil Kecil (4.3m) masuk gerbang US-ENTRY…');
                await sendSensor('US-ENTRY', 'MEASURED', 4.3);
                await sleep(650);
                showScenarioStatus(`[3/4] Melaju jauh ke baris atas Lantai 1 → Slot ${sessionData?.revision?.slot_code || 'B'}…`);
                await driveToSlot(600);
                showScenarioStatus(`[4/4] Mobil Kecil tiba di slot jauh Lantai 1 (Slot ${sessionData?.revision?.slot_code || 'tujuan'})!`);
            } else if (name === 'l1-large-far') {
                showScenarioStatus('[1/4] Mengisi slot Besar dekat Lantai 1 (F & H) agar mobil diarahkan ke baris jauh atas…');
                await applySlotPreset('default');
                await sendSensor('LDR-F', 'OCCUPIED');
                await sendSensor('LDR-H', 'OCCUPIED');
                await sendSensor('LDR-A', 'AVAILABLE');
                await sendSensor('LDR-C', 'AVAILABLE');
                await openSessionNow();
                showScenarioStatus('[2/4] Mobil Besar (11.2m) masuk gerbang US-ENTRY…');
                await sendSensor('US-ENTRY', 'MEASURED', 11.2);
                await sleep(650);
                showScenarioStatus(`[3/4] Melaju jauh ke baris atas Lantai 1 → Slot ${sessionData?.revision?.slot_code || 'A'}…`);
                await driveToSlot(600);
                showScenarioStatus(`[4/4] Mobil Besar tiba di slot jauh Lantai 1 (Slot ${sessionData?.revision?.slot_code || 'tujuan'})!`);
            } else if (name === 'l2-small-far') {
                showScenarioStatus('[1/5] Memenuhi Lantai 1 & slot dekat Lantai 2 (M, O) agar mobil diarahkan ke slot jauh atas L2…');
                await applySlotPreset('fill-l1');
                await sendSensor('LDR-M', 'OCCUPIED');
                await sendSensor('LDR-O', 'OCCUPIED');
                await sendSensor('LDR-J', 'AVAILABLE');
                await sendSensor('LDR-L', 'AVAILABLE');
                await openSessionNow();
                showScenarioStatus('[2/5] Mobil Kecil (4.3m) masuk & diukur di US-ENTRY…');
                await sendSensor('US-ENTRY', 'MEASURED', 4.3);
                await sleep(650);
                showScenarioStatus('[3/5] Tracking mobil melewati N1 & naik Ramp L1→L2…');
                await sendSensor('US-N1', 'PASSING');
                await sleep(600);
                await sendSensor('US-RAMP-L1-L2', 'PASSING');
                await sleep(650);
                showScenarioStatus(`[4/5] Melaju di Lantai 2 menuju slot jauh atas (Slot ${sessionData?.revision?.slot_code || 'L'})…`);
                await driveToSlot(550);
                showScenarioStatus(`[5/5] Mobil Kecil tiba di slot jauh Lantai 2 (Slot ${sessionData?.revision?.slot_code || 'tujuan'})!`);
            } else if (name === 'far-slot') {
                showScenarioStatus('[1/5] Memenuhi Lantai 1 & slot Besar dekat L2 (P, N) agar diarahkan ke sudut terjauh L2…');
                await applySlotPreset('fill-l1');
                await sendSensor('LDR-P', 'OCCUPIED');
                await sendSensor('LDR-N', 'OCCUPIED');
                await sendSensor('LDR-I', 'AVAILABLE');
                await sendSensor('LDR-K', 'AVAILABLE');
                await openSessionNow();
                showScenarioStatus('[2/5] Mobil Besar (11.2m) diukur di US-ENTRY…');
                await sendSensor('US-ENTRY', 'MEASURED', 11.2);
                await sleep(650);
                showScenarioStatus('[3/5] Tracking mobil melewati N1…');
                await sendSensor('US-N1', 'PASSING');
                await sleep(600);
                showScenarioStatus('[4/5] Tracking mobil naik Ramp L1→L2…');
                await sendSensor('US-RAMP-L1-L2', 'PASSING');
                await sleep(650);
                showScenarioStatus(`[5/5] Mobil Besar melaju ke slot terjauh Lantai 2 (Slot ${sessionData?.revision?.slot_code || 'I'})…`);
                await driveToSlot(550);
            } else if (name === 'l2-obstacle') {
                showScenarioStatus('[1/5] Memenuhi Lantai 1 & mengarahkan mobil ke Lantai 2…');
                await applySlotPreset('fill-l1');
                await sendSensor('LDR-I', 'AVAILABLE');
                await sendSensor('LDR-P', 'AVAILABLE');
                await openSessionNow();
                await sendSensor('US-ENTRY', 'MEASURED', 11.2);
                await sleep(650);
                showScenarioStatus('[2/5] Mobil naik Ramp menuju Lantai 2 (N8)…');
                await sendSensor('US-N8', 'PASSING');
                await sleep(650);
                showScenarioStatus('[3/5] Memblokir lorong N9 → rute otomatis dialihkan lewat N10!');
                await sendSensor('US-N9', 'BLOCKED');
                await sleep(800);
                showScenarioStatus('[4/5] Mobil melaju lewat jalur alternatif menuju slot parkir…');
                await driveToSlot(650);
                showScenarioStatus(`[5/5] Tiba di Slot ${sessionData?.revision?.slot_code || 'tujuan'} lewat jalur alternatif!`);
            } else if (name === 'ramp-blocked') {
                showScenarioStatus('[1/4] Memenuhi L1 & memblokir Ramp L1→L2…');
                await applySlotPreset('fill-l1');
                await sendSensor('US-RAMP-L1-L2', 'BLOCKED');
                await openSessionNow();
                showScenarioStatus('[2/4] Uji mobil Besar (11.2m) saat Ramp tertutup (NO_ROUTE)…');
                await sendSensor('US-ENTRY', 'MEASURED', 11.2);
                await sleep(950);
                showScenarioStatus('[3/4] Membuka Ramp kembali (auto-recovery)…');
                await sendSensor('US-RAMP-L1-L2', 'CLEAR');
                await sleep(750);
                showScenarioStatus('[4/4] Rute pulih! Mobil melaju ke Lantai 2 masuk slot tujuan…');
                await driveToSlot(550);
            } else if (name === 'rush-hour') {
                showScenarioStatus('[1/4] Reset default & buka koridor…');
                await applySlotPreset('default');
                showScenarioStatus('[2/4] Mobil #1 (4.3m) masuk & menempati slot pertama…');
                await openSessionNow();
                await sendSensor('US-ENTRY', 'MEASURED', 4.3);
                await sleep(550);
                const firstSlot = sessionData?.revision?.slot_code || 'E';
                await sendSensor(`LDR-${firstSlot}`, 'OCCUPIED');
                await closeCurrentSession();
                showScenarioStatus('[3/4] Mobil #2 (11.4m) masuk & menempati slot kedua…');
                await openSessionNow();
                await sendSensor('US-ENTRY', 'MEASURED', 11.4);
                await sleep(550);
                const secondSlot = sessionData?.revision?.slot_code || 'H';
                await sendSensor(`LDR-${secondSlot}`, 'OCCUPIED');
                await closeCurrentSession();
                showScenarioStatus('[4/4] Mobil #3 (4.6m) masuk & melaju sampai slot tujuan…');
                await openSessionNow();
                await sendSensor('US-ENTRY', 'MEASURED', 4.6);
                await sleep(550);
                await driveToSlot(500);
            } else if (name === 'bool-esp32') {
                showScenarioStatus('[1/5] Reset slot default untuk uji payload boolean ESP32…');
                await applySlotPreset('default');
                await openSessionNow();
                await sendRawTelemetry({ sensor_code: 'US-ENTRY', length_m: 4.8 }, 'ESP32 Gate: SMALL, length_m=4.8 (otomatis MEASURED)');
                await sleep(550);
                await sendRawTelemetry({ sensor_code: 'US-N2', detected: true }, 'ESP32 Ceiling: detected=true (PASSING)');
                await sleep(550);
                await sendRawTelemetry({ sensor_code: 'US-N2', detected: false }, 'ESP32 Ceiling: detected=false (CLEAR)');
                await sleep(550);
                await sendRawTelemetry({ sensor_code: 'LDR-A', occupied: true }, 'ESP32 LDR: occupied=true (OCCUPIED)');
                await sleep(550);
                await sendRawTelemetry({ sensor_code: 'LDR-A', occupied: false }, 'ESP32 LDR: occupied=false (AVAILABLE)');
                await sleep(550);
                await driveToSlot(500);
            } else if (name === 'congestion-recover') {
                showScenarioStatus('[1/5] Reset slot default & membuka semua koridor…');
                await applySlotPreset('default');
                await openSessionNow();
                showScenarioStatus('[2/5] Mengukur mobil 4.5m…');
                await sendSensor('US-ENTRY', 'MEASURED', 4.5);
                await sleep(650);
                showScenarioStatus('[3/5] Tracking melewati N1 lalu memblokir N2 → auto-reroute lewat N3!');
                await sendSensor('US-N1', 'PASSING');
                await sleep(600);
                await sendSensor('US-N2', 'BLOCKED');
                await sleep(750);
                showScenarioStatus('[4/5] Melaju lewat jalur alternatif sampai masuk slot tujuan…');
                await driveToSlot(550);
                showScenarioStatus('[5/5] Membuka kembali N2 (jalur kembali normal).');
                await sendSensor('US-N2', 'CLEAR');
            }
            showScenarioStatus(`✅ Skenario "${name}" selesai! Kendaraan tiba di Slot ${sessionData?.revision?.slot_code || 'tujuan'}.`);
            log(`=== Skenario '${name}' selesai! ===`, 'ok');
        } catch (err) {
            showScenarioStatus(`❌ Skenario "${name}" gagal: ${err.message}`, true);
            log(`Skenario '${name}' gagal: ${err.message}`, 'err');
        } finally {
            if (scenarioBadge) scenarioBadge.classList.add('hidden');
            scenarioBtns.forEach((b) => { b.disabled = false; });
        }
    };

    scenarioBtns.forEach((btn) => {
        btn.addEventListener('click', () => runScenario(btn.dataset.runScenario));
    });

    btnEnd?.addEventListener('click', async () => {
        stopAutoDrive();
        if (!session) return;
        try {
            await fetch(`/api/parking/sessions/${session.id}`, {
                method: 'DELETE',
                headers: { Accept: 'application/json', Authorization: `Bearer ${session.token}` },
            });
            log('Sesi selesai — slot dilepas kembali.', 'info');
        } finally {
            session = null;
            sessionData = null;
            previousDriverFloor = null;
            previousDriverPos = null;
            updateHud();
            await refreshTopology();
        }
    });

    // Multi-User & Multi-Page Concurrent Synchronization Simulator
    const multiGrid = document.getElementById('multi-page-grid');
    const multiReport = document.getElementById('multi-sync-report');
    const multiBadge = document.getElementById('multi-sync-badge');
    const btnRunMultiSync = document.getElementById('btn-run-multi-sync');
    const btnMultiOpenGrid = document.getElementById('btn-multi-open-grid');
    const btnMultiOpenTabs = document.getElementById('btn-multi-open-tabs');
    const btnMultiRefreshGrid = document.getElementById('btn-multi-refresh-grid');
    const btnMultiClearGrid = document.getElementById('btn-multi-clear-grid');

    function addMultiPanel(title, url, tag) {
        if (!multiGrid) return;
        const card = document.createElement('article');
        card.className = 'overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs';
        const bar = document.createElement('div');
        bar.className = 'flex items-center justify-between gap-2 border-b border-slate-100 bg-slate-900 px-3.5 py-2 text-[11px] text-white';
        bar.innerHTML = `
            <div class="flex items-center gap-2 truncate">
                <span class="font-bold text-cyan-300">${title}</span>
                <span class="rounded bg-white/10 px-1.5 py-0.5 text-[10px] text-slate-200">${tag}</span>
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
                <a href="${url}" target="_blank" rel="noopener" class="rounded bg-white/10 px-2 py-0.5 text-[10px] hover:bg-white/20">Tab ↗</a>
                <button type="button" data-panel-reload class="rounded bg-white/10 px-2 py-0.5 text-[10px] hover:bg-white/20">↻</button>
                <button type="button" data-panel-close class="rounded bg-rose-500/30 px-2 py-0.5 text-[10px] text-rose-200 hover:bg-rose-500/50">✕</button>
            </div>
        `;
        const iframe = document.createElement('iframe');
        iframe.src = url;
        iframe.className = 'h-[480px] w-full bg-slate-100';
        iframe.loading = 'lazy';
        bar.querySelector('[data-panel-reload]')?.addEventListener('click', () => { iframe.src = iframe.src; });
        bar.querySelector('[data-panel-close]')?.addEventListener('click', () => card.remove());
        card.append(bar, iframe);
        multiGrid.appendChild(card);
    }

    function collectSelectedPages() {
        const items = [];
        const dCount = Math.max(0, Math.min(4, parseInt(document.getElementById('multi-page-driver')?.value || '0', 10)));
        const oCount = Math.max(0, Math.min(2, parseInt(document.getElementById('multi-page-operator')?.value || '0', 10)));
        const hCount = Math.max(0, Math.min(2, parseInt(document.getElementById('multi-page-health')?.value || '0', 10)));
        for (let i = 1; i <= dCount; i += 1) items.push({ title: `Pengemudi #${i}`, url: '/', tag: 'GET /' });
        for (let i = 1; i <= oCount; i += 1) items.push({ title: `Operator #${i}`, url: '/operator', tag: 'GET /operator' });
        for (let i = 1; i <= hCount; i += 1) items.push({ title: `Sensor Health #${i}`, url: '/operator/sensors-health', tag: 'LIVE' });
        return items;
    }

    btnMultiOpenGrid?.addEventListener('click', () => {
        const items = collectSelectedPages();
        if (items.length === 0) return;
        items.forEach((it) => addMultiPanel(it.title, it.url, it.tag));
        log(`Membuka ${items.length} halaman serentak di Split View.`, 'info');
    });

    btnMultiOpenTabs?.addEventListener('click', () => {
        const items = collectSelectedPages();
        let blocked = 0;
        items.forEach((it) => {
            const win = window.open(it.url, '_blank', 'noopener');
            if (!win) blocked += 1;
        });
        if (blocked > 0) {
            log(`${blocked} tab diblokir popup blocker browser — gunakan Split View atau izinkan pop-up.`, 'err');
        } else {
            log(`Membuka ${items.length} tab browser sekaligus.`, 'ok');
        }
    });

    btnMultiRefreshGrid?.addEventListener('click', () => {
        multiGrid?.querySelectorAll('iframe').forEach((f) => { f.src = f.src; });
        log('Semua panel Split View dimuat ulang.', 'info');
    });

    btnMultiClearGrid?.addEventListener('click', () => {
        if (multiGrid) multiGrid.innerHTML = '';
    });

    btnRunMultiSync?.addEventListener('click', async () => {
        const count = Math.max(2, Math.min(6, parseInt(document.getElementById('multi-user-count')?.value || '3', 10)));
        const keepSessions = Boolean(document.getElementById('multi-keep-sessions')?.checked);
        const gate = (topology?.nodes || []).find((n) => n.type === 'ENTRY')?.code || 'ENTRY';
        const gateSensor = document.querySelector('#sim-sensor option[value="US-ENTRY"]') ? 'US-ENTRY' : 'US-L1-ENTRY';

        btnRunMultiSync.disabled = true;
        if (multiReport) {
            multiReport.classList.remove('hidden');
            multiReport.innerHTML = `<p class="font-semibold text-[#5664d2]">Menjalankan uji sinkronisasi untuk ${count} user serentak…</p>`;
        }
        const created = [];

        try {
            await closeCurrentSession();
            await resetPendingGate(gate);

            const sampleLengths = [4.2, 11.2, 4.5, 11.4, 4.3, 11.1];
            for (let i = 0; i < count; i += 1) {
                const openRes = await fetch('/api/parking/sessions', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify({ gate_code: gate }),
                });
                const openBody = await openRes.json().catch(() => ({}));
                if (!openRes.ok) throw new Error(`User #${i + 1} gagal buka sesi (HTTP ${openRes.status})`);
                created.push({ id: openBody.id, token: openBody.token, length_m: sampleLengths[i % sampleLengths.length] });

                await sendSensor(gateSensor, 'MEASURED', sampleLengths[i % sampleLengths.length]);
            }

            // Read Topology API, LED API, and ALL N session APIs simultaneously
            const [topoRes, ledRes, ...sessRes] = await Promise.all([
                fetch('/api/parking/topology', { headers: { Accept: 'application/json' }, cache: 'no-store' }),
                fetch('/api/leds/slots', { headers: { Accept: 'application/json' }, cache: 'no-store' }),
                ...created.map((c) => fetch(`/api/parking/sessions/${c.id}`, {
                    headers: { Accept: 'application/json', Authorization: `Bearer ${c.token}` },
                    cache: 'no-store',
                })),
            ]);

            const topo = await topoRes.json();
            const leds = await ledRes.json();
            const sessions = await Promise.all(sessRes.map((r) => r.json()));

            const assignedSlots = sessions.map((s) => s.revision?.slot_code).filter(Boolean);
            const uniqueSlots = new Set(assignedSlots);
            const noCollision = assignedSlots.length === uniqueSlots.size;

            const topoSlots = new Map((topo.slots || []).map((s) => [s.code, String(s.status || '').toUpperCase()]));
            const allReservedInTopo = assignedSlots.every((code) => topoSlots.get(code) === 'RESERVED');

            const topoAvail = (topo.slots || []).filter((s) => s.status === 'AVAILABLE').length;
            const topoResv = (topo.slots || []).filter((s) => s.status === 'RESERVED').length;
            const topoOcc = (topo.slots || []).filter((s) => s.status === 'OCCUPIED').length;
            const ledSum = leds.summary || {};
            const ledSynced = (ledSum.green === topoAvail && ledSum.amber === topoResv && ledSum.red === topoOcc);

            const allSynced = noCollision && allReservedInTopo && ledSynced;

            if (multiBadge) {
                multiBadge.classList.remove('hidden');
                multiBadge.className = `rounded-full px-2.5 py-0.5 text-[10px] font-bold ${allSynced ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'}`;
                multiBadge.textContent = allSynced ? 'SINKRON ✓' : 'TIDAK SINKRON ✗';
            }

            if (multiReport) {
                const rows = sessions.map((s, idx) => `
                    <div class="flex items-center justify-between border-b border-slate-200/70 py-1">
                        <span class="font-semibold text-slate-800">User #${idx + 1} (${created[idx].length_m}m)</span>
                        <span class="font-mono text-slate-700">Slot ${s.revision?.slot_code || 'NO_ROUTE'} · ${s.status}</span>
                    </div>
                `).join('');
                multiReport.innerHTML = `
                    <div class="space-y-1">
                        <div class="font-bold ${noCollision ? 'text-emerald-700' : 'text-rose-700'}">${noCollision ? '✓' : '✗'} Anti-Bentrok Alokasi: ${assignedSlots.length} slot (${uniqueSlots.size} unik)</div>
                        <div class="font-bold ${allReservedInTopo ? 'text-emerald-700' : 'text-rose-700'}">${allReservedInTopo ? '✓' : '✗'} Sesi vs Topology API: semua slot terpilih berstatus RESERVED</div>
                        <div class="font-bold ${ledSynced ? 'text-emerald-700' : 'text-rose-700'}">${ledSynced ? '✓' : '✗'} Topology vs LED API: Kosong ${topoAvail}/${ledSum.green ?? '—'} · Dipesan ${topoResv}/${ledSum.amber ?? '—'} · Terisi ${topoOcc}/${ledSum.red ?? '—'}</div>
                    </div>
                    <div class="mt-2 border-t border-slate-200 pt-1.5">${rows}</div>
                `;
            }

            // Refresh any open split-view iframes so user sees live sync immediately
            multiGrid?.querySelectorAll('iframe').forEach((f) => { f.src = f.src; });
            log(`Uji sinkronisasi ${count} user selesai: ${allSynced ? 'SEMUA SINKRON ✓' : 'ADA PERBEDAAN ✗'}`, allSynced ? 'ok' : 'err');
        } catch (err) {
            if (multiReport) {
                multiReport.innerHTML = `<p class="font-bold text-rose-700">❌ Uji gagal: ${err.message}</p>`;
            }
            log(`Uji sinkronisasi gagal: ${err.message}`, 'err');
        } finally {
            if (!keepSessions) {
                await Promise.all(created.map((c) => fetch(`/api/parking/sessions/${c.id}`, {
                    method: 'DELETE',
                    headers: { Accept: 'application/json', Authorization: `Bearer ${c.token}` },
                }).catch(() => {})));
                await refreshTopology();
            }
            btnRunMultiSync.disabled = false;
        }
    });

    window.addEventListener('smart-parking:sim-updated', async () => {
        await refreshTopology();
        await refreshSession();
    });

    updateHud();
    refreshTopology();
}
