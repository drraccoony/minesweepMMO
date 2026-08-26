import { state } from './state.js';
// Circular with render.js is safe here: both only touch each other's exports
// inside function bodies, never at module-evaluation time.
import { render } from './render.js';

// ─── Canvas / viewport ───────────────────────────────────────────────────────

export const CELL      = 32;
export const canvas    = document.getElementById('game-canvas');
export const ctx       = canvas.getContext('2d');

export let pan         = { x: 0, y: 0 };
export let zoom        = 1.0;

/** Reassigns the module-level `zoom` binding. Callers still compute their own clamped value. */
export function setZoom(v) { zoom = v; }

export const ZOOM_MAX = window.GAME_ZOOM_MAX ?? 10;
export const ZOOM_MIN_FLOOR = window.GAME_ZOOM_MIN ?? 0.04;

export function screenToCell(sx, sy) {
    return {
        x: Math.floor((sx - pan.x) / (CELL * zoom)),
        y: Math.floor((sy - pan.y) / (CELL * zoom)),
    };
}

export function cellInBounds(x, y) {
    return x >= 0 && x < state.width && y >= 0 && y < state.height;
}

/**
 * Minimum zoom level — scales dynamically with viewport so that at most
 * ~50,000 cells are visible at once, keeping rendering fast on huge boards.
 * Never goes below ZOOM_MIN_FLOOR.
 */
export function getMinZoom() {
    const cellPxMin = Math.sqrt(canvas.width * canvas.height / 50000);
    return Math.max(ZOOM_MIN_FLOOR, cellPxMin / CELL);
}

// ─── Resize ──────────────────────────────────────────────────────────────────

export function resize() {
    canvas.width  = window.innerWidth;
    canvas.height = window.innerHeight;
    zoom = Math.max(zoom, getMinZoom());
    render();
}

window.addEventListener('resize', resize);

export function gotoCell(cx, cy) {
    cx = Math.max(0, Math.min(state.width  - 1, cx));
    cy = Math.max(0, Math.min(state.height - 1, cy));
    const cellPx = CELL * zoom;
    pan.x = canvas.width  / 2 - cx * cellPx;
    pan.y = canvas.height / 2 - cy * cellPx;
    render();
    scheduleSaveViewport();
}

// A "Copy URL of these coords" link (see the cell context menu) carries
// ?x=&y=, which centers the viewport there on load. One-shot like the
// ?badge= handling in initAchievementUnlock — stripped immediately so a
// later refresh restores the normal saved viewport instead of snapping back
// to the shared spot every time.
export function applyCoordsFromUrl() {
    const url  = new URL(window.location.href);
    const rawX = url.searchParams.get('x');
    const rawY = url.searchParams.get('y');
    if (rawX === null || rawY === null) return;

    url.searchParams.delete('x');
    url.searchParams.delete('y');
    window.history.replaceState({}, '', url.pathname + url.search + url.hash);

    const x = parseInt(rawX, 10);
    const y = parseInt(rawY, 10);
    if (!Number.isInteger(x) || !Number.isInteger(y)) return;
    if (x < 0 || x >= state.width || y < 0 || y >= state.height) return;
    gotoCell(x, y);
}

// ─── Scroll zoom step ─────────────────────────────────────────────────────────

const ZOOM_STEP_KEY = 'minesweeper_zoom_step_pct';
const ZOOM_STEP_DEFAULT = 5;
export let zoomStepPct = ZOOM_STEP_DEFAULT;

export function setZoomStepPct(pct) {
    zoomStepPct = Math.min(40, Math.max(5, pct));

    const slider = document.getElementById('setting-zoom-step');
    const label  = document.getElementById('setting-zoom-step-value');
    if (slider && Number(slider.value) !== zoomStepPct) slider.value = zoomStepPct;
    if (label) label.textContent = `${zoomStepPct}%`;

    localStorage.setItem(ZOOM_STEP_KEY, String(zoomStepPct));
}

export function loadZoomStepSetting() {
    const raw = localStorage.getItem(ZOOM_STEP_KEY);
    const pct = raw !== null ? parseInt(raw, 10) : ZOOM_STEP_DEFAULT;
    setZoomStepPct(Number.isFinite(pct) ? pct : ZOOM_STEP_DEFAULT);
}

export function setupZoomStepSlider() {
    document.getElementById('setting-zoom-step')?.addEventListener('input', (e) => {
        setZoomStepPct(parseInt(e.target.value, 10));
    });
}

const VP_KEY = 'minesweeper_viewport';
export { VP_KEY };
let vpSaveTimer = null;

export function saveViewport() {
    try {
        localStorage.setItem(VP_KEY, JSON.stringify({
            px: pan.x, py: pan.y, zoom,
            bw: state.width, bh: state.height,
        }));
    } catch {}
}

export function scheduleSaveViewport() {
    clearTimeout(vpSaveTimer);
    vpSaveTimer = setTimeout(saveViewport, 400);
}

/** Restores pan/zoom from localStorage. Returns false if nothing saved or board size changed. */
export function restoreViewport() {
    try {
        const raw = localStorage.getItem(VP_KEY);
        if (!raw) return false;
        const v = JSON.parse(raw);
        if (v.bw !== state.width || v.bh !== state.height) return false;
        zoom  = Math.min(ZOOM_MAX, Math.max(getMinZoom(), v.zoom));
        pan.x = v.px;
        pan.y = v.py;
        return true;
    } catch {
        return false;
    }
}
