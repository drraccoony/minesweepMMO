import { state } from './state.js';
import { CELL, canvas, pan, zoom, gotoCell, scheduleSaveViewport } from './viewport.js';
import { C } from './theme.js';
import { heatmapEnabled, revealedByRgb } from './heatmap.js';
// Circular with render.js is safe here: only touched inside function bodies.
import { render } from './render.js';

// ─── Mini-map ─────────────────────────────────────────────────────────────────

const MM_W      = 200;   // px
const MM_H      = 112;   // px
const MM_CELLS_W = 150;  // cells shown across
const MM_CELLS_H = 86;   // cells shown vertically (2px per cell)

let mmCanvas = null;
let mmCtx    = null;
let mmImgBuf = null;  // reused ImageData each frame

export function hexToRgb(hex) {
    const n = parseInt(hex.replace('#', ''), 16);
    return [(n >> 16) & 0xff, (n >> 8) & 0xff, n & 0xff];
}

// ─── Mini-map rendering ───────────────────────────────────────────────────────

export function initMinimap() {
    mmCanvas = document.getElementById('minimap');
    if (!mmCanvas) return;
    mmCtx = mmCanvas.getContext('2d');
    mmCanvas.width  = MM_W;
    mmCanvas.height = MM_H;
    mmImgBuf = mmCtx.createImageData(MM_W, MM_H);
    setupMinimapPan();
}

export function renderMinimap() {
    if (!mmCanvas || !mmImgBuf) return;
    if (mmCanvas.classList.contains('hidden')) return;

    // Viewport centre in cell space
    const cellPx   = CELL * zoom;
    const centreCX = (-pan.x + canvas.width  / 2) / cellPx;
    const centreCY = (-pan.y + canvas.height / 2) / cellPx;

    // Board corner that maps to pixel (0,0) of the minimap
    const startCX = centreCX - MM_CELLS_W / 2;
    const startCY = centreCY - MM_CELLS_H / 2;

    const pxPerCellX = MM_W / MM_CELLS_W;  // 2
    const pxPerCellY = MM_H / MM_CELLS_H;  // 2

    const [bgR,  bgG,  bgB]  = hexToRgb(C.bg);
    const [urR,  urG,  urB]  = hexToRgb(C.unrevealed);
    const [rvR,  rvG,  rvB]  = hexToRgb(C.revealed);

    // Pre-convert flagged colours to avoid hex parsing inside the hot loop
    const flagRgb = new Map();
    for (const [idx, { color }] of state.flagged) flagRgb.set(idx, hexToRgb(color));

    const d = mmImgBuf.data;
    for (let py = 0; py < MM_H; py++) {
        const cellY = Math.floor(startCY + py / pxPerCellY);
        for (let px = 0; px < MM_W; px++) {
            const cellX = Math.floor(startCX + px / pxPerCellX);
            const i = (py * MM_W + px) * 4;
            let r, g, b;
            if (cellX < 0 || cellX >= state.width || cellY < 0 || cellY >= state.height) {
                r = bgR; g = bgG; b = bgB;
            } else {
                const idx = cellY * state.width + cellX;
                if (state.detonations.has(idx) || state.detonatedFlags.has(idx)) {
                    r = 239; g = 68; b = 68;
                } else if (flagRgb.has(idx)) {
                    [r, g, b] = flagRgb.get(idx);
                } else if (state.revealed.has(idx)) {
                    if (heatmapEnabled) {
                        const pRgb = revealedByRgb.get(idx);
                        if (pRgb) {
                            r = Math.round(rvR * 0.35 + pRgb[0] * 0.65);
                            g = Math.round(rvG * 0.35 + pRgb[1] * 0.65);
                            b = Math.round(rvB * 0.35 + pRgb[2] * 0.65);
                        } else {
                            r = rvR; g = rvG; b = rvB;
                        }
                    } else {
                        r = rvR; g = rvG; b = rvB;
                    }
                } else {
                    r = urR; g = urG; b = urB;
                }
            }
            d[i] = r; d[i+1] = g; d[i+2] = b; d[i+3] = 255;
        }
    }
    mmCtx.putImageData(mmImgBuf, 0, 0);

    // Viewport rectangle — always centred on the minimap
    const vwPx = (canvas.width  / cellPx) * pxPerCellX;
    const vhPx = (canvas.height / cellPx) * pxPerCellY;
    const rx   = (MM_W - vwPx) / 2;
    const ry   = (MM_H - vhPx) / 2;
    mmCtx.fillStyle   = 'rgba(255,255,255,0.07)';
    mmCtx.fillRect(rx, ry, vwPx, vhPx);
    mmCtx.strokeStyle = 'rgba(255,255,255,0.75)';
    mmCtx.lineWidth   = 1;
    mmCtx.strokeRect(rx + 0.5, ry + 0.5, vwPx - 1, vhPx - 1);

    // Update coordinate display
    const coordX = document.getElementById('mm-coord-x');
    const coordY = document.getElementById('mm-coord-y');
    if (coordX) coordX.textContent = Math.round(centreCX);
    if (coordY) coordY.textContent = Math.round(centreCY);
}

/**
 * Convert a pointer position on the minimap canvas to a cell coordinate
 * and pan the main viewport there.
 */
function minimapPointerToCell(mmX, mmY) {
    const cellPx   = CELL * zoom;
    const centreCX = (-pan.x + canvas.width  / 2) / cellPx;
    const centreCY = (-pan.y + canvas.height / 2) / cellPx;
    const pxPerCellX = MM_W / MM_CELLS_W;
    const pxPerCellY = MM_H / MM_CELLS_H;
    const cx = centreCX + (mmX - MM_W / 2) / pxPerCellX;
    const cy = centreCY + (mmY - MM_H / 2) / pxPerCellY;
    gotoCell(Math.round(cx), Math.round(cy));
}

let mmPanning    = false;
let mmDragPrev   = null;
let mmDragStart  = null;

function setupMinimapPan() {
    if (!mmCanvas) return;
    // Prevent duplicate listeners when initMinimap is called again after reset
    if (mmCanvas._panListenersAttached) return;
    mmCanvas._panListenersAttached = true;

    const scalePos = (clientX, clientY) => {
        const r = mmCanvas.getBoundingClientRect();
        // scale from CSS pixels → canvas pixels
        return {
            x: (clientX - r.left) * (MM_W / r.width),
            y: (clientY - r.top)  * (MM_H / r.height),
        };
    };

    // Apply a drag delta (minimap pixels) to the main viewport pan
    const applyDelta = (curr) => {
        if (!mmDragPrev) { mmDragPrev = curr; return; }
        const dx = curr.x - mmDragPrev.x;
        const dy = curr.y - mmDragPrev.y;
        mmDragPrev = curr;
        const pxPerCellX = MM_W / MM_CELLS_W;
        const pxPerCellY = MM_H / MM_CELLS_H;
        const cellPx = CELL * zoom;
        pan.x -= (dx / pxPerCellX) * cellPx;
        pan.y -= (dy / pxPerCellY) * cellPx;
        render();
        scheduleSaveViewport();
    };

    mmCanvas.addEventListener('mousedown', (e) => {
        if (e.button !== 0) return;
        mmPanning   = true;
        const pos   = scalePos(e.clientX, e.clientY);
        mmDragStart = pos;
        mmDragPrev  = pos;
    });

    mmCanvas.addEventListener('mousemove', (e) => {
        if (!mmPanning) return;
        applyDelta(scalePos(e.clientX, e.clientY));
    });

    window.addEventListener('mouseup', (e) => {
        if (!mmPanning) return;
        // If the mouse barely moved, treat it as a click-to-snap
        if (mmDragStart) {
            const pos  = scalePos(e.clientX, e.clientY);
            const dist = Math.hypot(pos.x - mmDragStart.x, pos.y - mmDragStart.y);
            if (dist < 4) minimapPointerToCell(mmDragStart.x, mmDragStart.y);
        }
        mmPanning   = false;
        mmDragPrev  = null;
        mmDragStart = null;
    });

    mmCanvas.addEventListener('touchstart', (e) => {
        e.preventDefault();
        const t   = e.touches[0];
        const pos = scalePos(t.clientX, t.clientY);
        mmDragStart = pos;
        mmDragPrev  = pos;
    }, { passive: false });

    mmCanvas.addEventListener('touchmove', (e) => {
        e.preventDefault();
        const t = e.touches[0];
        applyDelta(scalePos(t.clientX, t.clientY));
    }, { passive: false });

    mmCanvas.addEventListener('touchend', () => {
        mmDragPrev  = null;
        mmDragStart = null;
    }, { passive: false });
}

// ─── Minimap visibility ───────────────────────────────────────────────────────

const MINIMAP_KEY = 'minesweeper_minimap_visible';

export function setMinimapVisible(visible) {
    const mmEl  = document.getElementById('minimap');
    const mmHud = document.getElementById('minimap-hud');
    if (mmEl)  mmEl.classList.toggle ('hidden', !visible);
    if (mmHud) mmHud.classList.toggle('hidden', !visible);

    // Update toggle UI
    const track = document.getElementById('setting-minimap-track');
    const thumb = document.getElementById('setting-minimap-thumb');
    if (track) track.style.backgroundColor = visible ? '' : '#475569';
    if (track) track.classList.toggle('bg-emerald-600', visible);
    if (thumb) thumb.classList.toggle('translate-x-5', visible);

    localStorage.setItem(MINIMAP_KEY, visible ? '1' : '0');
}

export function loadMinimapSetting() {
    const raw = localStorage.getItem(MINIMAP_KEY);
    // Default is visible (null = first visit)
    setMinimapVisible(raw === null || raw === '1');
}

export function setupMinimapGotoForm() {
    document.getElementById('mm-goto-form')?.addEventListener('submit', () => {
        const cx = parseInt(document.getElementById('mm-goto-x').value, 10);
        const cy = parseInt(document.getElementById('mm-goto-y').value, 10);
        if (!isNaN(cx) && !isNaN(cy)) gotoCell(cx, cy);
    });
}
