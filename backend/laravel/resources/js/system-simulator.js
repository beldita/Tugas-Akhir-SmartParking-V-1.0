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
        const currIdx = steps.findIndex((s) => s.code === sessionData?.current_node_code);
        const nextStep = currIdx !== -1 ? steps[currIdx + 1] : steps[0];
        if (!nextStep) {
            stopAutoDrive();
            log('Kendaraan sudah tiba di tujuan!', 'ok');
            return false;
        }

        // If the next node has a ceiling ultrasonic sensor (US-N1..US-N14), fire it!
        const candidateSensor = `US-${nextStep.code}`;
        const hasCeiling = document.querySelector(`#sim-sensor option[value="${candidateSensor}"]`);
        if (hasCeiling) {
            await sendSensor(candidateSensor, 'PASSING');
        } else {
            // Fallback to direct position confirmation (e.g. final slot bay)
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
        return currIdx + 1 < steps.length - 1;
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

    btnMeasureSmall?.addEventListener('click', () => handleMeasure(4.5));
    btnMeasureLarge?.addEventListener('click', () => handleMeasure(5.2));
    btnMeasureCustom?.addEventListener('click', () => handleMeasure(parseFloat(customLenInput?.value || '4.5')));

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

    const openSessionNow = async () => {
        const gate = (topology?.nodes || []).find((n) => n.type === 'ENTRY')?.code || 'ENTRY';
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

    const sendRawTelemetry = async (body, note) => {
        const res = await fetch('/api/telemetry/sensors', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({
                event_id: generateUuid(),
                source: 'web_scenario',
                observed_at: new Date().toISOString(),
                ...body,
            }),
        });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        log(note, 'ok');
        showScenarioStatus(note);
        await refreshTopology();
        await refreshSession();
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
            // Always start with a clean fresh session so US-ENTRY MEASURED is never ignored
            await closeCurrentSession();

            if (name === 'far-slot') {
                showScenarioStatus('[1/5] Memenuhi Lantai 1 (A–H) & membuka semua koridor…');
                await applySlotPreset('fill-l1');
                await sendSensor('LDR-I', 'AVAILABLE');
                await sendSensor('US-RAMP-L1-L2', 'CLEAR');
                await sendSensor('US-N2', 'CLEAR');
                await sendSensor('US-N3', 'CLEAR');
                await sendSensor('US-N9', 'CLEAR');
                await sendSensor('US-N10', 'CLEAR');
                await openSessionNow();
                showScenarioStatus('[2/5] Mengukur mobil 5.2m di US-ENTRY…');
                await sendSensor('US-ENTRY', 'MEASURED', 5.2);
                await sleep(700);
                showScenarioStatus('[3/5] Tracking mobil melewati N1…');
                await sendSensor('US-N1', 'PASSING');
                await sleep(700);
                showScenarioStatus('[4/5] Tracking mobil naik Ramp L1→L2…');
                await sendSensor('US-RAMP-L1-L2', 'PASSING');
                await sleep(700);
                showScenarioStatus('[5/5] Mobil tiba di Lantai 2 (N8)!');
                await sendSensor('US-N8', 'PASSING');
            } else if (name === 'l2-obstacle') {
                showScenarioStatus('[1/4] Mengarahkan mobil ke Lantai 2…');
                await applySlotPreset('fill-l1');
                await sendSensor('LDR-I', 'AVAILABLE');
                await sendSensor('LDR-L', 'AVAILABLE');
                await sendSensor('US-RAMP-L1-L2', 'CLEAR');
                await sendSensor('US-N9', 'CLEAR');
                await sendSensor('US-N10', 'CLEAR');
                await openSessionNow();
                await sendSensor('US-ENTRY', 'MEASURED', 5.2);
                await sleep(700);
                showScenarioStatus('[2/4] Mobil tiba di Lantai 2 (N8)…');
                await sendSensor('US-N8', 'PASSING');
                await sleep(700);
                showScenarioStatus('[3/4] Memblokir lorong N9 → rute otomatis dialihkan lewat N10!');
                await sendSensor('US-N9', 'BLOCKED');
                await sleep(900);
                showScenarioStatus('[4/4] Selesai — rute alternatif lewat N10 tetap ditampilkan di denah!');
            } else if (name === 'ramp-blocked') {
                showScenarioStatus('[1/3] Memenuhi L1 & memblokir Ramp L1→L2…');
                await applySlotPreset('fill-l1');
                await sendSensor('US-RAMP-L1-L2', 'BLOCKED');
                await openSessionNow();
                showScenarioStatus('[2/3] Uji mobil masuk saat Ramp tertutup (NO_ROUTE)…');
                await sendSensor('US-ENTRY', 'MEASURED', 5.2);
                await sleep(1000);
                showScenarioStatus('[3/3] Membuka Ramp kembali (auto-recovery)…');
                await sendSensor('US-RAMP-L1-L2', 'CLEAR');
            } else if (name === 'rush-hour') {
                showScenarioStatus('[1/4] Reset default & buka koridor…');
                await applySlotPreset('default');
                await sendSensor('US-N1', 'CLEAR');
                await sendSensor('US-N2', 'CLEAR');
                await sendSensor('US-N3', 'CLEAR');
                showScenarioStatus('[2/4] Mobil #1 (4.3m) masuk → Slot E terisi');
                await openSessionNow();
                await sendSensor('US-ENTRY', 'MEASURED', 4.3);
                await sleep(600);
                await sendSensor('LDR-E', 'OCCUPIED');
                await closeCurrentSession();
                showScenarioStatus('[3/4] Mobil #2 (5.4m) masuk → Slot H terisi');
                await openSessionNow();
                await sendSensor('US-ENTRY', 'MEASURED', 5.4);
                await sleep(600);
                await sendSensor('LDR-H', 'OCCUPIED');
                await closeCurrentSession();
                showScenarioStatus('[4/4] Mobil #3 (4.6m) masuk → rute terbaru aktif!');
                await openSessionNow();
                await sendSensor('US-ENTRY', 'MEASURED', 4.6);
            } else if (name === 'bool-esp32') {
                await openSessionNow();
                await sendRawTelemetry({ sensor_code: 'US-ENTRY', length_m: 4.8 }, 'ESP32 Gate: length_m=4.8 (otomatis MEASURED)');
                await sleep(600);
                await sendRawTelemetry({ sensor_code: 'US-N2', detected: true }, 'ESP32 Ceiling: detected=true (PASSING)');
                await sleep(600);
                await sendRawTelemetry({ sensor_code: 'US-N2', detected: false }, 'ESP32 Ceiling: detected=false (CLEAR)');
                await sleep(600);
                await sendRawTelemetry({ sensor_code: 'LDR-A', occupied: true }, 'ESP32 LDR: occupied=true (OCCUPIED)');
                await sleep(600);
                await sendRawTelemetry({ sensor_code: 'LDR-A', occupied: false }, 'ESP32 LDR: occupied=false (AVAILABLE)');
            } else if (name === 'congestion-recover') {
                showScenarioStatus('[1/5] Membuka koridor N2 & N3…');
                await sendSensor('US-N2', 'CLEAR');
                await sendSensor('US-N3', 'CLEAR');
                await openSessionNow();
                showScenarioStatus('[2/5] Mengukur mobil 4.5m…');
                await sendSensor('US-ENTRY', 'MEASURED', 4.5);
                await sleep(700);
                showScenarioStatus('[3/5] Tracking melewati N1…');
                await sendSensor('US-N1', 'PASSING');
                await sleep(700);
                showScenarioStatus('[4/5] Macetkan N2 → auto-reroute lewat N3!');
                await sendSensor('US-N2', 'BLOCKED');
                await sleep(800);
                await sendSensor('US-N3', 'PASSING');
                await sleep(800);
                showScenarioStatus('[5/5] Membuka kembali N2.');
                await sendSensor('US-N2', 'CLEAR');
            }
            showScenarioStatus(`✅ Skenario "${name}" selesai! Lihat perubahan di denah & log.`);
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

    updateHud();
    refreshTopology();
}
