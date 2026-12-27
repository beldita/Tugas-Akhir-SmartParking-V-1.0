const SVG_NS = 'http://www.w3.org/2000/svg';

export function svgEl(tag, attrs = {}) {
    const el = document.createElementNS(SVG_NS, tag);
    Object.entries(attrs).forEach(([key, value]) => {
        if (value !== null && value !== undefined) {
            el.setAttribute(key, String(value));
        }
    });
    return el;
}

export function friendlySlotClass(slotType) {
    const t = String(slotType || '').toUpperCase();
    if (t === 'SMALL') return 'Kecil (S)';
    if (t === 'MEDIUM') return 'Sedang (M)';
    if (t === 'LARGE') return 'Besar (L)';
    return 'Umum';
}

export function shortSlotClass(slotType) {
    const t = String(slotType || '').toUpperCase();
    if (t === 'SMALL') return 'S';
    if (t === 'MEDIUM') return 'M';
    if (t === 'LARGE') return 'L';
    return '';
}

export function friendlyStatusLabel(status) {
    const s = String(status || '').toUpperCase();
    if (s === 'AVAILABLE') return 'Kosong';
    if (s === 'RESERVED') return 'Dipesan';
    if (s === 'OCCUPIED') return 'Terisi';
    return s || '—';
}

export function friendlyNodeLabel(node) {
    if (!node) return '—';
    const type = String(node.type || '').toUpperCase();
    if (type === 'ENTRY') return `Gerbang ${node.code === 'Entrance' || node.code === 'ENTRY' ? 'Utama' : node.code}`;
    if (type === 'RAMP') return `Ramp ${node.code}`;
    if (type === 'SLOT') return `Slot ${node.code}`;
    return `Simpang ${node.code}`;
}

/**
 * Pixel-accurate architectural coordinates (viewBox 820 x 560) matching the user's exact 2-floor blueprint.
 * Every driving corridor runs STRICTLY BETWEEN / AROUND the 4 enclosed parking islands — ZERO overlap!
 */
const BLUEPRINTS = {
    L1: {
        floorBadge: { x: 26, y: 506, color: '#e879f9', text: '#0f172a' },
        mainAisleX: 300,
        exitX: 300,
        leftLoopX: 74,
        rightLoopX: 726,
        topAisleY: 96,
        midAisleY: 262,
        lowerAisleY: 326,
        entryY: 522,
        n1Y: 468,
        // 4 double-walled parking bay islands with clean breathing room around EVERY road
        islands: [
            { x: 112, y: 126, w: 150, h: 108, openBottom: true },  // Top-Left: [A]
            { x: 340, y: 126, w: 344, h: 108, openBottom: true },  // Top-Right: [B, C, D]
            { x: 112, y: 356, w: 150, h: 108, openTop: true },     // Bottom-Left: [E]
            { x: 340, y: 356, w: 344, h: 108, openTop: true },     // Bottom-Right: [F, G, H]
        ],
        // Median green planters cleanly dividing lower aisle and mid aisle
        planters: [
            { x: 187, y: 294, w: 116 },
            { x: 512, y: 294, w: 248 },
        ],
        // Exact slot boxes inside the 4 islands (5.5m LARGE taller than 4.8m MEDIUM)
        slots: {
            A: { x: 154, y: 136, w: 66, h: 86, facingUp: false },
            B: { x: 364, y: 136, w: 66, h: 72, facingUp: false },
            C: { x: 479, y: 136, w: 66, h: 86, facingUp: false },
            D: { x: 594, y: 136, w: 66, h: 72, facingUp: false },
            E: { x: 154, y: 382, w: 66, h: 72, facingUp: true },
            F: { x: 364, y: 368, w: 66, h: 86, facingUp: true },
            G: { x: 479, y: 382, w: 66, h: 72, facingUp: true },
            H: { x: 594, y: 368, w: 66, h: 86, facingUp: true },
        },
        nodes: {
            ENTRY:        { x: 300, y: 522 },
            N1:           { x: 300, y: 492 },
            N2:           { x: 74,  y: 326 },
            N3:           { x: 726, y: 326 },
            N4:           { x: 74,  y: 262 },
            N5:           { x: 726, y: 262 },
            N6:           { x: 74,  y: 96  },
            N7:           { x: 726, y: 96  },
            'L1-RAMP-UP': { x: 752, y: 492 },
        },
        // Logical connected road network around the 4 parking islands (ZERO collisions!)
        roads: [
            // 1. Main central vertical spine (ENTRY -> N1 -> center -> EXIT)
            { d: 'M 300 522 L 300 32' },
            // 2. Ramp Up approach road BELOW bottom-right island [F, G, H]
            { d: 'M 300 492 L 774 492' },
            // 3. Lower horizontal aisle (feeds E on left, F/G/H on right)
            { d: 'M 74 326 L 726 326' },
            // 4. Mid horizontal aisle (feeds A on left, B/C/D on right)
            { d: 'M 74 262 L 726 262' },
            // 5. Top horizontal exit collector (N6 -> center EXIT <- N7 <- RAMP DOWN)
            { d: 'M 34 96 L 774 96' },
            // 6. Left outer loop (N2 -> N4 -> N6, all UP ↑)
            { d: 'M 74 96 L 74 326' },
            // 7. Right outer loop (N3 -> N5 -> N7, all UP ↑)
            { d: 'M 726 96 L 726 326' },
        ],
        labels: [
            { x: 52,  y: 182, text: '6m', rot: -90, edgeCode: 'N4-N6' },
            { x: 748, y: 182, text: '8m', rot: 90,  edgeCode: 'N5-N7' },
            { x: 278, y: 182, text: '7m', rot: -90, edgeCode: 'N4-N5' },
            { x: 420, y: 246, text: '8m', rot: 0,   edgeCode: 'N5-N4' },
            { x: 52,  y: 294, text: '6m', rot: -90, edgeCode: 'N2-N4' },
            { x: 748, y: 294, text: '6m', rot: 90,  edgeCode: 'N3-N5' },
            { x: 187, y: 344, text: '5m', rot: 0,   edgeCode: 'N1-N2' },
            { x: 512, y: 344, text: '7m', rot: 0,   edgeCode: 'N1-N3' },
            { x: 274, y: 500, text: '5m', rot: 0,   edgeCode: 'ENTRY-N1' },
            { x: 540, y: 514, text: '10m ke Ramp', rot: 0, edgeCode: 'N1-L1-RAMP-UP', suffix: ' ke Ramp' },
        ],
        // 100% consistent ONE-WAY traffic flow — ZERO head-on arrows!
        arrows: [
            // Main center spine: all UP ↑ (ENTRY -> EXIT)
            { x: 300, y: 414, angle: -90 },
            { x: 300, y: 182, angle: -90 },
            { x: 300, y: 60,  angle: -90 },
            // Ramp Up branch: RIGHT →
            { x: 520, y: 492, angle: 0 },
            // Lower aisle: splits LEFT ← to N2, RIGHT → to N3
            { x: 188, y: 326, angle: 180 },
            { x: 512, y: 326, angle: 0 },
            // Outer loops: smoothly UP ↑ (N2->N4->N6, N3->N5->N7)
            { x: 74,  y: 294, angle: -90 },
            { x: 74,  y: 182, angle: -90 },
            { x: 726, y: 294, angle: -90 },
            { x: 726, y: 182, angle: -90 },
            // Mid aisle: feeds cleanly INTO center exit spine (N4→center, center←N5)
            { x: 188, y: 262, angle: 0 },
            { x: 512, y: 262, angle: 180 },
            // Top exit collector: feeds cleanly INTO EXIT ↑ (and left EXIT ←)
            { x: 188, y: 96,  angle: 0 },
            { x: 512, y: 96,  angle: 180 },
            { x: 52,  y: 96,  angle: 180 },
            { x: 748, y: 96,  angle: 180 },
        ],
        hasEntry: true,
        exitLabel: 'EXIT ↑',
        leftExit: true,
        rampUp: { x: 774, y: 454, w: 34, h: 78, text: 'RAMP UP' },
        rampDown: { x: 774, y: 58, w: 34, h: 78, text: 'RAMP DOWN' },
        nodeLabels: [
            { x: 322, y: 478, text: 'N1' },
            { x: 96,  y: 340, text: 'N2' },
            { x: 704, y: 340, text: 'N3' },
            { x: 96,  y: 250, text: 'N4' },
            { x: 704, y: 250, text: 'N5' },
            { x: 96,  y: 82,  text: 'N6' },
            { x: 704, y: 82,  text: 'N7' },
        ],
    },
    L2: {
        floorBadge: { x: 26, y: 506, color: '#22d3ee', text: '#0f172a' },
        mainAisleX: 520,
        exitX: 520,
        leftLoopX: 74,
        rightLoopX: 726,
        topAisleY: 96,
        midAisleY: 262,
        lowerAisleY: 326,
        islands: [
            { x: 112, y: 126, w: 344, h: 108, openBottom: true },  // Top-Left: [I, J, K]
            { x: 558, y: 126, w: 146, h: 108, openBottom: true },  // Top-Right: [L]
            { x: 112, y: 356, w: 344, h: 108, openTop: true },     // Bottom-Left: [M, N, O]
            { x: 558, y: 356, w: 146, h: 108, openTop: true },     // Bottom-Right: [P]
        ],
        planters: [
            { x: 284, y: 294, w: 248 },
            { x: 631, y: 294, w: 114 },
        ],
        slots: {
            I: { x: 136, y: 136, w: 66, h: 86, facingUp: false },
            J: { x: 251, y: 136, w: 66, h: 72, facingUp: false },
            K: { x: 366, y: 136, w: 66, h: 86, facingUp: false },
            L: { x: 598, y: 136, w: 66, h: 72, facingUp: false },
            M: { x: 136, y: 382, w: 66, h: 72, facingUp: true },
            N: { x: 251, y: 368, w: 66, h: 86, facingUp: true },
            O: { x: 366, y: 382, w: 66, h: 72, facingUp: true },
            P: { x: 598, y: 368, w: 66, h: 86, facingUp: true },
        },
        nodes: {
            'L2-RAMP-UP': { x: 752, y: 492 },
            N8:           { x: 520, y: 492 },
            N9:           { x: 74,  y: 326 },
            N10:          { x: 726, y: 326 },
            N11:          { x: 74,  y: 262 },
            N12:          { x: 726, y: 262 },
            N13:          { x: 74,  y: 96  },
            N14:          { x: 726, y: 96  },
        },
        roads: [
            // 1. Main vertical spine on right side (N8 -> center -> EXIT)
            { d: 'M 520 492 L 520 32' },
            // 2. Ramp Up entry road BELOW bottom-right island [P] (RAMP UP <- N8)
            { d: 'M 520 492 L 774 492' },
            // 3. Lower horizontal aisle
            { d: 'M 74 326 L 726 326' },
            // 4. Mid horizontal aisle
            { d: 'M 74 262 L 726 262' },
            // 5. Top horizontal exit collector (connects to RAMP DOWN on top-right)
            { d: 'M 74 96 L 774 96' },
            // 6. Left outer loop (N9 -> N11 -> N13, all UP ↑)
            { d: 'M 74 96 L 74 326' },
            // 7. Right outer loop (N10 -> N12 -> N14, all UP ↑)
            { d: 'M 726 96 L 726 326' },
        ],
        labels: [
            { x: 52,  y: 182, text: '8m', rot: -90, edgeCode: 'N11-N13' },
            { x: 748, y: 182, text: '6m', rot: 90,  edgeCode: 'N12-N14' },
            { x: 542, y: 182, text: '7m', rot: -90, edgeCode: 'N11-N12' },
            { x: 420, y: 246, text: '8m', rot: 0,   edgeCode: 'N12-N11' },
            { x: 52,  y: 294, text: '6m', rot: -90, edgeCode: 'N9-N11' },
            { x: 748, y: 294, text: '6m', rot: 90,  edgeCode: 'N10-N12' },
            { x: 284, y: 344, text: '7m', rot: 0,   edgeCode: 'N8-N9' },
            { x: 631, y: 344, text: '5m', rot: 0,   edgeCode: 'N8-N10' },
            { x: 640, y: 514, text: '10m dari Ramp', rot: 0, edgeCode: 'L2-RAMP-UP-N8', suffix: ' dari Ramp' },
        ],
        // Mirrored ONE-WAY traffic flow from L2-RAMP-UP -> N8 -> all slots -> EXIT / RAMP DOWN
        arrows: [
            // Ramp Up arrival: LEFT ← into N8
            { x: 646, y: 492, angle: 180 },
            // Main spine: UP ↑
            { x: 520, y: 414, angle: -90 },
            { x: 520, y: 182, angle: -90 },
            { x: 520, y: 60,  angle: -90 },
            // Lower aisle: splits LEFT ← to N9, RIGHT → to N10
            { x: 284, y: 326, angle: 180 },
            { x: 630, y: 326, angle: 0 },
            // Outer loops: smoothly UP ↑
            { x: 74,  y: 294, angle: -90 },
            { x: 74,  y: 182, angle: -90 },
            { x: 726, y: 294, angle: -90 },
            { x: 726, y: 182, angle: -90 },
            // Mid aisle: feeds INTO main spine
            { x: 284, y: 262, angle: 0 },
            { x: 630, y: 262, angle: 180 },
            // Top exit collector: feeds toward EXIT ↑ & RAMP DOWN →
            { x: 284, y: 96,  angle: 0 },
            { x: 630, y: 96,  angle: 0 },
            { x: 748, y: 96,  angle: 0 },
        ],
        hasEntry: false,
        exitLabel: 'EXIT ↑',
        leftExit: false,
        rampUp: { x: 774, y: 454, w: 34, h: 78, text: 'RAMP UP' },
        rampDown: { x: 774, y: 58, w: 34, h: 78, text: 'RAMP DOWN' },
        nodeLabels: [
            { x: 498, y: 478, text: 'N8' },
            { x: 96,  y: 340, text: 'N9' },
            { x: 704, y: 340, text: 'N10' },
            { x: 96,  y: 250, text: 'N11' },
            { x: 704, y: 250, text: 'N12' },
            { x: 96,  y: 82,  text: 'N13' },
            { x: 704, y: 82,  text: 'N14' },
        ],
    },
};

function drawPlanterIsland(x, y, width) {
    const g = svgEl('g');
    const h = 20;
    g.appendChild(svgEl('rect', {
        x: x - width / 2, y: y - h / 2, width, height: h, rx: 10,
        fill: '#e2e8f0', stroke: '#64748b', 'stroke-width': 1.5,
    }));
    g.appendChild(svgEl('rect', {
        x: x - width / 2 + 4, y: y - h / 2 + 3.5, width: width - 8, height: h - 7, rx: 6,
        fill: '#14532d', opacity: 0.35,
    }));
    const step = 18;
    const count = Math.max(2, Math.floor((width - 20) / step));
    const startX = x - ((count - 1) * step) / 2;
    for (let i = 0; i < count; i++) {
        const bx = startX + i * step;
        g.appendChild(svgEl('circle', { cx: bx, cy: y, r: 7, fill: '#16a34a' }));
        g.appendChild(svgEl('circle', { cx: bx - 2.5, cy: y - 2, r: 4.2, fill: '#22c55e' }));
        g.appendChild(svgEl('circle', { cx: bx + 2.5, cy: y + 1.5, r: 3.4, fill: '#15803d' }));
    }
    return g;
}

function drawTopDownCar(cx, cy, color = '#475569', roofColor = '#64748b', facingUp = false) {
    const g = svgEl('g', {
        transform: `translate(${cx} ${cy}) rotate(${facingUp ? 0 : 180})`,
    });
    g.appendChild(svgEl('rect', {
        x: -13, y: -22, width: 26, height: 44, rx: 8,
        fill: '#0f172a', opacity: 0.24, transform: 'translate(1.5 2)',
    }));
    g.appendChild(svgEl('rect', {
        x: -13, y: -22, width: 26, height: 44, rx: 8,
        fill: color, stroke: '#1e293b', 'stroke-width': 0.9,
    }));
    g.appendChild(svgEl('path', {
        d: 'M -9 -7 Q 0 -13 9 -7 L 7.5 -1 Q 0 -4 -7.5 -1 Z',
        fill: '#bae6fd', opacity: 0.9,
    }));
    g.appendChild(svgEl('path', {
        d: 'M -8 9 L 8 9 L 7.2 15 Q 0 17 -7.2 15 Z',
        fill: '#94a3b8', opacity: 0.85,
    }));
    g.appendChild(svgEl('rect', { x: -8, y: -2, width: 16, height: 11.5, rx: 3, fill: roofColor }));
    g.appendChild(svgEl('rect', { x: -15.5, y: -6, width: 3, height: 5, rx: 1, fill: color }));
    g.appendChild(svgEl('rect', { x: 12.5, y: -6, width: 3, height: 5, rx: 1, fill: color }));
    g.appendChild(svgEl('rect', { x: -9, y: -21.5, width: 4.5, height: 2.2, rx: 1, fill: '#fef08a' }));
    g.appendChild(svgEl('rect', { x: 4.5, y: -21.5, width: 4.5, height: 2.2, rx: 1, fill: '#fef08a' }));
    g.appendChild(svgEl('rect', { x: -9, y: 19, width: 4.5, height: 2, rx: 1, fill: '#ef4444' }));
    g.appendChild(svgEl('rect', { x: 4.5, y: 19, width: 4.5, height: 2, rx: 1, fill: '#ef4444' }));
    return g;
}

/**
 * Draw a real slot bay inside one of the 4 enclosed parking islands.
 */
function drawBlueprintBay(box, slot, opts) {
    const { isSelected, dimmed, floorCode, interactive } = opts;
    const status = String(slot.status || 'AVAILABLE').toUpperCase();
    const isOccupied = status === 'OCCUPIED';
    const isReserved = status === 'RESERVED';
    const isL2 = floorCode === 'L2';
    const cx = box.x + box.w / 2;
    const cy = box.y + box.h / 2;

    const g = svgEl('g', {
        opacity: dimmed ? 0.2 : 1,
        'data-slot-code': slot.code,
    });
    if (interactive) g.style.cursor = 'pointer';

    // Exact blueprint colors: L1 yellow, L2 cyan (matching user's image!)
    let fill = isL2 ? '#22d3ee' : '#fef08a';
    let border = isL2 ? '#0e7490' : '#475569';
    let textColor = '#0f172a';
    let subColor = isL2 ? '#164e63' : '#334155';
    let ledColor = '#16a34a';

    if (isSelected) {
        fill = '#0f766e';
        border = '#5eead4';
        textColor = '#ffffff';
        subColor = '#ccfbf1';
        ledColor = '#2dd4bf';
    } else if (isOccupied) {
        fill = '#e2e8f0';
        border = '#64748b';
        ledColor = '#dc2626';
    } else if (isReserved) {
        fill = '#fef3c7';
        border = '#d97706';
        ledColor = '#f59e0b';
    }

    if (isSelected) {
        g.appendChild(svgEl('rect', {
            x: box.x - 4, y: box.y - 4, width: box.w + 8, height: box.h + 8, rx: 6,
            fill: '#2dd4bf', opacity: 0.45, class: 'driver-pulse-ring',
        }));
    }

    // Slot rectangle
    g.appendChild(svgEl('rect', {
        x: box.x, y: box.y, width: box.w, height: box.h, rx: 2,
        fill, stroke: border, 'stroke-width': isSelected ? 3 : 1.6,
        filter: isSelected ? 'url(#sp-shadow)' : undefined,
    }));

    // Live IoT LED status dot on the open aisle side
    const ledY = box.facingUp ? box.y + 9 : box.y + box.h - 9;
    g.appendChild(svgEl('circle', { cx, cy: ledY, r: 5.5, fill: ledColor, opacity: 0.25 }));
    g.appendChild(svgEl('circle', { cx, cy: ledY, r: 3.5, fill: ledColor, stroke: '#0f172a', 'stroke-width': 0.8 }));

    if (isOccupied) {
        g.appendChild(drawTopDownCar(cx, cy, '#475569', '#64748b', !box.facingUp));
        g.appendChild(svgEl('rect', {
            x: cx - 14, y: cy - 8, width: 28, height: 16, rx: 4, fill: '#0f172a', opacity: 0.9,
        }));
        const t = svgEl('text', {
            x: cx, y: cy + 4, 'text-anchor': 'middle', 'font-size': 11, 'font-weight': 800, fill: '#f8fafc',
        });
        t.textContent = slot.code;
        g.appendChild(t);
    } else if (isReserved) {
        g.appendChild(drawTopDownCar(cx, cy, '#d97706', '#f59e0b', !box.facingUp));
        g.appendChild(svgEl('rect', {
            x: cx - 14, y: cy - 8, width: 28, height: 16, rx: 4, fill: '#78350f', opacity: 0.92,
        }));
        const t = svgEl('text', {
            x: cx, y: cy + 4, 'text-anchor': 'middle', 'font-size': 11, 'font-weight': 800, fill: '#fef3c7',
        });
        t.textContent = slot.code;
        g.appendChild(t);
    } else {
        // Bold centered stall letter (A..P)
        const t = svgEl('text', {
            x: cx, y: cy + 2, 'text-anchor': 'middle', 'font-size': 20, 'font-weight': 900, fill: textColor,
        });
        t.textContent = slot.code;
        g.appendChild(t);

        // Exact real-world dimensions printed on the stall
        const dim = isSelected ? 'TUJUAN' : `${slot.length_m ?? ''}×${slot.width_m ?? ''}m`;
        const sub = svgEl('text', {
            x: cx, y: cy + 16, 'text-anchor': 'middle', 'font-size': 8.5, 'font-weight': 700, fill: subColor,
        });
        sub.textContent = dim;
        g.appendChild(sub);
    }

    return g;
}

/**
 * Draw a double-walled architectural island container enclosing each slot group.
 */
function drawIslandWalls(isl) {
    const g = svgEl('g');
    const pad = 4;
    // White concrete island interior
    g.appendChild(svgEl('rect', {
        x: isl.x, y: isl.y, width: isl.w, height: isl.h,
        fill: '#f8fafc',
    }));
    // Double-line outer wall
    const drawSide = (x1, y1, x2, y2, ox, oy) => {
        g.appendChild(svgEl('line', { x1, y1, x2, y2, stroke: '#334155', 'stroke-width': 2 }));
        g.appendChild(svgEl('line', {
            x1: x1 + ox, y1: y1 + oy, x2: x2 + ox, y2: y2 + oy,
            stroke: '#334155', 'stroke-width': 1.2,
        }));
    };
    drawSide(isl.x, isl.y, isl.x, isl.y + isl.h, pad, 0);                        // Left wall
    drawSide(isl.x + isl.w, isl.y, isl.x + isl.w, isl.y + isl.h, -pad, 0);      // Right wall
    if (!isl.openTop) {
        drawSide(isl.x, isl.y, isl.x + isl.w, isl.y, 0, pad);                   // Top wall
    }
    if (!isl.openBottom) {
        drawSide(isl.x, isl.y + isl.h, isl.x + isl.w, isl.y + isl.h, 0, -pad);  // Bottom wall
    }
    return g;
}

/**
 * Compute hazard overlay path for a blocked edge without painting over
 * shared central spines (e.g. N8-N9 only marks the left branch, leaving
 * the central spine clean for the N8-N10 reroute).
 */
function blockedCorridorPath(edgeCode, bp, edgesByCode) {
    const edge = edgesByCode?.get(edgeCode);
    const a = edge?.from_node_code ?? edgeCode.split('-')[0];
    const b = edge?.to_node_code ?? edgeCode.split('-').slice(1).join('-');
    const p1 = bp.nodes[a];
    const p2 = bp.nodes[b];
    if (p1 && p2) {
        if (Math.abs(p1.x - p2.x) < 10 || Math.abs(p1.y - p2.y) < 10) {
            return `M ${p1.x} ${p1.y} L ${p2.x} ${p2.y}`;
        }
        // Spine-to-branch L-turn (e.g. N1-N2, N1-N3, N8-N9, N8-N10):
        // mark only the branch segment after the junction so the opposite branch stays visually clear.
        const branchNode = Math.abs(p1.x - bp.mainAisleX) < 10 ? p2 : p1;
        const startX = branchNode.x < bp.mainAisleX ? bp.mainAisleX - 18 : bp.mainAisleX + 18;
        return `M ${startX} ${branchNode.y} L ${branchNode.x} ${branchNode.y}`;
    }
    return routeCorridorPath(edgeCode, bp, edgesByCode);
}

/**
 * Compute clean orthogonal corridor polyline for any active route edge on L1 or L2.
 * Uses the real topology edge's from_node_code / to_node_code so multi-hyphen codes
 * like N1-L1-RAMP-UP and L2-RAMP-UP-N8 draw accurately.
 */
function routeCorridorPath(edgeCode, bp, edgesByCode) {
    const edge = edgesByCode?.get(edgeCode);
    const a = edge?.from_node_code ?? edgeCode.split('-')[0];
    const b = edge?.to_node_code ?? edgeCode.split('-').slice(1).join('-');
    const p1 = bp.nodes[a];
    const p2 = bp.nodes[b];
    if (p1 && p2) {
        if (Math.abs(p1.x - p2.x) < 10 || Math.abs(p1.y - p2.y) < 10) {
            return `M ${p1.x} ${p1.y} L ${p2.x} ${p2.y}`;
        }
        return `M ${p1.x} ${p1.y} L ${bp.mainAisleX} ${p1.y} L ${bp.mainAisleX} ${p2.y} L ${p2.x} ${p2.y}`;
    }
    // Slot spur into a stall center
    const slotBox = bp.slots[b] || bp.slots[a];
    if (slotBox) {
        const scx = slotBox.x + slotBox.w / 2;
        const scy = slotBox.y + slotBox.h / 2;
        const aisleY = slotBox.facingUp ? bp.lowerAisleY : bp.midAisleY;
        const anchorNode = bp.nodes[slotBox === bp.slots[b] ? a : b];
        if (anchorNode && Math.abs(anchorNode.x - scx) > 10) {
            return `M ${anchorNode.x} ${aisleY} L ${scx} ${aisleY} L ${scx} ${scy}`;
        }
        return `M ${bp.mainAisleX} ${aisleY} L ${scx} ${aisleY} L ${scx} ${scy}`;
    }
    return null;
}

/**
 * Render the EXACT pixel-accurate 2-floor blueprint for L1 and L2!
 */
function renderBlueprintFloor(svg, topology, floorCode, options = {}) {
    const bp = BLUEPRINTS[floorCode];
    const width = 820;
    const height = 560;
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);

    const defs = svgEl('defs');
    const gridPat = svgEl('pattern', { id: 'sp-cad-grid', width: 24, height: 24, patternUnits: 'userSpaceOnUse' });
    gridPat.appendChild(svgEl('rect', { width: 24, height: 24, fill: '#f8fafc' }));
    gridPat.appendChild(svgEl('path', { d: 'M 24 0 L 0 0 0 24', fill: 'none', stroke: '#e2e8f0', 'stroke-width': 0.8 }));
    defs.appendChild(gridPat);

    const hazardPat = svgEl('pattern', { id: 'sp-hazard', width: 10, height: 10, patternUnits: 'userSpaceOnUse', patternTransform: 'rotate(45)' });
    hazardPat.appendChild(svgEl('rect', { width: 10, height: 10, fill: '#dc2626' }));
    hazardPat.appendChild(svgEl('rect', { width: 5, height: 10, fill: '#fef2f2' }));
    defs.appendChild(hazardPat);

    const shadow = svgEl('filter', { id: 'sp-shadow', x: '-20%', y: '-20%', width: '140%', height: '140%' });
    shadow.appendChild(svgEl('feDropShadow', { dx: 0, dy: 2, stdDeviation: 2.5, 'flood-color': '#0f172a', 'flood-opacity': 0.2 }));
    defs.appendChild(shadow);
    svg.appendChild(defs);

    // 1. Clean CAD blueprint grid background & bold outer perimeter wall
    svg.appendChild(svgEl('rect', { x: 0, y: 0, width, height, fill: '#e2e8f0' }));
    svg.appendChild(svgEl('rect', {
        x: 10, y: 10, width: width - 20, height: height - 20, rx: 10,
        fill: 'url(#sp-cad-grid)', stroke: '#1e293b', 'stroke-width': 3,
    }));

    // 2. Smooth Asphalt Driving Corridors (strictly AROUND the 4 islands!)
    const roadLayer = svgEl('g');
    bp.roads.forEach((r) => {
        roadLayer.appendChild(svgEl('path', {
            d: r.d, fill: 'none', stroke: '#cbd5e1', 'stroke-width': 44,
            'stroke-linecap': 'square', 'stroke-linejoin': 'round',
        }));
    });
    bp.roads.forEach((r) => {
        roadLayer.appendChild(svgEl('path', {
            d: r.d, fill: 'none', stroke: '#e2e8f0', 'stroke-width': 38,
            'stroke-linecap': 'square', 'stroke-linejoin': 'round',
        }));
    });
    svg.appendChild(roadLayer);

    // 3. Directional Traffic Arrows inside corridors
    const arrowLayer = svgEl('g');
    bp.arrows.forEach(({ x, y, angle }) => {
        const g = svgEl('g', { transform: `translate(${x} ${y}) rotate(${angle})` });
        g.appendChild(svgEl('line', { x1: -14, y1: 0, x2: 10, y2: 0, stroke: '#334155', 'stroke-width': 1.8 }));
        g.appendChild(svgEl('path', { d: 'M 4 -4.5 L 13 0 L 4 4.5 z', fill: '#334155' }));
        arrowLayer.appendChild(g);
    });
    svg.appendChild(arrowLayer);

    // 4. Four Double-Walled Parking Islands
    bp.islands.forEach((isl) => svg.appendChild(drawIslandWalls(isl)));

    // 5. Green Median Planter Islands
    bp.planters.forEach((pl) => svg.appendChild(drawPlanterIsland(pl.x, pl.y, pl.w)));

    // 6. Active Route & Blocked Edge Overlays
    // Always trust LIVE topology.blocked_edge_codes so red hazard lines disappear immediately upon CLEAR.
    const liveBlocked = Array.isArray(topology.blocked_edge_codes)
        ? topology.blocked_edge_codes
        : (options.blockedEdgeCodes || []);
    const blockedSet = new Set(liveBlocked);
    const routeEdges = options.routeEdgeCodes || [];

    const slotsByCode = new Map((topology.slots || []).map((s) => [s.code, s]));
    const edgesByCode = new Map((topology.edges || []).map((e) => [e.code, e]));
    const overlayLayer = svgEl('g');
    blockedSet.forEach((code) => {
        const d = blockedCorridorPath(code, bp, edgesByCode);
        if (!d) return;
        overlayLayer.appendChild(svgEl('path', {
            d, fill: 'none', stroke: 'url(#sp-hazard)', 'stroke-width': 12, 'stroke-linecap': 'round',
        }));
    });

    // Determine target slot approach geometry so the final route edge stops
    // right in front of the target slot instead of overshooting to the outer anchor node.
    const destCode = options.selectedSlotCode;
    const destBox = destCode ? bp.slots[destCode] : null;
    const destSlot = destCode ? slotsByCode.get(destCode) : null;
    const destAnchor = destSlot?.anchor_node_code || null;
    const destGeom = destBox ? {
        scx: destBox.x + destBox.w / 2,
        scy: destBox.y + destBox.h / 2,
        aisleY: destBox.facingUp ? bp.lowerAisleY : bp.midAisleY,
    } : null;

    // Identify the last route edge on this floor that arrives at the destination slot's anchor node.
    let finalApproachEdgeCode = null;
    if (destGeom && destAnchor) {
        for (let i = routeEdges.length - 1; i >= 0; i -= 1) {
            const code = routeEdges[i];
            if (blockedSet.has(code)) continue;
            const edge = edgesByCode.get(code);
            if (!edge) continue;
            if (edge.to_node_code === destAnchor && bp.nodes[edge.from_node_code] && bp.nodes[edge.to_node_code]) {
                finalApproachEdgeCode = code;
                break;
            }
        }
    }

    routeEdges.forEach((code) => {
        if (blockedSet.has(code)) return;
        const edge = edgesByCode.get(code);
        let d = null;

        if (destGeom && code === finalApproachEdgeCode && edge) {
            const p1 = bp.nodes[edge.from_node_code];
            const p2 = bp.nodes[edge.to_node_code];
            if (p1 && p2) {
                if (Math.abs(p1.y - destGeom.aisleY) < 10 && Math.abs(p2.y - destGeom.aisleY) < 10) {
                    // Horizontal aisle edge (e.g. N4->N5, N12->N11): stop right at slot center X.
                    d = `M ${p1.x} ${destGeom.aisleY} L ${destGeom.scx} ${destGeom.aisleY}`;
                } else if (Math.abs(p2.y - destGeom.aisleY) < 10 && Math.abs(p1.y - p2.y) >= 10 && Math.abs(p1.x - p2.x) >= 10) {
                    // Spine-to-aisle turn (e.g. N1->N2, N1->N3, N8->N9, N8->N10): stop at slot center X.
                    d = `M ${p1.x} ${p1.y} L ${bp.mainAisleX} ${p1.y} L ${bp.mainAisleX} ${destGeom.aisleY} L ${destGeom.scx} ${destGeom.aisleY}`;
                } else if (Math.abs(p1.x - p2.x) < 10 && Math.abs(p2.y - destGeom.aisleY) < 10) {
                    // Vertical outer loop edge arriving at aisleY (e.g. N2->N4, N10->N12): turn onto aisle up to slot center X.
                    d = `M ${p1.x} ${p1.y} L ${p2.x} ${p2.y} L ${destGeom.scx} ${destGeom.aisleY}`;
                }
            }
        }

        // Skip slot-spur edge duplication when we draw the clean final spur right below.
        if (destGeom && edge && (edge.from_node_code === destCode || edge.to_node_code === destCode)) {
            return;
        }

        if (!d) {
            d = routeCorridorPath(code, bp, edgesByCode);
        }
        if (!d) return;
        overlayLayer.appendChild(svgEl('path', {
            d, fill: 'none', stroke: '#0284c7', 'stroke-width': 9, opacity: 0.25, 'stroke-linecap': 'round', 'stroke-linejoin': 'round',
        }));
        overlayLayer.appendChild(svgEl('path', {
            d, fill: 'none', stroke: '#0284c7', 'stroke-width': 4, 'stroke-linecap': 'round', 'stroke-linejoin': 'round',
            class: 'route-flow-line',
        }));
    });

    // Defer final approach spur until after slotLayer so the slot box never covers the route tip.
    svg.appendChild(overlayLayer);

    // 7. Parking Slots from Live Database (A-H on L1, I-P on L2)
    const selectedSlotCode = options.selectedSlotCode || null;
    const slotFilter = options.slotFilter || 'ALL';
    const slotLayer = svgEl('g');

    let freeCount = 0;
    let totalCount = 0;

    Object.entries(bp.slots).forEach(([code, box]) => {
        const slot = slotsByCode.get(code) || {
            code, status: 'AVAILABLE', slot_type: box.h > 80 ? 'LARGE' : 'MEDIUM',
            length_m: box.h > 80 ? 5.5 : 4.8, width_m: box.h > 80 ? 3.0 : 2.8,
        };
        totalCount += 1;
        if (String(slot.status || '').toUpperCase() === 'AVAILABLE') freeCount += 1;

        const status = String(slot.status || 'AVAILABLE').toUpperCase();
        const slotType = String(slot.slot_type || '').toUpperCase();
        let dimmed = false;
        if (slotFilter === 'AVAILABLE' && status !== 'AVAILABLE') dimmed = true;
        if (['SMALL', 'MEDIUM', 'LARGE'].includes(slotFilter) && slotType !== slotFilter) dimmed = true;

        const bay = drawBlueprintBay(box, slot, {
            isSelected: code === selectedSlotCode,
            dimmed,
            floorCode,
            interactive: Boolean(options.onSlotClick),
        });
        if (options.onSlotClick) {
            bay.addEventListener('click', (e) => {
                e.stopPropagation();
                options.onSlotClick(slot);
            });
        }
        slotLayer.appendChild(bay);
    });
    // 7b. Dynamic overflow row for ANY extra slots added via /operator/topology on L1/L2
    const floorNodeSet = new Set(
        (topology.nodes || []).filter((n) => n.floor_code === floorCode).map((n) => n.code),
    );
    const bpCodes = new Set(Object.keys(bp.slots));
    const extraSlots = (topology.slots || []).filter((s) => {
        if (bpCodes.has(s.code)) return false;
        const ownNode = (topology.nodes || []).find((n) => n.code === s.code && n.type === 'SLOT');
        if (ownNode) return ownNode.floor_code === floorCode;
        return floorNodeSet.has(s.anchor_node_code);
    });

    if (extraSlots.length > 0) {
        const stripY = 496;
        const startX = 212;
        const boxW = 54;
        const boxH = 44;
        const gap = 8;

        const extraLbl = svgEl('text', {
            x: startX, y: stripY - 6, 'font-size': 7.5, 'font-weight': 800, fill: '#475569',
        });
        extraLbl.textContent = `SLOT TAMBAHAN (${extraSlots.length})`;
        slotLayer.appendChild(extraLbl);

        extraSlots.slice(0, 6).forEach((slot, idx) => {
            totalCount += 1;
            if (String(slot.status || '').toUpperCase() === 'AVAILABLE') freeCount += 1;
            const bx = startX + idx * (boxW + gap);
            const status = String(slot.status || 'AVAILABLE').toUpperCase();
            const slotType = String(slot.slot_type || '').toUpperCase();
            let dimmed = false;
            if (slotFilter === 'AVAILABLE' && status !== 'AVAILABLE') dimmed = true;
            if (['SMALL', 'MEDIUM', 'LARGE'].includes(slotFilter) && slotType !== slotFilter) dimmed = true;

            const bay = drawBlueprintBay(
                { x: bx, y: stripY, w: boxW, h: boxH, facingUp: true },
                slot,
                { isSelected: slot.code === selectedSlotCode, dimmed, floorCode, interactive: Boolean(options.onSlotClick) },
            );
            if (options.onSlotClick) {
                bay.addEventListener('click', (e) => {
                    e.stopPropagation();
                    options.onSlotClick(slot);
                });
            }
            slotLayer.appendChild(bay);
        });
    }

    svg.appendChild(slotLayer);

    // 7c. Draw the final glowing blue route spur ABOVE slotLayer so it reaches right into the slot center!
    const currentCodeForSpur = options.currentNodeCode || null;
    const hasActiveRouteOnFloor = routeEdges.length > 0
        || (destAnchor && currentCodeForSpur === destAnchor)
        || (destCode && currentCodeForSpur === destCode);
    if (destGeom && hasActiveRouteOnFloor) {
        const targetY = destGeom.scy;
        const spurD = `M ${destGeom.scx} ${destGeom.aisleY} L ${destGeom.scx} ${targetY}`;
        const spurLayer = svgEl('g', { 'pointer-events': 'none' });
        spurLayer.appendChild(svgEl('path', {
            d: spurD, fill: 'none', stroke: '#0284c7', 'stroke-width': 9, opacity: 0.28, 'stroke-linecap': 'round',
        }));
        spurLayer.appendChild(svgEl('path', {
            d: spurD, fill: 'none', stroke: '#0284c7', 'stroke-width': 4, 'stroke-linecap': 'round',
            class: 'route-flow-line',
        }));
        spurLayer.appendChild(svgEl('circle', {
            cx: destGeom.scx, cy: targetY, r: 5.5, fill: '#2dd4bf', stroke: '#ffffff', 'stroke-width': 1.8,
        }));
        svg.appendChild(spurLayer);
    }

    // 8. Distance & Node Labels along the corridors (dynamic from live DB edge distances)
    bp.labels.forEach(({ x, y, text, rot, edgeCode, suffix }) => {
        let resolvedText = text;
        if (edgeCode && edgesByCode.has(edgeCode)) {
            const dist = Number(edgesByCode.get(edgeCode).distance_m);
            if (Number.isFinite(dist)) {
                const distLabel = Number.isInteger(dist) ? `${dist}m` : `${dist.toFixed(1)}m`;
                resolvedText = `${distLabel}${suffix || ''}`;
            }
        }
        const t = svgEl('text', {
            x, y, 'text-anchor': 'middle', 'font-size': 9.5, 'font-weight': 700, fill: '#334155',
            transform: rot ? `rotate(${rot} ${x} ${y})` : undefined,
        });
        t.textContent = resolvedText;
        svg.appendChild(t);
    });
    bp.nodeLabels.forEach(({ x, y, text }) => {
        const g = svgEl('g');
        g.appendChild(svgEl('rect', {
            x: x - 14, y: y - 9, width: 28, height: 15, rx: 4,
            fill: '#ffffff', stroke: '#94a3b8', 'stroke-width': 1, opacity: 0.92,
        }));
        const t = svgEl('text', {
            x, y: y + 2, 'text-anchor': 'middle', 'font-size': 9, 'font-weight': 800, fill: '#0f172a',
        });
        t.textContent = text;
        g.appendChild(t);
        svg.appendChild(g);
    });

    // 9. EXIT sign (top), optional Left Exit, Ramp Up (bottom-right), Ramp Down (top-right)
    svg.appendChild(svgEl('rect', {
        x: bp.exitX - 44, y: 6, width: 88, height: 24, rx: 4,
        fill: '#ffffff', stroke: '#1e293b', 'stroke-width': 2.2, filter: 'url(#sp-shadow)',
    }));
    const exitTxt = svgEl('text', {
        x: bp.exitX, y: 22, 'text-anchor': 'middle', 'font-size': 11, 'font-weight': 900, fill: '#0f172a',
    });
    exitTxt.textContent = bp.exitLabel;
    svg.appendChild(exitTxt);

    if (bp.leftExit) {
        svg.appendChild(svgEl('rect', {
            x: 6, y: 58, width: 26, height: 64, rx: 4,
            fill: '#ffffff', stroke: '#1e293b', 'stroke-width': 2,
        }));
        const lx = svgEl('text', {
            x: 19, y: 90, 'text-anchor': 'middle', 'font-size': 9.5, 'font-weight': 900, fill: '#0f172a',
            transform: 'rotate(-90 19 90)',
        });
        lx.textContent = 'EXIT';
        svg.appendChild(lx);
    }

    // Ramp Up & Ramp Down boxes
    [bp.rampUp, bp.rampDown].forEach((rm) => {
        svg.appendChild(svgEl('rect', {
            x: rm.x, y: rm.y, width: rm.w, height: rm.h, rx: 4,
            fill: '#ffffff', stroke: '#1e293b', 'stroke-width': 2, filter: 'url(#sp-shadow)',
        }));
        const rt = svgEl('text', {
            x: rm.x + rm.w / 2, y: rm.y + rm.h / 2,
            'text-anchor': 'middle', 'font-size': 8.5, 'font-weight': 900, fill: '#0f172a',
            transform: `rotate(90 ${rm.x + rm.w / 2} ${rm.y + rm.h / 2})`,
        });
        rt.textContent = rm.text;
        svg.appendChild(rt);
    });

    // 10. ENTRY + Polisi Tidur + Red Ultrasonic Sensor (Lantai 1 only; hide IoT hardware label in public driver view)
    if (bp.hasEntry) {
        if (!options.driverView) {
            // Red Ultrasonic Sensor (visible for Operator & Simulator)
            svg.appendChild(svgEl('rect', {
                x: 224, y: 468, width: 16, height: 16, rx: 3,
                fill: '#dc2626', stroke: '#7f1d1d', 'stroke-width': 1.2,
            }));
            svg.appendChild(svgEl('circle', { cx: 232, cy: 476, r: 9, fill: '#ef4444', opacity: 0.25, class: 'driver-pulse-ring' }));
            const usTxt = svgEl('text', {
                x: 216, y: 480, 'text-anchor': 'end', 'font-size': 8.5, 'font-weight': 800, fill: '#991b1b',
            });
            usTxt.textContent = 'Sensor Ultrasonik';
            svg.appendChild(usTxt);
        }

        // Polisi Tidur (speed bump zigzag)
        svg.appendChild(svgEl('path', {
            d: 'M 274 504 l 6 -5 l 6 5 l 6 -5 l 6 5 l 6 -5 l 6 5 l 6 -5 l 6 5',
            fill: 'none', stroke: '#eab308', 'stroke-width': 2.5,
        }));

        // ENTRY Box
        svg.appendChild(svgEl('rect', {
            x: 256, y: 520, width: 88, height: 26, rx: 4,
            fill: '#ffffff', stroke: '#1e293b', 'stroke-width': 2.2, filter: 'url(#sp-shadow)',
        }));
        const eTxt = svgEl('text', {
            x: 300, y: 537, 'text-anchor': 'middle', 'font-size': 11, 'font-weight': 900, fill: '#0f172a',
        });
        eTxt.textContent = 'ENTRY';
        svg.appendChild(eTxt);
    }

    // 11. Floor Title Badge (bottom-left matching the blueprint!)
    const fb = bp.floorBadge;
    const floorObj = (topology.floors || []).find((f) => f.code === floorCode);
    svg.appendChild(svgEl('rect', {
        x: fb.x, y: fb.y, width: 172, height: 34, rx: 6,
        fill: fb.color, stroke: '#1e293b', 'stroke-width': 1.8, filter: 'url(#sp-shadow)',
    }));
    const fTxt = svgEl('text', {
        x: fb.x + 86, y: fb.y + 22, 'text-anchor': 'middle', 'font-size': 12.5, 'font-weight': 900, fill: fb.text,
    });
    fTxt.textContent = `${floorObj?.name || floorCode} · ${freeCount}/${totalCount} Kosong`;
    svg.appendChild(fTxt);

    // 12. Live Animated Driver Marker (enters right inside the assigned parking slot bay upon arrival!)
    const currentCode = options.currentNodeCode;
    let targetPos = null;
    if (currentCode && bp.slots[currentCode]) {
        const sBox = bp.slots[currentCode];
        targetPos = {
            x: sBox.x + sBox.w / 2,
            y: sBox.y + sBox.h / 2,
        };
    } else if (currentCode && destBox && destAnchor && currentCode === destAnchor) {
        // Vehicle has arrived at the destination slot's anchor node -> place marker right inside the parking slot!
        targetPos = {
            x: destBox.x + destBox.w / 2,
            y: destBox.y + destBox.h / 2,
        };
    } else if (currentCode && bp.nodes[currentCode]) {
        targetPos = bp.nodes[currentCode];
    }
    if (targetPos) {
        const prevPos = options.previousDriverFloor === floorCode ? options.previousDriverPos : null;
        const mg = svgEl('g', {
            class: 'driver-marker-group',
            transform: prevPos
                ? `translate(${prevPos.x} ${prevPos.y})`
                : `translate(${targetPos.x} ${targetPos.y})`,
        });
        mg.appendChild(svgEl('circle', { cx: 0, cy: 0, r: 20, fill: '#0284c7', opacity: 0.35, class: 'driver-pulse-ring' }));
        mg.appendChild(svgEl('circle', { cx: 0, cy: 0, r: 10, fill: '#0284c7', stroke: '#ffffff', 'stroke-width': 3, filter: 'url(#sp-shadow)' }));
        mg.appendChild(svgEl('circle', { cx: 0, cy: 0, r: 3.5, fill: '#ffffff' }));
        svg.appendChild(mg);

        if (prevPos) {
            window.requestAnimationFrame(() => {
                mg.setAttribute('transform', `translate(${targetPos.x} ${targetPos.y})`);
            });
        }
        return { driverFloor: floorCode, driverPos: targetPos };
    }

    return null;
}

/**
 * Main exported renderer: uses the exact pixel-accurate blueprint for L1 & L2,
 * and falls back safely to a clean dynamic renderer for any extra custom floors (L3+).
 */
export function renderParkingFloorMap(svg, topology, floorCode, options = {}) {
    if (!svg) return null;
    svg.innerHTML = '';

    if (!topology || !floorCode) {
        svg.setAttribute('viewBox', '0 0 820 560');
        const empty = svgEl('text', {
            x: 410, y: 280, 'text-anchor': 'middle', 'font-size': 15, 'font-weight': 600, fill: '#94a3b8',
        });
        empty.textContent = 'Denah lantai belum tersedia';
        svg.appendChild(empty);
        return null;
    }

    if (BLUEPRINTS[floorCode]) {
        return renderBlueprintFloor(svg, topology, floorCode, options);
    }

    // Dynamic coordinate-based fallback for any extra custom floor (L3, B1, etc.)
    const width = 820;
    const height = 560;
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);

    const defs = svgEl('defs');
    const gridPat = svgEl('pattern', { id: 'sp-cad-dyn', width: 24, height: 24, patternUnits: 'userSpaceOnUse' });
    gridPat.appendChild(svgEl('rect', { width: 24, height: 24, fill: '#f8fafc' }));
    gridPat.appendChild(svgEl('path', { d: 'M 24 0 L 0 0 0 24', fill: 'none', stroke: '#e2e8f0', 'stroke-width': 0.8 }));
    defs.appendChild(gridPat);
    svg.appendChild(defs);

    svg.appendChild(svgEl('rect', { x: 0, y: 0, width, height, fill: '#e2e8f0' }));
    svg.appendChild(svgEl('rect', {
        x: 10, y: 10, width: width - 20, height: height - 20, rx: 10,
        fill: 'url(#sp-cad-dyn)', stroke: '#1e293b', 'stroke-width': 3,
    }));

    const floorNodes = (topology.nodes || []).filter((n) => n.floor_code === floorCode);
    if (floorNodes.length === 0) {
        const empty = svgEl('text', {
            x: 410, y: 280, 'text-anchor': 'middle', 'font-size': 14, 'font-weight': 700, fill: '#64748b',
        });
        empty.textContent = `Belum ada simpang/slot pada lantai ${floorCode}. Tambahkan lewat tab Simpang & Lantai.`;
        svg.appendChild(empty);
        return null;
    }

    const xs = floorNodes.map((n) => Number(n.x));
    const ys = floorNodes.map((n) => Number(n.y));
    const minX = Math.min(...xs);
    const maxX = Math.max(...xs);
    const minY = Math.min(...ys);
    const maxY = Math.max(...ys);
    const spanX = Math.max(maxX - minX, 2);
    const spanY = Math.max(maxY - minY, 2);
    const scale = Math.min((width - 140) / spanX, (height - 140) / spanY);
    const ox = (width - (maxX - minX) * scale) / 2;
    const oy = (height - (maxY - minY) * scale) / 2;
    const proj = (n) => ({ x: ox + (Number(n.x) - minX) * scale, y: oy + (maxY - Number(n.y)) * scale });
    const byCode = new Map(floorNodes.map((n) => [n.code, n]));

    (topology.edges || []).forEach((e) => {
        const a = byCode.get(e.from_node_code);
        const b = byCode.get(e.to_node_code);
        if (!a || !b) return;
        const p1 = proj(a);
        const p2 = proj(b);
        svg.appendChild(svgEl('line', {
            x1: p1.x, y1: p1.y, x2: p2.x, y2: p2.y, stroke: '#cbd5e1', 'stroke-width': 26, 'stroke-linecap': 'round',
        }));
        svg.appendChild(svgEl('line', {
            x1: p1.x, y1: p1.y, x2: p2.x, y2: p2.y, stroke: '#e2e8f0', 'stroke-width': 20, 'stroke-linecap': 'round',
        }));
    });

    floorNodes.forEach((n) => {
        const p = proj(n);
        svg.appendChild(svgEl('circle', {
            cx: p.x, cy: p.y, r: n.type === 'RAMP' ? 12 : 8,
            fill: n.type === 'ENTRY' ? '#10b981' : (n.type === 'RAMP' ? '#f59e0b' : '#334155'),
            stroke: '#ffffff', 'stroke-width': 2,
        }));
        const lbl = svgEl('text', {
            x: p.x, y: p.y - 14, 'text-anchor': 'middle', 'font-size': 10, 'font-weight': 800, fill: '#0f172a',
        });
        lbl.textContent = n.code;
        svg.appendChild(lbl);
    });

    return null;
}
