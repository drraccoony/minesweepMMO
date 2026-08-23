// Read-only board preview renderer. No sockets, no writes — the board's
// final state is embedded once via window.BOARD_STATE at page load, and
// this file only ever draws it. Pan/zoom is purely local canvas math.

const state = window.BOARD_STATE;

const CELL = 32;
const canvas = document.getElementById('preview-canvas');
const ctx = canvas.getContext('2d');

const revealed = new Map(); // idx -> count
for (const [idx, count] of state.revealed) {
    revealed.set(idx, count);
}

const flagged = new Map(); // idx -> {color, username, detonated}
for (const [idx, color, username, detonated] of state.flagged) {
    flagged.set(idx, { color, username, detonated });
}

// Matches PALETTE_MODERN in game.js — the default board theme.
const C = {
    bg: '#0f172a',
    unrevealed: '#334155',
    unrevBorder: '#475569',
    revealed: '#e2e8f0',
    revBorder: '#cbd5e0',
    flagBg: '#7f1d1d',
    detonated: '#ef4444',
    numbers: [
        null,
        '#2563eb', '#16a34a', '#dc2626', '#7c3aed',
        '#9a3412', '#0891b2', '#0f172a', '#64748b',
    ],
};

let pan = { x: 0, y: 0 };
let zoom = 1;
let isDragging = false;
let dragStart = null;
let panStart = null;

function getMinZoom() {
    const cellPxMin = Math.sqrt((canvas.width * canvas.height) / 50000);
    return Math.max(0.03, cellPxMin / CELL);
}

function clampZoom(z) {
    return Math.min(6, Math.max(getMinZoom(), z));
}

function fitToScreen() {
    const pad = 40;
    const zx = (canvas.width - pad) / (state.width * CELL);
    const zy = (canvas.height - pad) / (state.height * CELL);
    zoom = clampZoom(Math.min(zx, zy, 2));
    pan.x = (canvas.width - state.width * CELL * zoom) / 2;
    pan.y = (canvas.height - state.height * CELL * zoom) / 2;
}

function resize() {
    canvas.width = window.innerWidth;
    canvas.height = window.innerHeight;
    fitToScreen();
    render();
}

function render() {
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = C.bg;
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    const cellPx = CELL * zoom;
    const x0 = Math.max(0, Math.floor(-pan.x / cellPx));
    const y0 = Math.max(0, Math.floor(-pan.y / cellPx));
    const x1 = Math.min(state.width - 1, Math.ceil((canvas.width - pan.x) / cellPx));
    const y1 = Math.min(state.height - 1, Math.ceil((canvas.height - pan.y) / cellPx));

    // Below this cell size, even a stroked border is illegible noise — match
    // game.js's own cutoff (render()'s `cellPx < 2` fast path) exactly.
    const ultraFast = cellPx < 2;
    // Below this, keep borders but skip text/icons (matches drawCell()'s cutoff).
    const noText = cellPx < 8;

    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';

    for (let cy = y0; cy <= y1; cy++) {
        for (let cx = x0; cx <= x1; cx++) {
            const idx = cy * state.width + cx;
            const sx = cx * cellPx + pan.x;
            const sy = cy * cellPx + pan.y;
            const flag = flagged.get(idx);
            const isRevealed = revealed.has(idx);

            if (flag?.detonated)   ctx.fillStyle = C.detonated;
            else if (isRevealed)   ctx.fillStyle = C.revealed;
            else if (flag)         ctx.fillStyle = flag.color || C.flagBg;
            else                   ctx.fillStyle = C.unrevealed;

            const inset = ultraFast ? 0.2 : 0;
            ctx.fillRect(sx, sy, cellPx - inset, cellPx - inset);

            if (ultraFast) continue;

            ctx.strokeStyle = isRevealed ? C.revBorder : C.unrevBorder;
            ctx.lineWidth = Math.max(0.5, cellPx * 0.03);
            ctx.strokeRect(sx + 0.5, sy + 0.5, cellPx - 1, cellPx - 1);

            if (noText) continue;

            const midX = sx + cellPx / 2;
            const midY = sy + cellPx / 2;

            if (flag?.detonated) {
                ctx.font = `${Math.round(cellPx * 0.6)}px sans-serif`;
                ctx.fillText('💥', midX, midY);
            } else if (flag) {
                ctx.font = `${Math.round(cellPx * 0.6)}px sans-serif`;
                ctx.fillText('🚩', midX, midY);
            } else if (isRevealed) {
                const count = revealed.get(idx);
                if (count > 0) {
                    ctx.fillStyle = C.numbers[count] ?? C.numbers[8];
                    ctx.font = `bold ${Math.round(cellPx * 0.62)}px monospace`;
                    ctx.fillText(String(count), midX, midY);
                }
            }
        }
    }
}

// ─── Pan / zoom interaction ─────────────────────────────────────────────────

canvas.addEventListener('mousedown', (e) => {
    isDragging = true;
    dragStart = { x: e.clientX, y: e.clientY };
    panStart = { ...pan };
});
window.addEventListener('mousemove', (e) => {
    if (!isDragging) return;
    pan.x = panStart.x + (e.clientX - dragStart.x);
    pan.y = panStart.y + (e.clientY - dragStart.y);
    render();
});
window.addEventListener('mouseup', () => { isDragging = false; });

canvas.addEventListener('wheel', (e) => {
    e.preventDefault();
    const rect = canvas.getBoundingClientRect();
    const mx = e.clientX - rect.left;
    const my = e.clientY - rect.top;
    const worldX = (mx - pan.x) / zoom;
    const worldY = (my - pan.y) / zoom;
    const factor = e.deltaY < 0 ? 1.15 : 1 / 1.15;
    zoom = clampZoom(zoom * factor);
    pan.x = mx - worldX * zoom;
    pan.y = my - worldY * zoom;
    render();
}, { passive: false });

// Single-finger pan; two-finger pinch to zoom.
let touchState = null;
canvas.addEventListener('touchstart', (e) => {
    if (e.touches.length === 1) {
        touchState = { mode: 'pan', x: e.touches[0].clientX, y: e.touches[0].clientY, panStart: { ...pan } };
    } else if (e.touches.length === 2) {
        const dx = e.touches[0].clientX - e.touches[1].clientX;
        const dy = e.touches[0].clientY - e.touches[1].clientY;
        touchState = { mode: 'pinch', dist: Math.hypot(dx, dy), zoomStart: zoom };
    }
}, { passive: true });
canvas.addEventListener('touchmove', (e) => {
    if (!touchState) return;
    e.preventDefault();
    if (touchState.mode === 'pan' && e.touches.length === 1) {
        pan.x = touchState.panStart.x + (e.touches[0].clientX - touchState.x);
        pan.y = touchState.panStart.y + (e.touches[0].clientY - touchState.y);
        render();
    } else if (touchState.mode === 'pinch' && e.touches.length === 2) {
        const dx = e.touches[0].clientX - e.touches[1].clientX;
        const dy = e.touches[0].clientY - e.touches[1].clientY;
        const dist = Math.hypot(dx, dy);
        zoom = clampZoom(touchState.zoomStart * (dist / touchState.dist));
        render();
    }
}, { passive: false });
canvas.addEventListener('touchend', () => { touchState = null; });

document.getElementById('btn-zoom-in')?.addEventListener('click', () => {
    zoom = clampZoom(zoom * 1.3);
    render();
});
document.getElementById('btn-zoom-out')?.addEventListener('click', () => {
    zoom = clampZoom(zoom / 1.3);
    render();
});
document.getElementById('btn-zoom-reset')?.addEventListener('click', () => {
    fitToScreen();
    render();
});

window.addEventListener('resize', resize);
resize();
