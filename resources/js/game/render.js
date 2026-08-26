import { state } from './state.js';
import { API_PREFIX } from './state.js';
import { CELL, canvas, ctx, pan, zoom } from './viewport.js';
import { C, PALETTE_CLASSIC, drawBoardIcon } from './theme.js';
import { heatmapEnabled, revealedByRgb, revealedByPid, drawHeatmapLabels } from './heatmap.js';
import { hexToRgb, renderMinimap } from './minimap.js';
// Circular with api.js (apiPost) is safe: only touched inside function bodies.
import { apiPost } from './api.js';
// Circular with input.js (hoverIdx) and context-menu.js (helpHighlightCell)
// are safe for the same reason.
import { hoverIdx } from './input.js';
import { helpHighlightCell } from './context-menu.js';

let cursorRefreshTimer = null;
let lastCursorCell = null;
let cursorAnimFrame = null;

const CURSOR_EXPIRY_MS  = (window.GAME_CURSOR_INTERVAL ?? 3) * 3 * 1000;
// Glide duration for the ghost cursor: matches the movement broadcast cadence
// (CURSOR_SEND_THROTTLE_MS) plus a little slack for network jitter, so the
// glide finishes right around when the next real position lands instead of
// perpetually lagging behind it.
const CURSOR_SEND_THROTTLE_MS = 120;
const CURSOR_ANIM_MS    = CURSOR_SEND_THROTTLE_MS + 60;

function startCursorAnimLoop() {
    if (cursorAnimFrame) return;
    function loop() {
        render();
        const now = Date.now();
        const animating = [...state.cursors.values()].some(
            c => c.isDeveloper || (c.moveStart !== null && now < c.moveStart + CURSOR_ANIM_MS)
        );
        if (animating) {
            cursorAnimFrame = requestAnimationFrame(loop);
        } else {
            cursorAnimFrame = null;
        }
    }
    cursorAnimFrame = requestAnimationFrame(loop);
}

export function recordCursor(playerId, cx, cy, color, username, isDeveloper = false) {
    const existing = state.cursors.get(playerId);
    const moved    = !existing || existing.cx !== cx || existing.cy !== cy;
    state.cursors.set(playerId, {
        cx, cy,
        prevCx:    existing ? existing.cx : cx,
        prevCy:    existing ? existing.cy : cy,
        moveStart: performanceMode ? null : (moved ? Date.now() : (existing?.moveStart ?? null)),
        color, username, isDeveloper,
        lastSeen:  Date.now(),
    });
    if (!performanceMode && (moved || isDeveloper)) startCursorAnimLoop();
    // Refresh render every second while any cursor is active, to expire them on time
    if (!cursorRefreshTimer) {
        cursorRefreshTimer = setInterval(() => {
            const now = Date.now();
            let any = false;
            for (const [id, c] of state.cursors) {
                if (now - c.lastSeen > CURSOR_EXPIRY_MS) state.cursors.delete(id);
                else any = true;
            }
            if (!any) { clearInterval(cursorRefreshTimer); cursorRefreshTimer = null; }
            render();
        }, 1_000);
    }
}

let cursorPollTimer = null;

// Periodic reconciliation poll — near-real-time movement now arrives via the
// `.cursor.moved` broadcast (see setupEcho), so this just keeps last_active_at
// fresh and catches anything a dropped WebSocket message missed.
export function startCursorPoll() {
    if (cursorPollTimer) return;
    const intervalMs = (window.GAME_CURSOR_INTERVAL ?? 3) * 1000;
    cursorPollTimer = setInterval(async () => {
        if (!state.myPlayerId || lastCursorCell === null) return;
        const data = await apiPost(`${API_PREFIX}/cursor`, { x: lastCursorCell.x, y: lastCursorCell.y });
        if (!data.ok) return;
        for (const c of data.cursors ?? []) {
            recordCursor(c.playerId, c.x, c.y, c.color, c.username, c.isDeveloper);
        }
    }, intervalMs);
}

export function stopCursorPoll() {
    if (!cursorPollTimer) return;
    clearInterval(cursorPollTimer);
    cursorPollTimer = null;
}

let cursorSendTimer   = null;
let lastCursorSentCell = null;

export function setLastCursorCell(cell) { lastCursorCell = cell; }

/** Push this player's cursor cell to the server (throttled) so `.cursor.moved` broadcasts near-instantly. */
export function reportCursorMove(x, y) {
    if (!state.myPlayerId) return;
    if (lastCursorSentCell && lastCursorSentCell.x === x && lastCursorSentCell.y === y) return;
    if (cursorSendTimer) return; // a send is already pending; it'll pick up the latest lastCursorCell
    cursorSendTimer = setTimeout(async () => {
        cursorSendTimer = null;
        if (!lastCursorCell) return;
        lastCursorSentCell = { ...lastCursorCell };
        await apiPost(`${API_PREFIX}/cursor`, { x: lastCursorSentCell.x, y: lastCursorSentCell.y });
    }, CURSOR_SEND_THROTTLE_MS);
}

const REVEAL_ANIM_MS    = 160;   // duration of a single cell's pop-in
const REVEAL_STAGGER_MS = 18;    // extra delay per Manhattan-distance unit from origin
const REVEAL_STAGGER_CAP = 420;  // max total stagger so huge floods don't drag on

const FLAG_ANIM_MS = 240;        // duration of the flag plant animation

const RIPPLE_RADIUS     = 10;    // cells (Euclidean)
const RIPPLE_ANIM_MS    = 220;   // duration of a single cell's raise
const RIPPLE_STAGGER_MS = 28;    // ms delay per unit of Euclidean distance from mine

// Performance mode: below this cell size, skip the per-cell border stroke and
// number text (the expensive parts of drawCell) in favor of a flat fillRect —
// the same trick already used unconditionally below 2px. Zoomed out far,
// thousands of cells can be on screen at once, so the per-cell stroke cost is
// what actually makes panning/redraws feel sluggish; this trades that detail
// away over a much wider zoomed-out range while the setting is on.
const PERFORMANCE_FAST_CELL_PX = 20;

// idx → absolute timestamp at which that cell's animation begins
const revealAnims = new Map();
let revealAnimFrame = null;

// idx → startTime for flag-place animations
const flagAnims = new Map();
let flagAnimFrame = null;

// idx → absolute timestamp at which ripple-raise animation begins
const rippleAnims = new Map();
let rippleAnimFrame = null;

export function scheduleFlagAnim(idx) {
    if (performanceMode) return;
    flagAnims.set(idx, Date.now());
    if (!flagAnimFrame) {
        function loop() {
            render();
            flagAnimFrame = flagAnims.size > 0 ? requestAnimationFrame(loop) : null;
        }
        flagAnimFrame = requestAnimationFrame(loop);
    }
}

export function unscheduleFlagAnim(idx) {
    flagAnims.delete(idx);
}

/** Drops all in-flight cell animations — used when the board resets/reloads. */
export function clearAllAnimations() {
    revealAnims.clear();
    flagAnims.clear();
    rippleAnims.clear();
}

export function scheduleRippleAnims(mineIdx) {
    if (performanceMode) return;
    const mx  = mineIdx % state.width;
    const my  = Math.floor(mineIdx / state.width);
    const now = Date.now();
    for (let dy = -RIPPLE_RADIUS; dy <= RIPPLE_RADIUS; dy++) {
        for (let dx = -RIPPLE_RADIUS; dx <= RIPPLE_RADIUS; dx++) {
            if (dx === 0 && dy === 0) continue;
            const dist = Math.sqrt(dx * dx + dy * dy);
            if (dist > RIPPLE_RADIUS) continue;
            const nx = mx + dx, ny = my + dy;
            if (nx < 0 || nx >= state.width || ny < 0 || ny >= state.height) continue;
            const nidx = ny * state.width + nx;
            if (state.revealed.has(nidx)) continue;
            rippleAnims.set(nidx, now + dist * RIPPLE_STAGGER_MS);
        }
    }
    if (!rippleAnimFrame) {
        function loop() {
            render();
            rippleAnimFrame = rippleAnims.size > 0 ? requestAnimationFrame(loop) : null;
        }
        rippleAnimFrame = requestAnimationFrame(loop);
    }
    // Safety cleanup: remove any entries that are still pending after the full wave has passed
    const totalMs = RIPPLE_RADIUS * RIPPLE_STAGGER_MS + RIPPLE_ANIM_MS + 100;
    setTimeout(() => {
        for (const [idx, start] of rippleAnims) {
            if (Date.now() - start >= RIPPLE_ANIM_MS) rippleAnims.delete(idx);
        }
    }, totalMs);
}

export function scheduleRevealAnims(cells, ox, oy) {
    if (!cells.length || performanceMode) return;
    const now = Date.now();
    for (const [idx] of cells) {
        const cx   = idx % state.width;
        const cy   = Math.floor(idx / state.width);
        const dist = Math.abs(cx - ox) + Math.abs(cy - oy);
        const delay = Math.min(dist * REVEAL_STAGGER_MS, REVEAL_STAGGER_CAP);
        revealAnims.set(idx, now + delay);
    }
    if (!revealAnimFrame) {
        function loop() {
            render();
            revealAnimFrame = revealAnims.size > 0 ? requestAnimationFrame(loop) : null;
        }
        revealAnimFrame = requestAnimationFrame(loop);
    }
}

// ─── Render ──────────────────────────────────────────────────────────────────

/** Flat, no-border/no-text cell draw — cheap enough for thousands of cells per frame. */
function drawCellFast(cx, cy, cellPx, now) {
    const idx = cy * state.width + cx;
    const sx  = cx * cellPx + pan.x;
    const sy  = cy * cellPx + pan.y;
    const exp = state.detonations.get(idx);
    if (exp && now < exp) {
        ctx.fillStyle = C.detonated;
    } else if (state.revealed.has(idx)) {
        if (heatmapEnabled) {
            const rgb = revealedByRgb.get(idx);
            ctx.fillStyle = rgb ? `rgba(${rgb[0]},${rgb[1]},${rgb[2]},0.85)` : '#94a3b8';
        } else {
            ctx.fillStyle = '#94a3b8';
        }
    } else if (state.flagged.has(idx)) {
        ctx.fillStyle = state.flagged.get(idx).color ?? '#f97316';
    } else {
        ctx.fillStyle = C.unrevealed;
    }
    ctx.fillRect(sx, sy, Math.max(1, cellPx - 0.2), Math.max(1, cellPx - 0.2));
}

let renderScheduled = false;

/**
 * Repaints from current state. Coalesced to at most once per animation frame —
 * with many players/bots active, WebSocket events (reveal/flag/cursor) can
 * arrive far faster than the display can paint, so redundant calls within the
 * same frame collapse into a single draw instead of stacking up full redraws.
 */
export function render() {
    if (renderScheduled) return;
    renderScheduled = true;
    requestAnimationFrame(() => {
        renderScheduled = false;
        renderNow();
    });
}

function renderNow() {
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = C.bg;
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    const cellPx = CELL * zoom;
    const x0 = Math.max(0, Math.floor(-pan.x / cellPx));
    const y0 = Math.max(0, Math.floor(-pan.y / cellPx));
    const x1 = Math.min(state.width  - 1, Math.ceil((canvas.width  - pan.x) / cellPx));
    const y1 = Math.min(state.height - 1, Math.ceil((canvas.height - pan.y) / cellPx));

    const now = Date.now();

    // Below ~2px a cell is sub-pixel noise regardless of settings — always use
    // the flat fast path and skip cursors/heatmap labels too.
    if (cellPx < 2) {
        for (let cy = y0; cy <= y1; cy++) {
            for (let cx = x0; cx <= x1; cx++) drawCellFast(cx, cy, cellPx, now);
        }
        drawEdgePulses();
        renderMinimap();
        return;
    }

    // Performance mode: use the flat fast path over a much wider zoomed-out
    // range too, since that's where the per-cell border stroke in drawCell()
    // starts costing the most (far more cells on screen). Cursors and heatmap
    // labels still draw normally — only the per-cell detail is simplified.
    const useFastCells = performanceMode && cellPx < PERFORMANCE_FAST_CELL_PX;

    for (let cy = y0; cy <= y1; cy++) {
        for (let cx = x0; cx <= x1; cx++) {
            if (useFastCells) drawCellFast(cx, cy, cellPx, now);
            else drawCell(cx, cy, cellPx, now);
        }
    }
    drawCursors(cellPx, now);
    drawHeatmapLabels(cellPx);
    drawHelpHighlight(cellPx);
    drawEdgePulses();
    renderMinimap();
}

/** Outlines the cell the open "Help me!" popover refers to, so the popover
 * (nudged off to the side) doesn't leave any doubt about which cell it's
 * describing. */
function drawHelpHighlight(cellPx) {
    if (!helpHighlightCell) return;
    const { x, y } = helpHighlightCell;
    const sx = x * cellPx + pan.x;
    const sy = y * cellPx + pan.y;
    if (sx + cellPx < 0 || sx > canvas.width || sy + cellPx < 0 || sy > canvas.height) return;

    ctx.save();
    ctx.strokeStyle = '#34d399';
    ctx.lineWidth = Math.max(2, cellPx * 0.09);
    ctx.setLineDash([Math.max(3, cellPx * 0.12), Math.max(3, cellPx * 0.1)]);
    ctx.strokeRect(sx + 1.5, sy + 1.5, cellPx - 3, cellPx - 3);
    ctx.restore();
}

function drawCursors(cellPx, now) {
    if (!cursorsVisible) return;
    for (const [, c] of state.cursors) {
        if (now - c.lastSeen > CURSOR_EXPIRY_MS) continue;

        // Interpolate from previous cell to current cell
        let t = 1;
        if (c.moveStart !== null) {
            t = Math.min(1, (now - c.moveStart) / CURSOR_ANIM_MS);
            // Ease-in-out cubic
            t = t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
        }
        const drawCx = (c.prevCx ?? c.cx) + (c.cx - (c.prevCx ?? c.cx)) * t;
        const drawCy = (c.prevCy ?? c.cy) + (c.cy - (c.prevCy ?? c.cy)) * t;

        const sx = drawCx * cellPx + pan.x;
        const sy = drawCy * cellPx + pan.y;
        if (sx + cellPx < 0 || sx > canvas.width || sy + cellPx < 0 || sy > canvas.height) continue;

        const ringColor = c.isDeveloper ? rainbowGradient(sx, sy, cellPx, now) : c.color;

        // Colored ring around the cell
        ctx.strokeStyle = ringColor;
        ctx.lineWidth = Math.max(2, cellPx * 0.07);
        ctx.strokeRect(sx + 1, sy + 1, cellPx - 2, cellPx - 2);
        // Username label above the cell
        if (cellPx >= 8) {
            const fontSize = Math.max(10, Math.min(13, cellPx * 0.38));
            ctx.font = `bold ${fontSize}px sans-serif`;
            const tw = ctx.measureText(c.username).width;
            const lh = fontSize + 4;
            ctx.fillStyle = 'rgba(0,0,0,0.65)';
            ctx.fillRect(sx, sy - lh, tw + 6, lh);
            ctx.fillStyle = c.isDeveloper ? `hsl(${(now / 8) % 360}, 90%, 65%)` : c.color;
            ctx.textAlign = 'left';
            ctx.textBaseline = 'middle';
            ctx.fillText(c.username, sx + 3, sy - lh / 2);
        }
    }
}

/** A looping multi-hue gradient used for Developer-flagged cursors. */
function rainbowGradient(sx, sy, cellPx, now) {
    const g = ctx.createLinearGradient(sx, sy, sx + cellPx, sy + cellPx);
    const baseHue = (now / 8) % 360;
    for (let i = 0; i <= 6; i++) {
        g.addColorStop(i / 6, `hsl(${(baseHue + i * 60) % 360}, 90%, 60%)`);
    }
    return g;
}

// Draws a cell's border. Under the Windows-Classic palette this is a Windows-95-style
// 3D bevel (raised for closed/flagged cells, sunken for revealed ones); otherwise a
// flat stroke, matching the original single-strokeRect look.
function drawCellBorder(ctx, sx, sy, cellPx, raised) {
    if (C !== PALETTE_CLASSIC) {
        ctx.strokeStyle = raised ? C.unrevBorder : C.revBorder;
        ctx.lineWidth   = Math.max(0.5, cellPx * 0.03);
        ctx.strokeRect(sx + 0.5, sy + 0.5, cellPx - 1, cellPx - 1);
        return;
    }

    const bw    = Math.max(1, cellPx * 0.09);
    const light = raised ? '#ffffff' : '#808080';
    const dark  = raised ? '#808080' : '#ffffff';

    ctx.fillStyle = light;
    ctx.beginPath();
    ctx.moveTo(sx, sy);
    ctx.lineTo(sx + cellPx, sy);
    ctx.lineTo(sx + cellPx - bw, sy + bw);
    ctx.lineTo(sx + bw, sy + bw);
    ctx.lineTo(sx + bw, sy + cellPx - bw);
    ctx.lineTo(sx, sy + cellPx);
    ctx.closePath();
    ctx.fill();

    ctx.fillStyle = dark;
    ctx.beginPath();
    ctx.moveTo(sx + cellPx, sy);
    ctx.lineTo(sx + cellPx, sy + cellPx);
    ctx.lineTo(sx, sy + cellPx);
    ctx.lineTo(sx + bw, sy + cellPx - bw);
    ctx.lineTo(sx + cellPx - bw, sy + cellPx - bw);
    ctx.lineTo(sx + cellPx - bw, sy + bw);
    ctx.closePath();
    ctx.fill();
}

// Small offscreen tile that carries the unrevealed-cell gradient (see
// fillUnrevealedCell below). Cached and only rebuilt when the palette's
// gradient colors actually change.
let unrevealedTileCanvas = null;
let unrevealedTileKey    = null;

function getUnrevealedTile() {
    const key = `${C.unrevealedHi}|${C.unrevealed}`;
    if (unrevealedTileKey === key) return unrevealedTileCanvas;

    const size = 64;
    const tile = document.createElement('canvas');
    tile.width = tile.height = size;
    const tctx = tile.getContext('2d');
    const g = tctx.createLinearGradient(0, 0, size, size);
    g.addColorStop(0, C.unrevealedHi);
    g.addColorStop(1, C.unrevealed);
    tctx.fillStyle = g;
    tctx.fillRect(0, 0, size, size);

    unrevealedTileCanvas = tile;
    unrevealedTileKey = key;
    return tile;
}

// Fills an unrevealed cell: a flat fillRect for palettes without a highlight
// tone, or (e.g. PALETTE_MIDNIGHT) a cached gradient tile stretched over the
// cell. A first version built a fresh CanvasGradient per cell every frame via
// createLinearGradient — fine for a few dozen cells, but with thousands on
// screen at once (zoomed out on a large board) that per-cell allocation and
// color-stop parsing tanked frame time. Blitting one small pre-rendered tile
// with drawImage is effectively as cheap as a solid fillRect.
function fillUnrevealedCell(sx, sy, cellPx) {
    if (!C.unrevealedHi) {
        ctx.fillStyle = C.unrevealed;
        ctx.fillRect(sx, sy, cellPx, cellPx);
        return;
    }
    ctx.drawImage(getUnrevealedTile(), sx, sy, cellPx, cellPx);
}

function drawCell(cx, cy, cellPx, now) {
    const idx             = cy * state.width + cx;
    const sx              = cx * cellPx + pan.x;
    const sy              = cy * cellPx + pan.y;
    const isRevealed      = state.revealed.has(idx);
    const isFlagged       = state.flagged.has(idx);
    const isDetonatedFlag = state.detonatedFlags.has(idx);
    const exp             = state.detonations.get(idx);
    const isDet           = exp && now < exp;

    // ── Reveal animation ──────────────────────────────────────────────────────
    let animScale = 1, animAlpha = 1, animPending = false;
    if (isRevealed && !isDet) {
        const animStart = revealAnims.get(idx);
        if (animStart !== undefined) {
            const elapsed = now - animStart;
            if (elapsed < 0) {
                animPending = true; // delay not yet reached — render as unrevealed
            } else if (elapsed < REVEAL_ANIM_MS) {
                const t   = elapsed / REVEAL_ANIM_MS;
                const ease = 1 - Math.pow(1 - t, 3); // ease-out cubic
                animScale = 0.35 + 0.65 * ease;
                animAlpha = ease;
            } else {
                revealAnims.delete(idx); // animation finished
            }
        }
    }

    // While still in the delay period, draw the cell as unrevealed and bail
    if (animPending) {
        fillUnrevealedCell(sx, sy, cellPx);
        drawCellBorder(ctx, sx, sy, cellPx, true);
        return;
    }

    const animating = animScale < 1;
    if (animating) {
        // Paint the unrevealed background that shows through during the scale-in
        fillUnrevealedCell(sx, sy, cellPx);
        drawCellBorder(ctx, sx, sy, cellPx, true);
        // Scale from the cell centre and fade in
        ctx.save();
        ctx.globalAlpha = animAlpha;
        ctx.translate(sx + cellPx * 0.5, sy + cellPx * 0.5);
        ctx.scale(animScale, animScale);
        ctx.translate(-(sx + cellPx * 0.5), -(sy + cellPx * 0.5));
    }

    // ── Flag plant animation ──────────────────────────────────────────────────
    let flagAnimating = false;
    if (isFlagged && !isDet && !isDetonatedFlag && !animating) {
        const animStart = flagAnims.get(idx);
        if (animStart !== undefined) {
            const elapsed = now - animStart;
            if (elapsed >= FLAG_ANIM_MS) {
                flagAnims.delete(idx);
            } else {
                const t  = elapsed / FLAG_ANIM_MS;
                // Ease-out back: springs past 1.0 then settles (~1.15 overshoot)
                const c1 = 1.70158, c3 = c1 + 1;
                const scale = 1 + c3 * Math.pow(t - 1, 3) + c1 * Math.pow(t - 1, 2);
                // Draw the plain unrevealed cell behind the scaling flag
                fillUnrevealedCell(sx, sy, cellPx);
                drawCellBorder(ctx, sx, sy, cellPx, true);
                ctx.save();
                ctx.translate(sx + cellPx * 0.5, sy + cellPx * 0.5);
                ctx.scale(scale, scale);
                ctx.translate(-(sx + cellPx * 0.5), -(sy + cellPx * 0.5));
                flagAnimating = true;
            }
        }
    }
    // ── Ripple raise animation ────────────────────────────────────────────────
    let rippleAnimating = false;
    if (!isRevealed && !isDet && !isDetonatedFlag && !animating && !flagAnimating) {
        const animStart = rippleAnims.get(idx);
        if (animStart !== undefined) {
            const elapsed = now - animStart;
            if (elapsed >= 0 && elapsed < RIPPLE_ANIM_MS) {
                const t     = elapsed / RIPPLE_ANIM_MS;
                const scale = 1 + 0.25 * Math.sin(t * Math.PI);
                ctx.save();
                ctx.translate(sx + cellPx * 0.5, sy + cellPx * 0.5);
                ctx.scale(scale, scale);
                ctx.translate(-(sx + cellPx * 0.5), -(sy + cellPx * 0.5));
                rippleAnimating = true;
            } else if (elapsed >= RIPPLE_ANIM_MS) {
                rippleAnims.delete(idx);
            }
        }
    }
    // ─────────────────────────────────────────────────────────────────────────

    if (isDet) {
        ctx.fillStyle = C.detonated;
        ctx.fillRect(sx, sy, cellPx, cellPx);
    } else if (isRevealed) {
        ctx.fillStyle = C.revealed;
        ctx.fillRect(sx, sy, cellPx, cellPx);
    } else if (isFlagged) {
        ctx.fillStyle = state.flagged.get(idx).color ?? C.flagBg;
        ctx.fillRect(sx, sy, cellPx, cellPx);
    } else {
        fillUnrevealedCell(sx, sy, cellPx);
    }

    // ── Heatmap territory tint ────────────────────────────────────────────────
    if (heatmapEnabled && isRevealed && !isDet && !isDetonatedFlag) {
        const rgb = revealedByRgb.get(idx);
        if (rgb) {
            ctx.fillStyle = `rgba(${rgb[0]},${rgb[1]},${rgb[2]},0.42)`;
            ctx.fillRect(sx, sy, cellPx, cellPx);
        }
    }

    // Hover highlight on interactive (non-revealed) cells
    if (idx === hoverIdx && !isRevealed && !isFlagged && !isDet && !isDetonatedFlag) {
        ctx.fillStyle = 'rgba(255,255,255,0.13)';
        ctx.fillRect(sx, sy, cellPx, cellPx);
    }

    // Chord-ready highlight: revealed numbered cell where adjacent flags == number
    if (isRevealed && idx === hoverIdx && state.chordingEnabled && !state.mutations.includes('purists_wet_dream')) {
        const count = state.revealed.get(idx);
        if (count > 0 && adjacentFlagCount(cx, cy) === count && hasChordableNeighbor(cx, cy)) {
            ctx.fillStyle = 'rgba(52,211,153,0.18)';
            ctx.fillRect(sx, sy, cellPx, cellPx);
        }
    }

    drawCellBorder(ctx, sx, sy, cellPx, !isRevealed);

    if (cellPx < 8) {
        if (animating)     { ctx.restore(); ctx.globalAlpha = 1; }
        if (flagAnimating) { ctx.restore(); }
        return;
    }

    const cx2 = sx + cellPx * 0.5;
    const cy2 = sy + cellPx * 0.5;
    ctx.textAlign    = 'center';
    ctx.textBaseline = 'middle';

    if (isDet || isDetonatedFlag) {
        drawBoardIcon(ctx, 'explosion', cx2, cy2, cellPx * 0.6);
    } else if (isFlagged) {
        drawBoardIcon(ctx, 'flag', cx2, cy2, cellPx * 0.6);
    } else if (isRevealed) {
        const visibleCount = visibleCellCount(idx);
        if (visibleCount > 0) {
            const isForeignTerritory = state.mutations.includes('battle_royale') && revealedByPid.get(idx) !== state.myPlayerId;
            const savedAlpha = ctx.globalAlpha;
            if (isForeignTerritory) ctx.globalAlpha = savedAlpha * 0.2;
            ctx.fillStyle = C.numbers[visibleCount] ?? C.numbers[8];
            ctx.font      = `bold ${Math.round(cellPx * 0.62)}px monospace`;
            ctx.fillText(visibleCount, cx2, cy2);
            if (isForeignTerritory) ctx.globalAlpha = savedAlpha;
        }
    }

    if (animating)      { ctx.restore(); ctx.globalAlpha = 1; }
    if (flagAnimating)  { ctx.restore(); }
    if (rippleAnimating){ ctx.restore(); }
}

/** Counts a cell's flagged neighbors, for the chord-ready hover highlight. */
function adjacentFlagCount(x, y) {
    let count = 0;
    for (let dy = -1; dy <= 1; dy++) {
        for (let dx = -1; dx <= 1; dx++) {
            if (dx === 0 && dy === 0) continue;
            const nx = x + dx, ny = y + dy;
            if (nx >= 0 && nx < state.width && ny >= 0 && ny < state.height) {
                if (state.flagged.has(ny * state.width + nx)) count++;
            }
        }
    }
    return count;
}

/** True if at least one neighbour is unrevealed and unflagged — i.e. chording here would actually reveal something. */
function hasChordableNeighbor(x, y) {
    for (let dy = -1; dy <= 1; dy++) {
        for (let dx = -1; dx <= 1; dx++) {
            if (dx === 0 && dy === 0) continue;
            const nx = x + dx, ny = y + dy;
            if (nx >= 0 && nx < state.width && ny >= 0 && ny < state.height) {
                const nIdx = ny * state.width + nx;
                if (!state.revealed.has(nIdx) && !state.flagged.has(nIdx)) return true;
            }
        }
    }
    return false;
}

/** The mine-adjacency count visible to the current player for a revealed
 * cell, honoring Fog of War (which hides the number on cells someone else
 * revealed). Shared with the cell context menu's "Help me!" tutorial nudge. */
export function visibleCellCount(idx) {
    if (state.mutations.includes('fog_of_war') && revealedByPid.get(idx) !== state.myPlayerId) return 0;
    return state.revealed.get(idx);
}

// ─── Other-player-cursor visibility ──────────────────────────────────────────

const CURSORS_KEY = 'minesweeper_cursors_visible';
export let cursorsVisible = true;

export function setCursorsVisible(visible) {
    cursorsVisible = visible;

    // Update toggle UI
    const track = document.getElementById('setting-cursors-track');
    const thumb = document.getElementById('setting-cursors-thumb');
    if (track) track.style.backgroundColor = visible ? '' : '#475569';
    if (track) track.classList.toggle('bg-emerald-600', visible);
    if (thumb) thumb.classList.toggle('translate-x-5', visible);

    localStorage.setItem(CURSORS_KEY, visible ? '1' : '0');
    render();
}

export function loadCursorsSetting() {
    const raw = localStorage.getItem(CURSORS_KEY);
    // Default is visible (null = first visit)
    setCursorsVisible(raw === null || raw === '1');
}

// ─── Off-screen edge pulse (indicates another player revealing off-screen) ───

const EDGE_PULSE_KEY = 'minesweeper_edge_pulses_visible';
export let edgePulsesVisible = true;

const EDGE_PULSE_MS   = 700;  // fade-out duration, ms
const EDGE_PULSE_SIZE = 65;   // px, max ring radius

const edgePulses = [];        // { ex, ey, color, start }
let edgePulseAnimFrame = null;

export function setEdgePulsesVisible(visible) {
    edgePulsesVisible = visible;

    // Update toggle UI
    const track = document.getElementById('setting-edgepulse-track');
    const thumb = document.getElementById('setting-edgepulse-thumb');
    if (track) track.style.backgroundColor = visible ? '' : '#475569';
    if (track) track.classList.toggle('bg-emerald-600', visible);
    if (thumb) thumb.classList.toggle('translate-x-5', visible);

    localStorage.setItem(EDGE_PULSE_KEY, visible ? '1' : '0');
    if (!visible) edgePulses.length = 0;
}

export function loadEdgePulsesSetting() {
    const raw = localStorage.getItem(EDGE_PULSE_KEY);
    // Default is visible (null = first visit)
    setEdgePulsesVisible(raw === null || raw === '1');
}

/** True when cell (cx, cy) currently falls outside the visible viewport. */
function isCellOffscreen(cx, cy) {
    const cellPx = CELL * zoom;
    const sx = cx * cellPx + pan.x;
    const sy = cy * cellPx + pan.y;
    return sx < 0 || sx > canvas.width || sy < 0 || sy > canvas.height;
}

/** Fires a glowing pulse on whichever screen edge points toward cell (cx, cy). */
export function triggerEdgePulse(cx, cy, color) {
    if (!edgePulsesVisible) return;
    if (!isCellOffscreen(cx, cy)) return;

    const cellPx  = CELL * zoom;
    const targetX = cx * cellPx + pan.x;
    const targetY = cy * cellPx + pan.y;
    const originX = canvas.width  / 2;
    const originY = canvas.height / 2;

    // Cast a ray from screen-centre toward the target and clip it to the canvas edge.
    const dx = targetX - originX;
    const dy = targetY - originY;
    let t = Infinity;
    if (dx !== 0) t = Math.min(t, (dx > 0 ? canvas.width - originX : -originX) / dx);
    if (dy !== 0) t = Math.min(t, (dy > 0 ? canvas.height - originY : -originY) / dy);
    if (!Number.isFinite(t) || t <= 0) return;

    edgePulses.push({
        ex: originX + dx * t,
        ey: originY + dy * t,
        color: color ?? '#3b82f6',
        start: Date.now(),
    });
    // Cap so a flood of simultaneous reveals can't pile up indefinitely.
    if (edgePulses.length > 24) edgePulses.splice(0, edgePulses.length - 24);

    if (!edgePulseAnimFrame) {
        function loop() {
            render();
            const now = Date.now();
            for (let i = edgePulses.length - 1; i >= 0; i--) {
                if (now - edgePulses[i].start > EDGE_PULSE_MS) edgePulses.splice(i, 1);
            }
            edgePulseAnimFrame = edgePulses.length > 0 ? requestAnimationFrame(loop) : null;
        }
        edgePulseAnimFrame = requestAnimationFrame(loop);
    }
}

function drawEdgePulses() {
    if (!edgePulses.length) return;
    const now = Date.now();
    ctx.save();
    ctx.globalCompositeOperation = 'lighter';
    for (const p of edgePulses) {
        const t = (now - p.start) / EDGE_PULSE_MS;
        if (t >= 1) continue;
        const [r, g, b] = hexToRgb(p.color);

        // Hot, tight core — sharp falloff instead of a soft diffuse blob.
        const coreAlpha  = (1 - t) ** 1.1;
        const coreRadius = EDGE_PULSE_SIZE * 0.4;
        const grad = ctx.createRadialGradient(p.ex, p.ey, 0, p.ex, p.ey, coreRadius);
        grad.addColorStop(0,   `rgba(255,255,255,${1.0 * coreAlpha})`);
        grad.addColorStop(0.25, `rgba(${r},${g},${b},${coreAlpha})`);
        grad.addColorStop(1,   `rgba(${r},${g},${b},0)`);
        ctx.fillStyle = grad;
        ctx.beginPath();
        ctx.arc(p.ex, p.ey, coreRadius, 0, Math.PI * 2);
        ctx.fill();

        // Bright expanding ring for a snappier, more visible "ping".
        const ringRadius = EDGE_PULSE_SIZE * (0.3 + 0.7 * t);
        const ringAlpha  = (1 - t) ** 0.55;
        ctx.beginPath();
        ctx.arc(p.ex, p.ey, ringRadius, 0, Math.PI * 2);
        ctx.strokeStyle = `rgba(${r},${g},${b},${ringAlpha})`;
        ctx.lineWidth = 3.5;
        ctx.stroke();
    }
    ctx.restore();
}

// ─── Performance mode — skips cell/cursor animations for low-power devices ───

const PERFORMANCE_MODE_KEY = 'minesweeper_performance_mode';
export let performanceMode = false;

export function setPerformanceMode(enabled) {
    performanceMode = enabled;

    // Update toggle UI. Unlike the other quick-settings toggles (which default
    // "on" and only ever need an inline override for the "off" state), this one
    // defaults "off" with a permanent `bg-slate-600` base class — so the "on"
    // state must also be driven by inline style, not a `bg-emerald-600` class
    // toggle: that class and the base class have equal specificity, and the
    // base class wins the cascade regardless of which was added to the
    // element more recently, leaving the switch stuck grey when enabled.
    const track = document.getElementById('setting-performance-track');
    const thumb = document.getElementById('setting-performance-thumb');
    if (track) track.style.backgroundColor = enabled ? '#059669' : '#475569';
    if (thumb) thumb.classList.toggle('translate-x-5', enabled);

    localStorage.setItem(PERFORMANCE_MODE_KEY, enabled ? '1' : '0');

    if (enabled) {
        // Drop any in-flight animations immediately so their RAF loops stop
        // and every cell/cursor snaps straight to its final drawn state.
        revealAnims.clear();
        flagAnims.clear();
        rippleAnims.clear();
        for (const c of state.cursors.values()) c.moveStart = null;
    }
    render();
}

export function loadPerformanceModeSetting() {
    const raw = localStorage.getItem(PERFORMANCE_MODE_KEY);
    // Default is off (null = first visit) — most devices don't need it.
    setPerformanceMode(raw === '1');
}
