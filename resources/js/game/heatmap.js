import { state } from './state.js';
import { canvas, ctx, pan } from './viewport.js';
import { hexToRgb } from './minimap.js';
// Circular with render.js is safe here: only touched inside function bodies.
import { render } from './render.js';

// ─── Heatmap ──────────────────────────────────────────────────────────────────
// idx → hex color of the player who revealed that cell (populated from WS events)
export const revealedBy        = new Map();
// Cached [r,g,b] arrays to avoid hex parsing in hot render loops
export const revealedByRgb     = new Map();
// idx → username of the player who revealed that cell
export const revealedByUsername = new Map();
// idx → player_id of the player who revealed that cell (for fog-of-war)
export const revealedByPid = new Map();
// username → hex color (latest seen)
export const usernameToColor   = new Map();
// Computed cluster labels: [{cx, cy, username, color, size}, ...]
export let heatmapLabels       = [];
let heatmapLabelTimer   = null;
export let heatmapEnabled      = false;

/** Clears all revealer-tracking data — used when the board resets/reloads. */
export function clearHeatmapData() {
    revealedBy.clear();
    revealedByRgb.clear();
    revealedByUsername.clear();
    revealedByPid.clear();
    usernameToColor.clear();
    heatmapLabels = [];
}

// ─── Heatmap labels ───────────────────────────────────────────────────────────

export function scheduleHeatmapLabels() {
    clearTimeout(heatmapLabelTimer);
    heatmapLabelTimer = setTimeout(recomputeHeatmapLabels, 400);
}

export function recomputeHeatmapLabels() {
    // Group cell indices by username
    const playerCells = new Map(); // username → idx[]
    for (const [idx, username] of revealedByUsername) {
        let arr = playerCells.get(username);
        if (!arr) { arr = []; playerCells.set(username, arr); }
        arr.push(idx);
    }

    heatmapLabels = [];

    for (const [username, cells] of playerCells) {
        const color  = usernameToColor.get(username) ?? '#94a3b8';
        const idxSet = new Set(cells);
        const visited = new Set();

        for (const startIdx of cells) {
            if (visited.has(startIdx)) continue;

            // BFS — in-place array used as queue for speed
            const component = [startIdx];
            visited.add(startIdx);
            let qi = 0;
            while (qi < component.length) {
                const cur = component[qi++];
                const cx  = cur % state.width;
                const cy  = Math.floor(cur / state.width);
                if (cx > 0               && !visited.has(cur - 1)           && idxSet.has(cur - 1))           { visited.add(cur - 1);           component.push(cur - 1); }
                if (cx < state.width - 1 && !visited.has(cur + 1)           && idxSet.has(cur + 1))           { visited.add(cur + 1);           component.push(cur + 1); }
                if (cy > 0               && !visited.has(cur - state.width)  && idxSet.has(cur - state.width)) { visited.add(cur - state.width);  component.push(cur - state.width); }
                if (cy < state.height - 1 && !visited.has(cur + state.width) && idxSet.has(cur + state.width)) { visited.add(cur + state.width);  component.push(cur + state.width); }
            }

            if (component.length > 10) {
                let sumX = 0, sumY = 0;
                for (const idx of component) {
                    sumX += idx % state.width;
                    sumY += Math.floor(idx / state.width);
                }
                heatmapLabels.push({
                    cx: sumX / component.length,
                    cy: sumY / component.length,
                    username,
                    color,
                    size: component.length,
                });
            }
        }
    }
}

export function drawHeatmapLabels(cellPx) {
    if (!heatmapEnabled || heatmapLabels.length === 0 || cellPx < 3) return;

    ctx.save();
    ctx.textAlign    = 'center';
    ctx.textBaseline = 'middle';

    for (const label of heatmapLabels) {
        const sx = label.cx * cellPx + pan.x;
        const sy = label.cy * cellPx + pan.y;

        // Cull off-screen labels
        if (sx < -200 || sx > canvas.width + 200 || sy < -40 || sy > canvas.height + 40) continue;

        // Font size grows with cluster size but stays in a readable range
        const fontSize = Math.min(Math.max(Math.sqrt(label.size) * 0.9 + 9, 11), 22);
        ctx.font = `600 ${fontSize}px sans-serif`;

        const [r, g, b] = hexToRgb(label.color);
        ctx.fillStyle = `rgba(${r},${g},${b},0.55)`;
        ctx.fillText(label.username, sx, sy);
    }

    ctx.restore();
}

// ─── Heatmap toggle ───────────────────────────────────────────────────────────

export function setupHeatmap() {
    const btn = document.getElementById('btn-heatmap');
    if (!btn) return;
    btn.addEventListener('click', () => {
        heatmapEnabled = !heatmapEnabled;
        btn.classList.toggle('text-emerald-400',  heatmapEnabled);
        btn.classList.toggle('ring-1',             heatmapEnabled);
        btn.classList.toggle('ring-emerald-500',   heatmapEnabled);
        btn.classList.toggle('bg-slate-700',       heatmapEnabled);
        btn.classList.toggle('text-slate-400',     !heatmapEnabled);
        if (heatmapEnabled) recomputeHeatmapLabels();
        else heatmapLabels = [];
        render();
    });
}
