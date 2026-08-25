import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

// ─── Laravel Echo / Reverb setup ─────────────────────────────────────────────

window.Pusher = Pusher;

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST ?? 'localhost',
    wsPort: parseInt(import.meta.env.VITE_REVERB_PORT ?? '8080'),
    wssPort: parseInt(import.meta.env.VITE_REVERB_PORT ?? '8080'),
    forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'http') === 'https',
    enabledTransports: ['ws', 'wss'],
});

// ─── Game state ───────────────────────────────────────────────────────────────

const state = {
    width:          200,
    height:         100,
    mineCount:      3600,
    status:         'new',         // new | playing | won
    revealed:       new Map(),     // idx → adjacentCount (0–8)
    flagged:        new Map(),     // idx → {color, username}
    detonations:    new Map(),     // idx → expiry timestamp ms  (flash effects)
    myPlayerId:     null,          // assigned after player joins/rejoins
    myTimeoutUntil: null,          // Unix seconds — null when not timed out
    myPlayerName:   null,          // display username
    myPlayerColor:  '#3b82f6',     // player's chosen colour
    cursors:        new Map(),     // playerId → {cx, cy, color, username, lastSeen}
    isSpectating:   false,         // true after the user chose "Just spectate"
    isFlagMode:     false,         // true when taps flag instead of reveal (mobile toggle)
    detonatedFlags: new Set(),     // idx of cells that are permanently flagged mine hits
    isAdmin:        false,         // true when an admin session cookie is present
    chordingEnabled: true,         // toggled by admin; prevents/allows chording
    mutations: [],                 // active mutation keys for the current public game
    myScore:        0,             // score for the current game
    myLifetimeScore: 0,            // cumulative score across all games
    myRevealScore:  0,             // cells+milestone pts only (excludes end-game flag bonus)
    winFlagBonus:   null,          // null = unknown; number = pts from valid flags at game end
    roomName:       null,          // this private room's display name, if the owner set one
};

// ─── Routing ─────────────────────────────────────────────────────────────────
/** Base path for all game API calls. '/game' for the public board, '/room/{slug}' for private rooms. */
const API_PREFIX = window.ROOM_SLUG ? `/room/${window.ROOM_SLUG}` : '/game';

let cursorRefreshTimer = null;
let lastCursorCell = null;
let cursorAnimFrame = null;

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

function recordCursor(playerId, cx, cy, color, username, isDeveloper = false) {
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
function startCursorPoll() {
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

function stopCursorPoll() {
    if (!cursorPollTimer) return;
    clearInterval(cursorPollTimer);
    cursorPollTimer = null;
}

let cursorSendTimer   = null;
let lastCursorSentCell = null;
const CURSOR_SEND_THROTTLE_MS = 120;

/** Push this player's cursor cell to the server (throttled) so `.cursor.moved` broadcasts near-instantly. */
function reportCursorMove(x, y) {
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

// ─── Canvas / viewport ───────────────────────────────────────────────────────

const CELL      = 32;
const canvas    = document.getElementById('game-canvas');
const ctx       = canvas.getContext('2d');

let pan         = { x: 0, y: 0 };
let zoom        = 1.0;
let isDragging  = false;
let dragStart   = null;
let panStart    = null;
let hoverIdx    = null;

// Chord button tracking
let leftDown    = false;   // left mouse button is currently held
let rightDown   = false;   // right mouse button is currently held
let ctxMenuHoldTimer = null; // pending "hold right-click to open the cell context menu" timer
let pendingChord = false;  // a chord was already dispatched; skip sibling-button action

// ─── Colours ─────────────────────────────────────────────────────────────────

const PALETTE_MODERN = {
    bg:          '#0f172a',
    unrevealed:  '#334155',
    unrevBorder: '#475569',
    revealed:    '#e2e8f0',
    revBorder:   '#cbd5e0',
    flagBg:      '#7f1d1d',
    detonated:   '#ef4444',
    numbers: [
        null,
        '#2563eb',  // 1
        '#16a34a',  // 2
        '#dc2626',  // 3
        '#7c3aed',  // 4
        '#9a3412',  // 5
        '#0891b2',  // 6
        '#0f172a',  // 7
        '#64748b',  // 8
    ],
};

// A dark board where unrevealed cells carry a soft diagonal highlight (light
// corner fading to a deeper tone) and revealed cells sit flatter and darker,
// inverting PALETTE_MODERN's light-revealed/dark-unrevealed relationship.
const PALETTE_MIDNIGHT = {
    bg:           '#0a0f1f',
    unrevealed:   '#29365a',
    unrevealedHi: '#3a4a78',
    unrevBorder:  '#4a5b8c',
    revealed:     '#141b30',
    revBorder:    '#232c4a',
    flagBg:       '#7a2622',
    detonated:    '#ff5b50',
    numbers: [
        null,
        '#5b8dff',  // 1
        '#34c37c',  // 2
        '#ff6b60',  // 3
        '#a98cff',  // 4
        '#f2b155',  // 5
        '#2dd4c8',  // 6
        '#f4f6fd',  // 7
        '#94a3b8',  // 8
    ],
};

// Matches the original Windows Minesweeper's gray/beveled look and number colors.
const PALETTE_CLASSIC = {
    bg:          '#808080',
    unrevealed:  '#c0c0c0',
    unrevBorder: '#808080',
    revealed:    '#c0c0c0',
    revBorder:   '#808080',
    flagBg:      '#c0c0c0',
    detonated:   '#ff0000',
    numbers: [
        null,
        '#0000ff',  // 1
        '#008000',  // 2
        '#ff0000',  // 3
        '#000080',  // 4
        '#800000',  // 5
        '#008080',  // 6
        '#000000',  // 7
        '#808080',  // 8
    ],
};

// Active board palette; swapped by setIconTheme(). Kept as `C` since every
// render call site below already reads C.<field> directly.
let C = PALETTE_MODERN;

// ─── Mini-map ─────────────────────────────────────────────────────────────────

const MM_W      = 200;   // px
const MM_H      = 112;   // px
const MM_CELLS_W = 150;  // cells shown across
const MM_CELLS_H = 86;   // cells shown vertically (2px per cell)

let mmCanvas = null;
let mmCtx    = null;
let mmImgBuf = null;  // reused ImageData each frame

function hexToRgb(hex) {
    const n = parseInt(hex.replace('#', ''), 16);
    return [(n >> 16) & 0xff, (n >> 8) & 0xff, n & 0xff];
}

// ─── Helpers ─────────────────────────────────────────────────────────────────

function escapeHtml(str) {
    return str.replace(/[&<>"']/g, c => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));
}

function screenToCell(sx, sy) {
    return {
        x: Math.floor((sx - pan.x) / (CELL * zoom)),
        y: Math.floor((sy - pan.y) / (CELL * zoom)),
    };
}

function cellInBounds(x, y) {
    return x >= 0 && x < state.width && y >= 0 && y < state.height;
}

const ZOOM_MAX = window.GAME_ZOOM_MAX ?? 10;
const ZOOM_MIN_FLOOR = window.GAME_ZOOM_MIN ?? 0.04;
const CURSOR_EXPIRY_MS  = (window.GAME_CURSOR_INTERVAL ?? 3) * 3 * 1000;
// Glide duration for the ghost cursor: matches the movement broadcast cadence
// (CURSOR_SEND_THROTTLE_MS) plus a little slack for network jitter, so the
// glide finishes right around when the next real position lands instead of
// perpetually lagging behind it.
const CURSOR_ANIM_MS    = CURSOR_SEND_THROTTLE_MS + 60;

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

// ─── Heatmap ──────────────────────────────────────────────────────────────────
// idx → hex color of the player who revealed that cell (populated from WS events)
const revealedBy        = new Map();
// Cached [r,g,b] arrays to avoid hex parsing in hot render loops
const revealedByRgb     = new Map();
// idx → username of the player who revealed that cell
const revealedByUsername = new Map();
// idx → player_id of the player who revealed that cell (for fog-of-war)
const revealedByPid = new Map();
// username → hex color (latest seen)
const usernameToColor   = new Map();
// Computed cluster labels: [{cx, cy, username, color, size}, ...]
let heatmapLabels       = [];
let heatmapLabelTimer   = null;
let heatmapEnabled      = false;

function scheduleFlagAnim(idx) {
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

function scheduleRippleAnims(mineIdx) {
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

function scheduleRevealAnims(cells, ox, oy) {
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

/**
 * Minimum zoom level — scales dynamically with viewport so that at most
 * ~50,000 cells are visible at once, keeping rendering fast on huge boards.
 * Never goes below ZOOM_MIN_FLOOR.
 */
function getMinZoom() {
    const cellPxMin = Math.sqrt(canvas.width * canvas.height / 50000);
    return Math.max(ZOOM_MIN_FLOOR, cellPxMin / CELL);
}

function isTimedOut() {
    return state.myTimeoutUntil !== null && state.myTimeoutUntil > Date.now() / 1000;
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

function render() {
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

// ─── Mini-map rendering ───────────────────────────────────────────────────────

function initMinimap() {
    mmCanvas = document.getElementById('minimap');
    if (!mmCanvas) return;
    mmCtx = mmCanvas.getContext('2d');
    mmCanvas.width  = MM_W;
    mmCanvas.height = MM_H;
    mmImgBuf = mmCtx.createImageData(MM_W, MM_H);
    setupMinimapPan();
}

function renderMinimap() {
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

function gotoCell(cx, cy) {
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
function applyCoordsFromUrl() {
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

// ─── API helpers ─────────────────────────────────────────────────────────────

function csrfToken() {
    return document.querySelector('meta[name=csrf-token]')?.content ?? '';
}

async function apiPost(url, body = null) {
    const opts = {
        method:  'POST',
        headers: {
            'X-CSRF-TOKEN': csrfToken(),
            'Accept':       'application/json',
        },
    };
    if (body !== null) {
        opts.headers['Content-Type'] = 'application/json';
        opts.body = JSON.stringify(body);
    }
    const res = await fetch(url, opts);
    const data = await res.json();
    if (res.status === 403 && data?.reason === 'banned' && state.myPlayerId) {
        handleBanned();
    }
    if (res.status === 403 && data?.reason === 'kicked') {
        handleKicked();
    }
    if (res.status === 403 && data?.reason === 'board_locked') {
        const unlockMs = data.unlock_at ? new Date(data.unlock_at).getTime() : announcementTargetMs;
        showToast(`🔒 Board unlocks in ${formatCountdown((unlockMs ?? 0) - Date.now())}`);
    }
    return data;
}

// Formats a rate-limit retry_after (seconds) as "45s" or "2 min".
function formatRetryAfter(seconds) {
    const s = Math.max(1, Math.ceil(seconds));
    return s < 60 ? `${s}s` : `${Math.ceil(s / 60)} min`;
}

function handleBanned() {
    localStorage.removeItem('minesweeper_player');
    state.myPlayerId    = null;
    state.myPlayerName  = null;
    state.myPlayerColor = null;
    showToast('🚫 This account has been banned.');
    showOnboarding();
}

let handlingKick = false;

// Room owner removed this player — leave the room (their account is untouched).
function handleKicked() {
    if (handlingKick) return;
    handlingKick = true;
    showToast('🚫 You were removed from this room.');
    setTimeout(() => { window.location.href = '/'; }, 1200);
}

// 'won' = board fully cleared; 'ended' = the room owner ended the game early.
function isGameOver() {
    return state.status === 'won' || state.status === 'ended';
}

async function apiReveal(x, y) {
    if (!state.myPlayerId) return;
    if (isGameOver()) return;
    if (isTimedOut()) return;
    if (isBoardLocked()) {
        showToast(`🔒 Board unlocks in ${formatCountdown(announcementTargetMs - Date.now())}`);
        return;
    }
    const idx = y * state.width + x;
    if (state.revealed.has(idx) || state.flagged.has(idx)) return;

    if (state.mutations.includes('battle_royale')) {
        const myTiles = new Set();
        for (const [i, pid] of revealedByPid) {
            if (pid === state.myPlayerId) myTiles.add(i);
        }
        if (myTiles.size > 0) {
            let adjacent = false;
            outer:
            for (let dy = -1; dy <= 1; dy++) {
                for (let dx = -1; dx <= 1; dx++) {
                    if (dx === 0 && dy === 0) continue;
                    const nx = x + dx, ny = y + dy;
                    if (nx >= 0 && nx < state.width && ny >= 0 && ny < state.height) {
                        if (myTiles.has(ny * state.width + nx)) { adjacent = true; break outer; }
                    }
                }
            }
            if (!adjacent) {
                showToast('⚔️ You can only reveal cells adjacent to your territory');
                return;
            }
        }
    }

    const data = await apiPost(`${API_PREFIX}/reveal/${x}/${y}`);
    if (!data.ok) {
        // Mine hit (reason: 'mine') or server-enforced timeout rejection
        if (data.reason === 'mine' || data.reason === 'timeout') {
            applyTimeout(data.until);
        }
        if (data.reason === 'mine') {
            // Immediately mark the cell as a detonated mine without waiting for WebSocket
            state.flagged.set(idx, { color: state.myPlayerColor ?? '#ef4444', username: state.myPlayerName ?? '', placedAt: data.triggeredAt ?? Math.floor(Date.now() / 1000) });
            state.detonatedFlags.add(idx);
            addDetonation(idx);
            if (data.newScore != null) { state.myScore = data.newScore; updatePlayerHUD(); }
            if (data.status === 'won') {
                state.status = 'won';
                state.winFlagBonus  = 0; // triggering player gets no flag bonus (they hit a mine)
                state.myRevealScore = state.myScore;
                showWinBanner();
                showWinSummary();
            }
            render();
            showAchievementToasts(data.unlockedAchievements);
        }
        return;
    }
    applyReveal(data, x, y);
}

async function apiFlag(x, y) {
    if (!state.myPlayerId) return;
    if (isGameOver()) return;
    if (isTimedOut()) return;
    if (isBoardLocked()) {
        showToast(`🔒 Board unlocks in ${formatCountdown(announcementTargetMs - Date.now())}`);
        return;
    }

    if (state.mutations.includes('no_flagging')) {
        showToast('🚫 Flagging is disabled this game');
        return;
    }

    if (state.mutations.includes('battle_royale')) {
        const myTiles = new Set();
        for (const [i, pid] of revealedByPid) {
            if (pid === state.myPlayerId) myTiles.add(i);
        }
        if (myTiles.size > 0) {
            const targetIdx = y * state.width + x;
            let adjacent = false;
            outer:
            for (let dy = -1; dy <= 1; dy++) {
                for (let dx = -1; dx <= 1; dx++) {
                    if (dx === 0 && dy === 0) continue;
                    const nx = x + dx, ny = y + dy;
                    if (nx >= 0 && nx < state.width && ny >= 0 && ny < state.height) {
                        if (myTiles.has(ny * state.width + nx)) { adjacent = true; break outer; }
                    }
                }
            }
            if (!adjacent) {
                showToast('⚔️ You can only flag cells adjacent to your territory');
                return;
            }
        }
    }

    const idx = y * state.width + x;

    // Optimistic update: toggle flag immediately so the UI responds without waiting for the server.
    // We revert if the server rejects the action.
    const prevEntry = state.flagged.get(idx) ?? null;
    const isOwnFlag = prevEntry !== null && prevEntry.username === state.myPlayerName;
    const isDetonated = state.detonatedFlags.has(idx);
    const isRevealed  = state.revealed.has(idx);
    const canOptimistic = !isRevealed && !isDetonated && (prevEntry === null || isOwnFlag);

    if (canOptimistic) {
        if (prevEntry === null) {
            state.flagged.set(idx, { color: state.myPlayerColor, username: state.myPlayerName, placedAt: Math.floor(Date.now() / 1000) });
            scheduleFlagAnim(idx);
        } else {
            state.flagged.delete(idx);
            flagAnims.delete(idx);
        }
        render();
        updateHUD();
    }

    const data = await apiPost(`${API_PREFIX}/flag/${x}/${y}`);
    if (!data.ok) {
        // Revert the optimistic change
        if (canOptimistic) {
            if (prevEntry !== null) state.flagged.set(idx, prevEntry);
            else                   state.flagged.delete(idx);
            flagAnims.delete(idx);
            render();
            updateHUD();
        }
        if (data.reason === 'out_of_territory') showToast('⚔️ You can only flag cells adjacent to your territory');
        else if (data.reason === 'rate_limited') showToast('⚠️ Flagging too fast — slow down!!');
        else if (data.reason === 'flag_limit') showToast('🚩 Flag limit reached (max 60)');
        return;
    }
    // Reconcile with authoritative server data (e.g. exact placedAt timestamp)
    if (data.flagged) state.flagged.set(data.idx, { color: data.color, username: data.username, placedAt: data.placedAt ?? null });
    else              state.flagged.delete(data.idx);
    if (data.status === 'won') {
        state.status = 'won';
        state.winFlagBonus  = data.flagBonus ?? 0;
        state.myRevealScore = (data.newScore ?? state.myScore) - state.winFlagBonus;
        if (data.newScore != null) { state.myScore = data.newScore; updatePlayerHUD(); }
        showWinBanner();
        showWinSummary();
    }
    render();
    updateHUD();
}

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

async function apiChord(x, y) {
    if (!state.myPlayerId) return;
    if (state.status !== 'playing') return;
    if (isTimedOut()) return;
    if (isBoardLocked()) {
        showToast(`🔒 Board unlocks in ${formatCountdown(announcementTargetMs - Date.now())}`);
        return;
    }
    const idx = y * state.width + x;
    if (!state.revealed.has(idx)) return;
    if (state.revealed.get(idx) === 0) return;

    if (!state.chordingEnabled) {
        showToast('⚠️ Chording is currently disabled');
        return;
    }

    if (state.mutations.includes('purists_wet_dream')) {
        showToast('🧹 Chording is disabled (Purist mode)');
        return;
    }

    const data = await apiPost(`${API_PREFIX}/chord/${x}/${y}`);
    if (!data.ok) {
        if (data.reason === 'mine' || data.reason === 'timeout') {
            applyTimeout(data.until);
        }
        if (data.reason === 'mine' && data.mineIdx != null) {
            // Immediately mark the mine cell without waiting for WebSocket
            state.flagged.set(data.mineIdx, { color: state.myPlayerColor ?? '#ef4444', username: state.myPlayerName ?? '', placedAt: data.triggeredAt ?? Math.floor(Date.now() / 1000) });
            state.detonatedFlags.add(data.mineIdx);
            addDetonation(data.mineIdx);
            if (data.newScore != null) { state.myScore = data.newScore; updatePlayerHUD(); }
            if (data.status === 'won') {
                state.status = 'won';
                state.winFlagBonus  = 0;
                state.myRevealScore = state.myScore;
                showWinBanner();
                showWinSummary();
            }
            render();
            showAchievementToasts(data.unlockedAchievements);
        }
        if (data.reason === 'chording_disabled') {
            showToast('⚠️ Chording is currently disabled');
            state.chordingEnabled = false;
        }
        // flag_count_mismatch / not_a_number → silent no-op (user clicked wrong cell)
        return;
    }
    applyReveal(data, x, y);
}

// ─── State mutation ───────────────────────────────────────────────────────────

function applyReveal(data, ox, oy) {
    if (Array.isArray(data.cells)) {
        for (const [idx, count] of data.cells) {
            state.revealed.set(idx, count);
            state.flagged.delete(idx);
        }
        if (ox != null && oy != null) scheduleRevealAnims(data.cells, ox, oy);
    }
    if (data.newScore != null) {
        const flagBonus = data.flagBonus ?? 0;
        state.myRevealScore += (data.newScore - state.myScore - flagBonus);
        if (data.status === 'won') state.winFlagBonus = flagBonus;
        state.myScore = data.newScore;
        updatePlayerHUD();
    }
    state.status = data.status ?? state.status;
    if (data.status === 'won') {
        showWinBanner();
        showWinSummary();
    }
    if (data.bonusPoints > 0) {
        showToast(`🎯 +${data.bonusPoints} bonus pts (every 5th clear)!`);
    }
    render();
    updateHUD();
    showAchievementToasts(data.unlockedAchievements);
}

/**
 * Apply a timeout to this player. Shows the countdown overlay.
 * Safe to call multiple times — idempotent (picks the latest expiry).
 */
function applyTimeout(until) {
    if (state.myTimeoutUntil && until <= state.myTimeoutUntil) return;
    state.myTimeoutUntil = until;
    showTimeoutOverlay(until);
}

/**
 * Show a 💥 flash on a cell for 4 seconds, visible to all players.
 */
function addDetonation(idx) {
    const expiry = Date.now() + 4000;
    state.detonations.set(idx, expiry);
    scheduleRippleAnims(idx);
    setTimeout(() => {
        state.detonations.delete(idx);
        render();
    }, 4100);
    render();
}

function clearLocalState() {
    state.revealed.clear();
    state.flagged.clear();
    state.detonations.clear();
    state.detonatedFlags.clear();
    state.cursors.clear();
    revealAnims.clear();
    flagAnims.clear();
    rippleAnims.clear();
    revealedBy.clear();
    revealedByRgb.clear();
    revealedByUsername.clear();
    revealedByPid.clear();
    usernameToColor.clear();
    heatmapLabels = [];
    state.myTimeoutUntil = null;
    state.status = 'new';
    state.myScore = 0;
    state.myRevealScore = 0;
    state.winFlagBonus = null;
    hideTimeoutOverlay();
}

async function loadState() {
    const res  = await fetch(`${API_PREFIX}/state`, { headers: { Accept: 'application/json' } });
    const data = await res.json();

    if (!res.ok) {
        console.error('Failed to load game state:', res.status, data?.message ?? data);
        return;
    }

    clearLocalState();
    state.width         = data.width;
    state.height        = data.height;
    state.mineCount     = data.mine_count;
    state.status        = data.status;
    state.myPlayerId    = data.player_id ?? null;
    state.isAdmin       = data.is_admin   ?? false;
    state.chordingEnabled     = data.chording_enabled      ?? true;
    state.mutations           = data.mutations              ?? [];
    state.privateRoomsEnabled = data.private_rooms_enabled ?? true;
    state.roomName            = data.room_name              ?? null;
    updateMutationBadges();
    syncRoomOwnerPanel();
    document.getElementById('btn-create-room')?.classList.toggle('hidden', !state.privateRoomsEnabled);
    state.myScore         = data.player?.score           ?? 0;
    state.myLifetimeScore = data.player?.lifetime_score  ?? 0;
    // Reconstruct win breakdown from persisted DB value (survives refresh/reconnect)
    if (data.status === 'won' && data.player?.win_flag_bonus != null) {
        state.winFlagBonus  = data.player.win_flag_bonus;
        state.myRevealScore = state.myScore - state.winFlagBonus;
    }

    const revealers = data.revealers ?? {};
    for (const [idx, count, playerId] of data.revealed ?? []) {
        state.revealed.set(idx, count);
        revealedByPid.set(idx, playerId ?? 0);
        if (playerId && revealers[playerId]) {
            const { color, username } = revealers[playerId];
            revealedBy.set(idx, color);
            revealedByRgb.set(idx, hexToRgb(color));
            revealedByUsername.set(idx, username);
            usernameToColor.set(username, color);
        }
    }
    for (const [idx, color, username, isDetonated, placedAt] of data.flagged ?? []) {
        state.flagged.set(idx, { color, username, placedAt: placedAt ?? null });
        if (isDetonated) state.detonatedFlags.add(idx);
    }

    // Restore timeout if still active (e.g. after page refresh)
    if (data.timeout_until && data.timeout_until > Date.now() / 1000) {
        state.myTimeoutUntil = data.timeout_until;
        showTimeoutOverlay(data.timeout_until);
    }

    if (!restoreViewport()) {
        zoom  = Math.max(zoom, getMinZoom());
        pan.x = (canvas.width  - state.width  * CELL * zoom) * 0.5;
        pan.y = (canvas.height - state.height * CELL * zoom) * 0.5;
    }
    initMinimap();
    applyCoordsFromUrl();

    if (data.status === 'won') {
        showWinBanner();
        showWinSummary(); // winFlagBonus is null here (breakdown unavailable after reconnect)
    } else {
        hideWinBanner();
    }

    render();

    if (!data.player_id) {
        // Not registered — show onboarding unless they chose to spectate.
        if (state.isSpectating) {
            updateHUD();
            maybShowMutationsModal();
            return; // stay in spectator mode, don't flash onboarding again
        }
        const saved = loadPlayerLocal();
        // If we have stored credentials, try to silently rejoin before showing the modal
        if (saved?.username && saved?.password) {
            const rejoinData = await apiPost('/player/rejoin', { username: saved.username, password: saved.password });
            if (rejoinData?.ok) {
                state.myPlayerId      = rejoinData.player_id;
                state.myPlayerName    = rejoinData.username;
                state.myPlayerColor   = rejoinData.color;
                state.myScore         = rejoinData.score          ?? 0;
                state.myLifetimeScore = rejoinData.lifetime_score  ?? 0;
                savePlayerLocal(rejoinData.username, rejoinData.color, saved.password);
                updatePlayerHUD();
                updateHUD();
                maybShowMutationsModal();
                return;
            }
        }
        showOnboarding(saved ? 'return' : 'new');
        return;
    }

    // Player already registered in this session
    state.myPlayerName  = data.player?.username ?? null;
    state.myPlayerColor = data.player?.color    ?? '#3b82f6';

    updateHUD();
    updatePlayerHUD();
    startCursorPoll();
    maybShowMutationsModal();

    // If they previously clicked "Just spectate", clear that flag now that
    // they're a proper registered player.
    state.isSpectating = false;
    document.getElementById('btn-join-from-spectate')?.classList.add('hidden');
}

// ─── Connection status ────────────────────────────────────────────────────────

/**
 * Shows a persistent, friendly banner if the Reverb WebSocket connection
 * can't be established/maintained — e.g. the Reverb server is down. Unlike
 * showToast(), this doesn't auto-hide on a timer; it only clears once the
 * connection actually recovers, since an outage can outlast a toast.
 */
function setupConnectionMonitor() {
    const banner = document.getElementById('connection-banner');
    const pusherConnection = window.Echo?.connector?.pusher?.connection;
    if (!banner || !pusherConnection) return;

    let pendingShow = null;

    pusherConnection.bind('state_change', (states) => {
        if (states.current === 'connected') {
            if (pendingShow) {
                clearTimeout(pendingShow);
                pendingShow = null;
            }
            banner.classList.add('hidden');
            return;
        }

        if (states.current === 'unavailable' || states.current === 'failed') {
            // Wait a few seconds before showing anything — a brief blip
            // during the very first handshake shouldn't flash the banner.
            if (!pendingShow && banner.classList.contains('hidden')) {
                pendingShow = setTimeout(() => {
                    banner.classList.remove('hidden');
                    pendingShow = null;
                }, 4000);
            }
        }
        // 'connecting' / 'disconnected' mid-retry: leave the banner as-is.
    });

    // Reverb sends a `pusher:error` message (rather than closing the socket
    // outright) when the app is over its connection quota
    // (REVERB_APP_MAX_CONNECTIONS on the server). pusher-js re-emits it here
    // as a generic 'error' event, but the shape differs depending on when it
    // arrives: a rejection during the very first handshake (the common case)
    // comes wrapped as {type:'WebSocketError', error:{type:'PusherError', ...}},
    // while one on an already-established connection is flat
    // {type:'PusherError', data:{...}} — so check both.
    pusherConnection.bind('error', (err) => {
        const pusherError = err?.type === 'PusherError' ? err : err?.error;
        if (pusherError?.type === 'PusherError' && pusherError?.data?.code === 4004) {
            showServerFullModal();
        }
    });
}

/**
 * Shown when Reverb rejects our connection for being over its connection
 * quota. There's no point retrying instantly — a slot has to free up first —
 * so this reloads the whole page every 10s until a connection succeeds.
 */
function showServerFullModal() {
    const modal = document.getElementById('server-full-modal');
    const countdownEl = document.getElementById('server-full-countdown');
    if (!modal || modal.dataset.active) return; // already counting down

    modal.dataset.active = '1';
    modal.classList.remove('hidden');

    let secondsLeft = 10;
    countdownEl.textContent = secondsLeft;
    const interval = setInterval(() => {
        secondsLeft -= 1;
        countdownEl.textContent = Math.max(secondsLeft, 0);
        if (secondsLeft <= 0) {
            clearInterval(interval);
            window.location.reload();
        }
    }, 1_000);
}

// ─── Idle detection ──────────────────────────────────────────────────────────

/**
 * After `GAME_IDLE_TIMEOUT` seconds with no mouse/keyboard/touch activity,
 * shows the "Are you still there?" modal and disconnects the Reverb
 * WebSocket connection to free up a connection slot for other players.
 * Clicking "I'm here!" reloads the page, which re-establishes everything.
 */
function setupIdleMonitor() {
    const idleSeconds = window.GAME_IDLE_TIMEOUT ?? 300;
    if (!idleSeconds || idleSeconds <= 0) return;

    const modal = document.getElementById('idle-modal');
    if (!modal) return;

    let lastActivity = Date.now();
    let idleTriggered = false;

    const recordActivity = () => { lastActivity = Date.now(); };
    ['mousemove', 'mousedown', 'keydown', 'touchstart', 'wheel'].forEach((evt) => {
        document.addEventListener(evt, recordActivity, { passive: true });
    });

    setInterval(() => {
        if (idleTriggered) return;
        if (Date.now() - lastActivity < idleSeconds * 1000) return;

        idleTriggered = true;
        modal.classList.remove('hidden');
        stopCursorPoll();
        apiPost(`${API_PREFIX}/cursor/clear`).finally(() => window.Echo?.disconnect());
    }, 5_000);

    document.getElementById('btn-idle-im-here')?.addEventListener('click', () => {
        window.location.reload();
    });
}

// ─── WebSocket listeners ─────────────────────────────────────────────────────

function setupEcho() {
    window.Echo.channel(window.BOARD_CHANNEL ?? 'game')
        .listen('.cells.revealed', (e) => {
            if (!Array.isArray(e.cells)) return;
            const rgb = e.color ? hexToRgb(e.color) : null;
            for (const [idx, count] of e.cells) {
                state.revealed.set(idx, count);
                state.flagged.delete(idx);
                revealedByPid.set(idx, e.playerId ?? 0);
                if (e.color) {
                    revealedBy.set(idx, e.color);
                    if (rgb) revealedByRgb.set(idx, rgb);
                }
                if (e.username) revealedByUsername.set(idx, e.username);
            }
            if (e.color && e.username) usernameToColor.set(e.username, e.color);
            if (heatmapEnabled) scheduleHeatmapLabels();
            scheduleRevealAnims(e.cells, e.ox, e.oy);
            const wasWon = state.status === 'won';
            state.status = e.status ?? state.status;
            if (e.playerId && e.playerId !== state.myPlayerId) {
                recordCursor(e.playerId, e.ox, e.oy, e.color, e.username);
                triggerEdgePulse(e.ox, e.oy, e.color);
            }
            // Update score if the server sent it for this player via WebSocket
            if (e.playerId === state.myPlayerId && e.newScore != null) {
                state.myScore = e.newScore;
                updatePlayerHUD();
            }
            // On first win event: show banner + summary (non-triggering players fetch updated score)
            if (!wasWon && e.status === 'won') {
                showWinBanner();
                if (e.playerId !== state.myPlayerId && state.myPlayerId) {
                    fetch(`${API_PREFIX}/state`, { headers: { Accept: 'application/json' } })
                        .then(r => r.json())
                        .then(d => {
                            const newTotal = d.player?.score ?? state.myScore;
                            state.winFlagBonus = Math.max(0, newTotal - state.myRevealScore);
                            state.myScore = newTotal;
                            state.myLifetimeScore = d.player?.lifetime_score ?? state.myLifetimeScore;
                            updatePlayerHUD();
                            showWinSummary();
                        });
                } else {
                    showWinSummary();
                }
            }
            render();
            updateHUD();
        })
        .listen('.cell.flagged', (e) => {
            if (e.flagged) {
                state.flagged.set(e.idx, { color: e.color, username: e.username, placedAt: e.placedAt ?? null });
                if (e.isDetonated) state.detonatedFlags.add(e.idx);
                // Animate flag plant for other players (own flags are animated optimistically)
                if (!e.isDetonated && e.playerId !== state.myPlayerId) scheduleFlagAnim(e.idx);
            } else {
                state.flagged.delete(e.idx);
                state.detonatedFlags.delete(e.idx);
                flagAnims.delete(e.idx);
            }
            if (e.playerId && e.playerId !== state.myPlayerId) {
                const cx = e.idx % state.width;
                const cy = Math.floor(e.idx / state.width);
                recordCursor(e.playerId, cx, cy, e.color, e.username);
            }
            // Win triggered by someone else's flag or detonation
            if (e.status === 'won' && state.status !== 'won') {
                state.status = 'won';
                showWinBanner();
                if (state.myPlayerId) {
                    fetch(`${API_PREFIX}/state`, { headers: { Accept: 'application/json' } })
                        .then(r => r.json())
                        .then(d => {
                            const newTotal = d.player?.score ?? state.myScore;
                            state.winFlagBonus  = Math.max(0, newTotal - state.myRevealScore);
                            state.myScore       = newTotal;
                            state.myLifetimeScore = d.player?.lifetime_score ?? state.myLifetimeScore;
                            updatePlayerHUD();
                            showWinSummary();
                        });
                } else {
                    showWinSummary();
                }
            }
            render();
            updateHUD();
        })
        .listen('.player.timeout', (e) => {
            // Show the detonation flash for everyone
            addDetonation(e.idx);
            // Feed entry visible to all
            if (e.username) pushFeed('💥', `${e.username} hit a mine`, e.color || '#ef4444');
            // Only the affected player gets the timeout overlay
            if (e.player_id === state.myPlayerId) {
                applyTimeout(e.until);
            }
        })
        .listen('.player.joined', (e) => {
            pushFeed('👋', `${e.username} joined`, e.color);
        })
        .listen('.cursor.moved', (e) => {
            if (e.playerId === state.myPlayerId) return;
            recordCursor(e.playerId, e.x, e.y, e.color, e.username, e.isDeveloper);
            render();
        })
        .listen('.cursor.cleared', (e) => {
            if (e.playerId === state.myPlayerId) return;
            state.cursors.delete(e.playerId);
            render();
        })
        .listen('.player.color_changed', (e) => {
            // Update any cursor entry for this player
            const cursor = state.cursors.get(e.playerId);
            if (cursor) {
                cursor.color = e.color;
            }
            // Update any flags placed by this player (matched by username)
            for (const [, flag] of state.flagged) {
                if (flag.username === e.username) {
                    flag.color = e.color;
                }
            }
            // If it's the local player, sync state and HUD
            if (e.playerId === state.myPlayerId) {
                state.myPlayerColor = e.color;
                const saved = loadPlayerLocal();
                savePlayerLocal(state.myPlayerName ?? saved?.username ?? '', e.color, saved?.password ?? '');
                updatePlayerHUD();
            }
            render();
        })
        .listen('.game.reset', (e) => {
            clearLocalState();
            state.cursors.clear();
            localStorage.removeItem(VP_KEY);
            state.width     = e.width     ?? state.width;
            state.height    = e.height    ?? state.height;
            state.mineCount = e.mineCount ?? state.mineCount;
            state.mutations = e.mutations  ?? [];
            updateMutationBadges();
            maybShowMutationsModal();
            zoom  = Math.max(getMinZoom(), zoom);
            pan.x = (canvas.width  - state.width  * CELL * zoom) * 0.5;
            pan.y = (canvas.height - state.height * CELL * zoom) * 0.5;
            initMinimap();
            hideWinBanner();
            hideWinSummary();
            render();
            updateHUD();
            // Score is reset to 0 on new game; update HUD if player is registered
            if (state.myPlayerId) updatePlayerHUD();
        })
        .listen('.room.ended', () => {
            if (state.status === 'ended') return;
            state.status = 'ended';
            showToast('🏁 The room owner ended this game.');
            updateHUD();
        })
        .listen('.room.chording_toggled', (e) => {
            state.chordingEnabled = !!e.enabled;
            syncRoomOwnerPanel();
            showToast(state.chordingEnabled ? '✅ Chording enabled for this room' : '⚠️ Chording disabled for this room');
        })
        .listen('.room.renamed', (e) => {
            state.roomName = e.name ?? null;
            const badge = document.getElementById('hud-room-name');
            if (badge) badge.textContent = state.roomName ? ` ${state.roomName}` : ' Private Room';
            syncRoomOwnerPanel();
        })
        .listen('.room.player_kicked', (e) => {
            if (e.playerId === state.myPlayerId) {
                handleKicked();
                return;
            }
            if (e.username) pushFeed('🚫', `${e.username} was removed from the room`, '#f87171');
        });
}

// ─── Action feed ───────────────────────────────────────────────────────────────

const FEED_LIFETIME_MS = 180_000; // 3 minutes

function feedMaxItems() {
    return window.matchMedia('(max-width: 639px)').matches ? 5 : 10;
}

function pushFeed(icon, text, color) {
    const feed = document.getElementById('action-feed');
    if (!feed) return;

    // Sanitise text to prevent XSS from username values
    const safe = document.createElement('span');
    safe.textContent = `${icon} ${text}`;

    const dot = document.createElement('span');
    const mob = window.matchMedia('(max-width: 639px)').matches;
    dot.style.cssText = `display:inline-block;width:${mob ? '6px' : '8px'};height:${mob ? '6px' : '8px'};border-radius:50%;flex-shrink:0;background:${color};`;

    const item = document.createElement('div');
    item.style.cssText = `display:flex;align-items:center;gap:${mob ? '4px' : '6px'};background:rgba(15,23,42,0.82);backdrop-filter:blur(6px);border:1px solid rgba(100,116,139,0.35);border-radius:${mob ? '6px' : '8px'};padding:${mob ? '2px 7px' : '4px 10px'};font-size:${mob ? '9px' : '11px'};font-family:ui-monospace,monospace;color:#e2e8f0;box-shadow:0 1px 4px rgba(0,0,0,0.4);opacity:0;transition:opacity 0.25s;`;
    item.appendChild(dot);
    item.appendChild(safe);

    // Newest at top
    feed.insertBefore(item, feed.firstChild);

    // Trim to limit
    const max = feedMaxItems();
    while (feed.children.length > max) {
        feed.removeChild(feed.lastChild);
    }

    // Fade in
    requestAnimationFrame(() => { item.style.opacity = '1'; });

    // Fade out & remove after lifetime
    const timer = setTimeout(() => {
        item.style.opacity = '0';
        setTimeout(() => item.remove(), 280);
    }, FEED_LIFETIME_MS);

    // If trimmed before its natural expiry, cancel timer
    item._feedTimer = timer;
}

// ─── HUD ─────────────────────────────────────────────────────────────────────

function updateHUD() {
    const safeTotal = state.width * state.height - state.mineCount;
    const labels    = {
        new:     'Waiting for first click…',
        playing: 'Game Active',
        won:     'Board Cleared!',
        ended:   'Game Ended',
    };
    document.getElementById('hud-status').textContent =
        labels[state.status] ?? state.status;
    document.getElementById('hud-cells').textContent =
        `${state.revealed.size.toLocaleString()} / ${safeTotal.toLocaleString()} cells`;
    document.getElementById('hud-flags').textContent =
        `🚩 ${state.flagged.size} / ${state.mineCount.toLocaleString()} mines`;
}

// ─── Toast notification ──────────────────────────────────────────────────────

let toastTimer = null;

function showToast(message, durationMs = 3000) {
    const el = document.getElementById('toast');
    if (!el) return;
    el.textContent = message;
    el.classList.remove('hidden', 'opacity-0');
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        el.classList.add('hidden');
        toastTimer = null;
    }, durationMs);
}

// ─── Win banner ──────────────────────────────────────────────────────────────

function showWinBanner() {
    document.getElementById('win-banner').classList.remove('hidden');
    updateHUD();
}

function hideWinBanner() {
    document.getElementById('win-banner').classList.add('hidden');
    updateHUD();
}

// ─── Win summary modal ───────────────────────────────────────────────────────

function showWinSummary() {
    const modal = document.getElementById('win-summary');
    const breakdown = document.getElementById('win-score-breakdown');

    // Show score breakdown only when we have tracking data for this session
    if (state.myPlayerId && state.winFlagBonus !== null) {
        document.getElementById('win-reveal-pts').textContent = state.myRevealScore.toLocaleString();
        document.getElementById('win-flag-pts').textContent   = `+${state.winFlagBonus.toLocaleString()}`;
        document.getElementById('win-total-pts').textContent  = state.myScore.toLocaleString();
        breakdown.classList.remove('hidden');
    } else {
        breakdown.classList.add('hidden');
    }

    modal.classList.remove('hidden');
}

function hideWinSummary() {
    document.getElementById('win-summary').classList.add('hidden');
}

// ─── General overlay ─────────────────────────────────────────────────────────

function showOverlay(title, sub) {
    document.getElementById('overlay-title').textContent = title;
    document.getElementById('overlay-sub').textContent   = sub;
    document.getElementById('overlay').classList.remove('hidden');
}

function hideOverlay() {
    document.getElementById('overlay').classList.add('hidden');
}

// ─── Timeout overlay with countdown ─────────────────────────────────────────

let countdownInterval = null;

function showTimeoutOverlay(until) {
    if (countdownInterval) clearInterval(countdownInterval);

    document.getElementById('timeout-overlay').classList.remove('hidden');

    function tick() {
        const secs = Math.max(0, Math.ceil(until - Date.now() / 1000));
        const m    = Math.floor(secs / 60);
        const s    = secs % 60;
        document.getElementById('timeout-countdown').textContent =
            `${m}:${String(s).padStart(2, '0')}`;

        if (secs <= 0) {
            clearInterval(countdownInterval);
            countdownInterval        = null;
            state.myTimeoutUntil     = null;
            hideTimeoutOverlay();
        }
    }

    tick();
    countdownInterval = setInterval(tick, 500);
}

function hideTimeoutOverlay() {
    if (countdownInterval) {
        clearInterval(countdownInterval);
        countdownInterval = null;
    }
    document.getElementById('timeout-overlay').classList.add('hidden');
}

// ─── Player colours ───────────────────────────────────────────────────────────

const PLAYER_COLORS = [
    // Reds & Pinks
    '#ef4444', // Red
    '#f87171', // Light Red
    '#ec4899', // Pink
    '#f472b6', // Light Pink
    '#fb7185', // Rose
    // Oranges & Yellows
    '#f97316', // Orange
    '#fb923c', // Light Orange
    '#94561f', // Brown
    '#fbbf24', // Amber
    '#eab308', // Yellow
    '#facc15', // Light Yellow
    // Greens
    '#22c55e', // Green
    '#4ade80', // Light Green
    '#84cc16', // Lime
    '#14b8a6', // Teal
    '#2dd4bf', // Light Teal
    // Blues & Purples
    '#3b82f6', // Blue
    '#60a5fa', // Light Blue
    '#06b6d4', // Cyan
    '#818cf8', // Indigo
    '#8b5cf6', // Violet
    '#a78bfa', // Light Violet
    '#d946ef', // Fuchsia
    // Neutrals
    '#f8fafc', // White
    '#94a3b8', // Silver
    '#64748b', // Slate
];

let selectedColor = PLAYER_COLORS[Math.floor(Math.random() * PLAYER_COLORS.length)];

function savePlayerLocal(username, color, password) {
    localStorage.setItem('minesweeper_player', JSON.stringify({ username, color, password }));
}

// ─── Gameboard theme (icons + colors) ─────────────────────────────────────────

const ICON_THEME_KEY = 'minesweeper_icon_theme';
let iconTheme = 'classic';

// Each theme bundles an icon set with a board color palette.
const THEMES = {
    classic:     { icons: 'emoji',  palette: PALETTE_MODERN },
    fontawesome: { icons: 'fa',     palette: PALETTE_MODERN },
    windows:     { icons: 'sprite', palette: PALETTE_CLASSIC },
    midnight:    { icons: 'emoji',  palette: PALETTE_MIDNIGHT },
};

// Board glyphs per icon set. "emoji" draws the emoji as before; "fa" draws a Font
// Awesome solid glyph (its private-use-area codepoint) in a matching color, since
// unlike color emoji, FA glyphs are painted with the canvas fill color. "sprite" is
// drawn from scratch with canvas primitives below — an original vector recreation
// of the classic mine/flag look, not a copy of any existing artwork.
const BOARD_ICONS = {
    flag:      { emoji: '🚩', fa: '\uf024', faColor: '#ffffff' },
    explosion: { emoji: '💥', fa: '\ue4e9', faColor: '#ef4444' },
};

// Original vector recreation of a classic spiky mine: a black ball with 8 radiating
// spikes and a small highlight dot, sized relative to the cell.
function drawClassicMineSprite(ctx, x, y, size) {
    const r = size * 0.28;

    ctx.strokeStyle = '#000000';
    ctx.lineWidth = Math.max(1, size * 0.09);
    ctx.lineCap = 'round';
    for (let i = 0; i < 8; i++) {
        const a = (i / 8) * Math.PI * 2;
        ctx.beginPath();
        ctx.moveTo(x + Math.cos(a) * r * 0.75, y + Math.sin(a) * r * 0.75);
        ctx.lineTo(x + Math.cos(a) * r * 1.7,  y + Math.sin(a) * r * 1.7);
        ctx.stroke();
    }

    ctx.fillStyle = '#000000';
    ctx.beginPath();
    ctx.arc(x, y, r, 0, Math.PI * 2);
    ctx.fill();

    ctx.fillStyle = '#ffffff';
    ctx.beginPath();
    ctx.arc(x - r * 0.35, y - r * 0.35, r * 0.22, 0, Math.PI * 2);
    ctx.fill();
}

// Original vector recreation of a classic red flag on a black pole and base.
function drawClassicFlagSprite(ctx, x, y, size) {
    const poleX  = x - size * 0.08;
    const top    = y - size * 0.32;
    const bottom = y + size * 0.32;

    ctx.strokeStyle = '#000000';
    ctx.lineWidth = Math.max(1, size * 0.07);
    ctx.lineCap = 'butt';
    ctx.beginPath();
    ctx.moveTo(poleX, top);
    ctx.lineTo(poleX, bottom);
    ctx.stroke();

    ctx.fillStyle = '#ef4444';
    ctx.beginPath();
    ctx.moveTo(poleX, top);
    ctx.lineTo(poleX + size * 0.4, top + size * 0.16);
    ctx.lineTo(poleX, top + size * 0.32);
    ctx.closePath();
    ctx.fill();

    ctx.strokeStyle = '#000000';
    ctx.lineWidth = Math.max(1, size * 0.1);
    ctx.beginPath();
    ctx.moveTo(poleX - size * 0.18, bottom);
    ctx.lineTo(poleX + size * 0.18, bottom);
    ctx.stroke();
}

// Draws a themed board icon (flag / mine) centered at (x, y) at the given size.
function drawBoardIcon(ctx, name, x, y, size) {
    const def = BOARD_ICONS[name];
    if (!def) return;
    const iconSet = THEMES[iconTheme].icons;
    if (iconSet === 'fa') {
        ctx.font = `900 ${size}px "Font Awesome 7 Free"`;
        ctx.fillStyle = def.faColor;
        ctx.fillText(def.fa, x, y);
    } else if (iconSet === 'sprite') {
        if (name === 'flag') {
            drawClassicFlagSprite(ctx, x, y, size);
        } else {
            drawClassicMineSprite(ctx, x, y, size);
        }
    } else {
        ctx.font = `${size}px sans-serif`;
        ctx.fillText(def.emoji, x, y);
    }
}

function setIconTheme(theme) {
    iconTheme = THEMES[theme] ? theme : 'classic';
    C = THEMES[iconTheme].palette;
    localStorage.setItem(ICON_THEME_KEY, iconTheme);

    document.querySelectorAll('.icon-theme-option').forEach(btn => {
        const selected = btn.dataset.theme === iconTheme;
        btn.classList.toggle('border-emerald-500', selected);
        btn.classList.toggle('bg-slate-700',        selected);
        btn.classList.toggle('text-white',          selected);
        btn.classList.toggle('border-slate-600',    !selected);
        btn.classList.toggle('text-slate-400',      !selected);
    });

    render();

    // Canvas text doesn't repaint itself once a webfont finishes loading, so force
    // one more render when the Font Awesome font becomes available.
    if (THEMES[iconTheme].icons === 'fa' && document.fonts?.load) {
        document.fonts.load('900 32px "Font Awesome 7 Free"').then(() => render());
    }
}

function loadIconThemeSetting() {
    const raw = localStorage.getItem(ICON_THEME_KEY);
    setIconTheme(THEMES[raw] ? raw : 'classic');
}

function setupIconThemePicker() {
    document.querySelectorAll('.icon-theme-option').forEach(btn => {
        btn.addEventListener('click', () => setIconTheme(btn.dataset.theme));
    });
}

// ─── Minimap visibility ───────────────────────────────────────────────────────

const MINIMAP_KEY = 'minesweeper_minimap_visible';

function setMinimapVisible(visible) {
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

function loadMinimapSetting() {
    const raw = localStorage.getItem(MINIMAP_KEY);
    // Default is visible (null = first visit)
    setMinimapVisible(raw === null || raw === '1');
}

// ─── Other-player-cursor visibility ──────────────────────────────────────────

const CURSORS_KEY = 'minesweeper_cursors_visible';
let cursorsVisible = true;

function setCursorsVisible(visible) {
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

function loadCursorsSetting() {
    const raw = localStorage.getItem(CURSORS_KEY);
    // Default is visible (null = first visit)
    setCursorsVisible(raw === null || raw === '1');
}

// ─── Off-screen edge pulse (indicates another player revealing off-screen) ───

const EDGE_PULSE_KEY = 'minesweeper_edge_pulses_visible';
let edgePulsesVisible = true;

const EDGE_PULSE_MS   = 700;  // fade-out duration, ms
const EDGE_PULSE_SIZE = 65;   // px, max ring radius

const edgePulses = [];        // { ex, ey, color, start }
let edgePulseAnimFrame = null;

function setEdgePulsesVisible(visible) {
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

function loadEdgePulsesSetting() {
    const raw = localStorage.getItem(EDGE_PULSE_KEY);
    // Default is visible (null = first visit)
    setEdgePulsesVisible(raw === null || raw === '1');
}

// ─── Performance mode — skips cell/cursor animations for low-power devices ───

const PERFORMANCE_MODE_KEY = 'minesweeper_performance_mode';
let performanceMode = false;

function setPerformanceMode(enabled) {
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

function loadPerformanceModeSetting() {
    const raw = localStorage.getItem(PERFORMANCE_MODE_KEY);
    // Default is off (null = first visit) — most devices don't need it.
    setPerformanceMode(raw === '1');
}

/** True when cell (cx, cy) currently falls outside the visible viewport. */
function isCellOffscreen(cx, cy) {
    const cellPx = CELL * zoom;
    const sx = cx * cellPx + pan.x;
    const sy = cy * cellPx + pan.y;
    return sx < 0 || sx > canvas.width || sy < 0 || sy > canvas.height;
}

/** Fires a glowing pulse on whichever screen edge points toward cell (cx, cy). */
function triggerEdgePulse(cx, cy, color) {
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

// ─── Scroll zoom step ─────────────────────────────────────────────────────────

const ZOOM_STEP_KEY = 'minesweeper_zoom_step_pct';
const ZOOM_STEP_DEFAULT = 5;
let zoomStepPct = ZOOM_STEP_DEFAULT;

function setZoomStepPct(pct) {
    zoomStepPct = Math.min(40, Math.max(5, pct));

    const slider = document.getElementById('setting-zoom-step');
    const label  = document.getElementById('setting-zoom-step-value');
    if (slider && Number(slider.value) !== zoomStepPct) slider.value = zoomStepPct;
    if (label) label.textContent = `${zoomStepPct}%`;

    localStorage.setItem(ZOOM_STEP_KEY, String(zoomStepPct));
}

function loadZoomStepSetting() {
    const raw = localStorage.getItem(ZOOM_STEP_KEY);
    const pct = raw !== null ? parseInt(raw, 10) : ZOOM_STEP_DEFAULT;
    setZoomStepPct(Number.isFinite(pct) ? pct : ZOOM_STEP_DEFAULT);
}

function setupZoomStepSlider() {
    document.getElementById('setting-zoom-step')?.addEventListener('input', (e) => {
        setZoomStepPct(parseInt(e.target.value, 10));
    });
}

const VP_KEY = 'minesweeper_viewport';
let vpSaveTimer = null;

function saveViewport() {
    try {
        localStorage.setItem(VP_KEY, JSON.stringify({
            px: pan.x, py: pan.y, zoom,
            bw: state.width, bh: state.height,
        }));
    } catch {}
}

function scheduleSaveViewport() {
    clearTimeout(vpSaveTimer);
    vpSaveTimer = setTimeout(saveViewport, 400);
}

/** Restores pan/zoom from localStorage. Returns false if nothing saved or board size changed. */
function restoreViewport() {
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

function loadPlayerLocal() {
    try {
        const raw = localStorage.getItem('minesweeper_player');
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}

// ─── Player HUD (avatar button) ───────────────────────────────────────────────

function isLightColor(hex) {
    const r = parseInt(hex.slice(1, 3), 16);
    const g = parseInt(hex.slice(3, 5), 16);
    const b = parseInt(hex.slice(5, 7), 16);
    return (r * 0.299 + g * 0.587 + b * 0.114) > 170;
}

const MUTATION_BADGE_META = {
    hardcore:          { icon: '☠️', label: 'Hardcore',      cls: 'text-orange-300 border-orange-700/60 bg-orange-950/70' },
    high_stakes:       { icon: '💸', label: 'High Stakes',   cls: 'text-red-300 border-red-700/60 bg-red-950/70' },
    no_flagging:       { icon: '🚫', label: 'No Flags',      cls: 'text-yellow-300 border-yellow-700/60 bg-yellow-950/70' },
    purists_wet_dream: { icon: '🧹', label: 'Purist',        cls: 'text-blue-300 border-blue-700/60 bg-blue-950/70' },
    fog_of_war:        { icon: '🌫️', label: 'Fog of War',    cls: 'text-slate-300 border-slate-600 bg-slate-800' },
    battle_royale:     { icon: '⚔️', label: 'Territory Control', cls: 'text-green-300 border-green-700/60 bg-green-950/70' },
};

function updateMutationBadges() {
    const btn = document.getElementById('hud-mutations');
    if (!btn) return;
    const count = (state.mutations ?? []).length;
    if (count === 0) {
        btn.classList.add('hidden');
        btn.classList.remove('flex');
        return;
    }
    btn.textContent = `⚡ ${count} mutation${count === 1 ? '' : 's'} active`;
    btn.classList.remove('hidden');
    btn.classList.add('flex');
}

function showMutationsModal(seenKey) {
    const el = document.getElementById('mutations-modal');
    if (!el) return;
    if (seenKey) el.dataset.seenKey = seenKey;
    const list = document.getElementById('mutations-modal-list');
    list.innerHTML = '';
    const defs = window.MUTATION_DEFS ?? {};
    for (const key of state.mutations) {
        const def = defs[key];
        if (!def) continue;
        const div = document.createElement('div');
        div.className = 'flex items-start gap-3';
        const iconEl = document.createElement('span');
        iconEl.className = 'text-2xl shrink-0 mt-0.5';
        iconEl.textContent = def.icon;
        const textEl = document.createElement('div');
        const nameEl = document.createElement('p');
        nameEl.className = 'font-semibold text-white text-sm';
        nameEl.textContent = def.name;
        const descEl = document.createElement('p');
        descEl.className = 'text-slate-400 text-xs mt-0.5';
        descEl.textContent = def.desc;
        textEl.appendChild(nameEl);
        textEl.appendChild(descEl);
        div.appendChild(iconEl);
        div.appendChild(textEl);
        list.appendChild(div);
    }
    el.classList.remove('hidden');
}

function hideMutationsModal() {
    const el = document.getElementById('mutations-modal');
    if (!el) return;
    if (el.dataset.seenKey) sessionStorage.setItem(el.dataset.seenKey, '1');
    el.classList.add('hidden');
}

function maybShowMutationsModal() {
    if (!state.mutations || state.mutations.length === 0) return;
    const seenKey = 'mutations_seen:' + JSON.stringify([...state.mutations].sort());
    if (sessionStorage.getItem(seenKey)) return;
    showMutationsModal(seenKey);
}

function updatePlayerHUD() {
    const btn = document.getElementById('player-avatar-btn');
    if (!btn) return;
    const name  = state.myPlayerName  ?? '?';
    const color = state.myPlayerColor ?? '#475569';
    btn.textContent      = name[0].toUpperCase();
    btn.style.background = color;
    btn.style.color      = isLightColor(color) ? '#0f172a' : '#ffffff';
    btn.classList.remove('hidden');
    if (!btn.querySelector('img')) applyGravatar(btn, window.MY_GRAVATAR_URL);

    // Show the "Create Private Game" button once the player is logged in (if enabled)
    if (state.privateRoomsEnabled) {
        document.getElementById('btn-create-room')?.classList.remove('hidden');
    }

    const scoreEl = document.getElementById('hud-score');
    if (scoreEl) {
        scoreEl.textContent = `${state.myScore.toLocaleString()} pts`;
        scoreEl.classList.remove('hidden');
        scoreEl.classList.toggle('text-red-400', state.myScore < 0);
        scoreEl.classList.toggle('text-emerald-400', state.myScore >= 0);
    }

    // Keep the score panel in sync if it's open
    if (!document.getElementById('score-panel')?.classList.contains('hidden')) {
        refreshScorePanel();
    }
}

// ─── Score breakdown panel ────────────────────────────────────────────────────

function flagCountRange(n) {
    if (n <= 0)   return '0';
    if (n <= 10)  return '1–10';
    if (n <= 50)  return '11–50';
    if (n <= 200) return '51–200';
    if (n <= 500) return '201–500';
    return '500+';
}

function refreshScorePanel() {
    const highStakes  = state.mutations?.includes('high_stakes');
    const penaltyPer  = highStakes ? 30 : 3;
    const mineHitTotal = Math.max(0, state.myRevealScore - state.myScore);
    const mineHits     = Math.round(mineHitTotal / penaltyPer);

    const penaltyEl = document.getElementById('sp-mine-penalty');
    if (penaltyEl) {
        penaltyEl.textContent = highStakes
            ? '−30 pts per mine hit (High Stakes)'
            : '−3 pts per mine hit';
        penaltyEl.classList.toggle('text-red-400', highStakes);
        penaltyEl.classList.toggle('text-slate-500', !highStakes);
    }

    let myFlagCount = 0;
    for (const [idx, flag] of state.flagged) {
        if (flag.username === state.myPlayerName && !state.detonatedFlags.has(idx)) myFlagCount++;
    }

    document.getElementById('sp-reveal').textContent = `+${state.myRevealScore.toLocaleString()}`;

    const minesRow = document.getElementById('sp-mines-row');
    if (mineHits > 0) {
        document.getElementById('sp-mines').textContent =
            `−${mineHitTotal.toLocaleString()} (${mineHits}×)`;
        minesRow.classList.remove('hidden');
    } else {
        minesRow.classList.add('hidden');
    }

    const scoreEl = document.getElementById('sp-score');
    scoreEl.textContent = `${state.myScore.toLocaleString()} pts`;
    scoreEl.className = `font-mono tabular-nums ${state.myScore < 0 ? 'text-red-400' : 'text-emerald-400'}`;

    const flagsRow = document.getElementById('sp-flags-row');
    if (myFlagCount > 0) {
        document.getElementById('sp-flags').textContent = flagCountRange(myFlagCount);
        flagsRow.classList.remove('hidden');
    } else {
        flagsRow.classList.add('hidden');
    }

    document.getElementById('sp-lifetime').textContent =
        `${state.myLifetimeScore.toLocaleString()} pts`;
}

function setupScorePanel() {
    const scoreEl = document.getElementById('hud-score');
    const panel   = document.getElementById('score-panel');

    scoreEl.addEventListener('click', (e) => {
        e.stopPropagation();
        if (panel.classList.contains('hidden')) {
            refreshScorePanel();
            panel.classList.remove('hidden');
        } else {
            panel.classList.add('hidden');
        }
    });

    document.addEventListener('click', (e) => {
        if (!panel.classList.contains('hidden') && !panel.contains(e.target)) {
            panel.classList.add('hidden');
        }
    });
}

// ─── Onboarding modal ─────────────────────────────────────────────────────────

function buildColorPicker() {
    const container = document.getElementById('color-picker');
    if (!container || container.children.length > 0) return;
    for (const color of PLAYER_COLORS) {
        const btn = document.createElement('button');
        btn.type           = 'button';
        btn.dataset.color  = color;
        btn.title          = color;
        btn.style.cssText  = `
            width:36px; height:36px; border-radius:50%; cursor:pointer;
            background:${color}; border:3px solid transparent;
            transition: border-color 0.15s, transform 0.15s;
        `;
        btn.addEventListener('click', () => {
            selectedColor = color;
            container.querySelectorAll('button').forEach((b) => {
                const sel = b.dataset.color === color;
                b.style.borderColor = sel ? '#ffffff' : 'transparent';
                b.style.transform   = sel ? 'scale(1.25)' : 'scale(1)';
            });
        });
        if (color === selectedColor) {
            btn.style.borderColor = '#ffffff';
            btn.style.transform   = 'scale(1.25)';
        }
        container.appendChild(btn);
    }
}

const ONBOARDING_TABS = ['new', 'return', 'support'];

function switchOnboardingTab(tab) {
    for (const name of ONBOARDING_TABS) {
        const active = name === tab;
        document.getElementById(`form-${name}`).classList.toggle('hidden', !active);

        const btn = document.getElementById(`tab-${name}-btn`);
        btn.classList.toggle('border-emerald-400', active);
        btn.classList.toggle('text-emerald-400',   active);
        btn.classList.toggle('border-transparent', !active);
        btn.classList.toggle('text-slate-400',     !active);
    }
}

function showOnboarding(tab = 'new') {
    buildColorPicker();
    const el = document.getElementById('onboarding');
    if (el) el.classList.remove('hidden');
    switchOnboardingTab(tab);
    // Pre-fill username on returning tab if we have local data
    const saved = loadPlayerLocal();
    if (saved) {
        const u = document.getElementById('input-return-username');
        if (u && !u.value) u.value = saved.username;
    }
}

function hideOnboarding() {
    const el = document.getElementById('onboarding');
    if (el) el.classList.add('hidden');
}

// ─── Profile panel ────────────────────────────────────────────────────────────

// Overlays a Gravatar image on a colored-initial avatar element (which must already
// have `relative overflow-hidden`). Falls back to the initial/color underneath if
// the image 404s (no Gravatar for that email) or fails to load.
function applyGravatar(el, gravatarUrl) {
    if (!gravatarUrl) return;
    const img = document.createElement('img');
    img.src = gravatarUrl;
    img.alt = '';
    img.className = 'absolute inset-0 w-full h-full object-cover';
    img.onerror = () => img.remove();
    el.appendChild(img);
}

function showProfile() {
    const saved = loadPlayerLocal();
    const name  = saved?.username ?? state.myPlayerName ?? '?';
    const color = saved?.color    ?? state.myPlayerColor ?? '#475569';
    const pass  = saved?.password ?? '?????';

    const avatar = document.getElementById('profile-avatar-large');
    if (avatar) {
        avatar.textContent      = name[0].toUpperCase();
        avatar.style.background = color;
        avatar.style.color      = isLightColor(color) ? '#0f172a' : '#ffffff';
        applyGravatar(avatar, window.MY_GRAVATAR_URL);
    }
    const uEl = document.getElementById('profile-username');
    const pEl = document.getElementById('profile-password');
    if (uEl) uEl.textContent = name;
    if (pEl) pEl.dataset.password = pass;
    setPasswordRevealed(false);

    const link = document.getElementById('profile-link');
    if (link) link.href = `/player/${encodeURIComponent(name)}`;

    document.getElementById('profile-panel').classList.remove('hidden');
}

// Shows/hides the actual password text in the profile panel, swapping the eye icon
// and dot-masking the value (dot count mirrors length so users see a length hint).
function setPasswordRevealed(revealed) {
    const pEl  = document.getElementById('profile-password');
    const btn  = document.getElementById('btn-toggle-password');
    const icon = btn?.querySelector('i');
    if (!pEl) return;

    const pass = pEl.dataset.password ?? '';
    pEl.textContent = revealed ? pass : '•'.repeat(Math.max(5, pass.length));

    if (btn) {
        const label = revealed ? 'Hide password' : 'Show password';
        btn.setAttribute('aria-pressed', String(revealed));
        btn.setAttribute('aria-label', label);
        btn.title = label;
    }
    if (icon) {
        icon.classList.toggle('fa-eye', !revealed);
        icon.classList.toggle('fa-eye-slash', revealed);
    }
}

function hideProfile() {
    document.getElementById('profile-panel').classList.add('hidden');
}

// ─── Player API ───────────────────────────────────────────────────────────────

async function joinPlayer(username, color) {
    const errorEl = document.getElementById('join-error');
    errorEl.classList.add('hidden');

    const turnstileToken = document.querySelector('#turnstile-widget [name="cf-turnstile-response"]')?.value;
    if (!turnstileToken) {
        errorEl.textContent = 'Please complete the verification challenge.';
        errorEl.classList.remove('hidden');
        return;
    }

    const email = document.getElementById('input-email')?.value.trim() || null;
    const data = await apiPost('/player/join', {
        username: username.trim(),
        color,
        email: email || undefined,
        'cf-turnstile-response': turnstileToken,
    });

    if (!data.ok) {
        const msgs = {
            username_taken: 'That username is already taken.',
            email_taken:    'That email is already linked to another account.',
        };
        errorEl.textContent = msgs[data.reason] ?? (data.message ?? 'Something went wrong.');
        errorEl.classList.remove('hidden');
        window.turnstile?.reset('#turnstile-widget');
        return;
    }

    savePlayerLocal(data.username, data.color, data.password);
    state.myPlayerId    = data.player_id;
    state.myPlayerName  = data.username;
    state.myPlayerColor = data.color;

    hideOnboarding();
    updateHUD();
    updatePlayerHUD();
    startCursorPoll();
    maybShowMutationsModal();
}

async function rejoinPlayer(username, password) {
    const errorEl = document.getElementById('rejoin-error');
    errorEl.classList.add('hidden');

    const data = await apiPost('/player/rejoin', { username: username.trim(), password: password.trim() });

    if (!data.ok) {
        errorEl.textContent = data.reason === 'banned'
            ? 'This account has been banned.'
            : 'Invalid username or password.';
        errorEl.classList.remove('hidden');
        return;
    }

    // Store password from form input (server never returns it for security)
    savePlayerLocal(data.username, data.color, password.trim());
    state.myPlayerId      = data.player_id;
    state.myPlayerName    = data.username;
    state.myPlayerColor   = data.color;
    state.myScore         = data.score         ?? 0;
    state.myLifetimeScore = data.lifetime_score ?? 0;

    hideOnboarding();
    updateHUD();
    updatePlayerHUD();
    startCursorPoll();
    maybShowMutationsModal();
}

// ─── Onboarding event listeners ───────────────────────────────────────────────

function setupOnboarding() {
    buildColorPicker();
    document.getElementById('tab-new-btn').addEventListener('click', () => switchOnboardingTab('new'));
    document.getElementById('tab-return-btn').addEventListener('click', () => switchOnboardingTab('return'));
    document.getElementById('tab-support-btn').addEventListener('click', () => switchOnboardingTab('support'));

    document.getElementById('btn-join').addEventListener('click', () => {
        const username = document.getElementById('input-username').value.trim();
        if (!username) return;
        joinPlayer(username, selectedColor);
    });

    document.getElementById('input-username').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') document.getElementById('btn-join').click();
    });

    document.getElementById('btn-rejoin').addEventListener('click', () => {
        const username = document.getElementById('input-return-username').value.trim();
        const password = document.getElementById('input-return-password').value.trim();
        if (!username || password.length < 5) return;
        rejoinPlayer(username, password);
    });

    document.getElementById('input-return-password').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') document.getElementById('btn-rejoin').click();
    });

    // Forgot password toggle
    document.getElementById('btn-show-forgot').addEventListener('click', () => {
        document.getElementById('forgot-form').classList.toggle('hidden');
    });

    document.getElementById('btn-send-forgot').addEventListener('click', async () => {
        const email     = document.getElementById('input-forgot-email').value.trim();
        const errorEl   = document.getElementById('forgot-error');
        const successEl = document.getElementById('forgot-success');
        const btn       = document.getElementById('btn-send-forgot');
        errorEl.classList.add('hidden');
        successEl.classList.add('hidden');
        if (!email) return;
        btn.disabled = true;
        btn.textContent = 'Sending…';
        const data = await apiPost('/player/forgot-password', { email });
        btn.disabled = false;
        btn.textContent = 'Send New Code';
        if (data?.reason === 'rate_limited') {
            errorEl.textContent = 'Too many requests — try again in an hour.';
            errorEl.classList.remove('hidden');
        } else {
            successEl.classList.remove('hidden');
        }
    });

    document.getElementById('input-forgot-email').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') document.getElementById('btn-send-forgot').click();
    });

    // Spectate button — close modal, watch without joining
    document.getElementById('btn-spectate').addEventListener('click', () => {
        state.isSpectating = true;
        hideOnboarding();
        document.getElementById('btn-join-from-spectate')?.classList.remove('hidden');
        updateHUD();
    });

    // Join button in HUD (shown only while spectating)
    document.getElementById('btn-join-from-spectate')?.addEventListener('click', () => {
        const saved = loadPlayerLocal();
        showOnboarding(saved ? 'return' : 'new');
    });

    // Spectate button — close modal, watch without joining
    document.getElementById('btn-spectate').addEventListener('click', () => {
        state.isSpectating = true;
        hideOnboarding();
        document.getElementById('btn-join-from-spectate')?.classList.remove('hidden');
        updateHUD();
    });

    // Join button in HUD (shown only while spectating)
    document.getElementById('btn-join-from-spectate')?.addEventListener('click', () => {
        const saved = loadPlayerLocal();
        showOnboarding(saved ? 'return' : 'new');
    });

    // Avatar button toggles profile panel
    document.getElementById('player-avatar-btn').addEventListener('click', (e) => {
        e.stopPropagation();
        const panel = document.getElementById('profile-panel');
        if (panel.classList.contains('hidden')) showProfile();
        else hideProfile();
    });

    // Toggle password visibility in profile panel
    document.getElementById('btn-toggle-password')?.addEventListener('click', () => {
        const btn = document.getElementById('btn-toggle-password');
        setPasswordRevealed(btn.getAttribute('aria-pressed') !== 'true');
    });

    // Copy password from profile panel
    document.getElementById('btn-copy-password')?.addEventListener('click', () => {
        const btn  = document.getElementById('btn-copy-password');
        const icon = btn.querySelector('i');
        const pass = document.getElementById('profile-password')?.dataset.password;
        if (!pass) return;
        navigator.clipboard.writeText(pass).then(() => {
            icon?.classList.replace('fa-copy', 'fa-check');
            btn.title = 'Copied!';
            setTimeout(() => {
                icon?.classList.replace('fa-check', 'fa-copy');
                btn.title = 'Copy password';
            }, 2000);
        });
    });

    // Switch account from profile panel
    document.getElementById('btn-switch-account').addEventListener('click', () => {
        hideProfile();
        showOnboarding('return');
    });

    // More settings link in profile panel
    document.getElementById('btn-more-settings')?.addEventListener('click', () => {
        hideProfile();
        openSettingsModal();
    });

    // Change color button in settings modal
    document.getElementById('btn-change-color')?.addEventListener('click', () => {
        closeSettingsModal();
        openColorModal();
    });

    // Change password button in settings modal
    document.getElementById('btn-change-password')?.addEventListener('click', () => {
        closeSettingsModal();
        openPasswordModal();
    });

    // Minimap toggle in settings
    document.getElementById('setting-minimap-label').addEventListener('click', () => {
        const visible = document.getElementById('minimap').classList.contains('hidden');
        setMinimapVisible(visible);
    });

    // Other-player-cursors toggle in settings
    document.getElementById('setting-cursors-label').addEventListener('click', () => {
        setCursorsVisible(!cursorsVisible);
    });

    // Off-screen edge pulse toggle in settings
    document.getElementById('setting-edgepulse-label').addEventListener('click', () => {
        setEdgePulsesVisible(!edgePulsesVisible);
    });

    // Performance mode toggle in the "More settings" modal
    document.getElementById('setting-performance-label')?.addEventListener('click', () => {
        setPerformanceMode(!performanceMode);
    });

    // Click outside profile panel closes it
    document.addEventListener('click', () => hideProfile());
    document.getElementById('profile-panel').addEventListener('click', (e) => e.stopPropagation());
}

// ─── Settings modal ───────────────────────────────────────────────────────────

function openSettingsModal() {
    document.getElementById('settings-modal')?.classList.remove('hidden');
}

function closeSettingsModal() {
    document.getElementById('settings-modal')?.classList.add('hidden');
}

function setupSettingsModal() {
    document.getElementById('btn-settings-modal-close')?.addEventListener('click', closeSettingsModal);

    document.getElementById('settings-modal')?.addEventListener('click', (e) => {
        if (e.target === document.getElementById('settings-modal')) closeSettingsModal();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeSettingsModal();
    });
}

// ─── Achievement unlock toasts ──────────────────────────────────────────────────

let achievementToastQueue = Promise.resolve();

// Queues one toast per unlocked achievement so simultaneous unlocks don't clobber each other.
function showAchievementToasts(unlocked) {
    if (!Array.isArray(unlocked) || unlocked.length === 0) return;
    for (const a of unlocked) {
        achievementToastQueue = achievementToastQueue.then(() => new Promise(resolve => {
            showToast(`🏆 Achievement Unlocked: ${a.name}`, 4000);
            setTimeout(resolve, 4200);
        }));
    }
}

function initAchievementUnlock() {
    // Strip the ?badge= param regardless of outcome so a reload can't re-trigger it.
    const url = new URL(window.location.href);
    if (url.searchParams.has('badge')) {
        url.searchParams.delete('badge');
        window.history.replaceState({}, '', url.pathname + url.search + url.hash);
    }

    showAchievementToasts(window.ACHIEVEMENTS_UNLOCKED);
}

// ─── Announcement ─────────────────────────────────────────────────────────────

let announcementTargetMs  = null;
let announcementLockBoard = false;
let announcementTimer     = null;

function isBoardLocked() {
    if (window.ROOM_SLUG) return false; // announcement lock only applies to the public board
    return announcementLockBoard && announcementTargetMs !== null && Date.now() < announcementTargetMs;
}

// Formats a millisecond duration as "2d 4h 15m", "3h 5m 20s", or "5m 20s".
function formatCountdown(ms) {
    if (ms <= 0) return 'Live now!';
    const totalSeconds = Math.floor(ms / 1000);
    const days  = Math.floor(totalSeconds / 86400);
    const hours = Math.floor((totalSeconds % 86400) / 3600);
    const mins  = Math.floor((totalSeconds % 3600) / 60);
    const secs  = totalSeconds % 60;
    if (days > 0) return `${days}d ${hours}h ${mins}m`;
    if (hours > 0) return `${hours}h ${mins}m ${secs}s`;
    return `${mins}m ${secs}s`;
}

function initAnnouncement() {
    const a   = window.ANNOUNCEMENT;
    const bar = document.getElementById('announcement-bar');
    if (!a || !bar) return;

    announcementTargetMs  = new Date(a.target_at).getTime();
    announcementLockBoard = !!a.lock_board;

    const excerptEl = document.getElementById('announcement-excerpt');
    if (excerptEl) {
        excerptEl.textContent = a.title.length > 40 ? a.title.slice(0, 40).trimEnd() + '…' : a.title;
    }

    const titleEl = document.getElementById('announcement-modal-title');
    if (titleEl) titleEl.textContent = a.title;

    // body_html is pre-rendered server-side from Markdown (Str::markdown), safe to inject.
    const bodyEl = document.getElementById('announcement-modal-body');
    if (bodyEl) bodyEl.innerHTML = a.body_html ?? '';

    let targetLabel;
    try {
        targetLabel = `${new Intl.DateTimeFormat(undefined, {
            dateStyle: 'medium', timeStyle: 'short', timeZone: a.timezone,
        }).format(new Date(a.target_at))} (${a.timezone})`;
    } catch {
        targetLabel = new Date(a.target_at).toString();
    }
    const targetEl = document.getElementById('announcement-modal-target');
    if (targetEl) targetEl.textContent = targetLabel;

    const lockNote = document.getElementById('announcement-modal-lock-note');
    if (lockNote) {
        lockNote.classList.toggle('hidden', !announcementLockBoard);
        lockNote.classList.toggle('flex', announcementLockBoard);
    }

    bar.classList.remove('hidden');
    bar.classList.add('flex');

    updateAnnouncementCountdown();
    announcementTimer = setInterval(updateAnnouncementCountdown, 1000);
}

function updateAnnouncementCountdown() {
    if (announcementTargetMs === null) return;
    const remaining = announcementTargetMs - Date.now();
    const live = remaining <= 0;

    const compactEl = document.getElementById('announcement-countdown');
    if (compactEl) compactEl.textContent = live ? '🎉 Live now!' : formatCountdown(remaining);

    const modalEl = document.getElementById('announcement-modal-countdown');
    if (modalEl) modalEl.textContent = live ? "🎉 It's happening now!" : formatCountdown(remaining);

    if (live && announcementTimer) {
        clearInterval(announcementTimer);
        announcementTimer     = null;
        announcementLockBoard = false; // stop enforcing client-side once the time has passed
    }
}

function openAnnouncementModal() {
    document.getElementById('announcement-modal')?.classList.remove('hidden');
}

function closeAnnouncementModal() {
    document.getElementById('announcement-modal')?.classList.add('hidden');
}

function setupAnnouncementModal() {
    document.getElementById('announcement-bar')?.addEventListener('click', openAnnouncementModal);
    document.getElementById('btn-announcement-modal-close')?.addEventListener('click', closeAnnouncementModal);

    document.getElementById('announcement-modal')?.addEventListener('click', (e) => {
        if (e.target === document.getElementById('announcement-modal')) closeAnnouncementModal();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeAnnouncementModal();
    });
}

// ─── Color modal ─────────────────────────────────────────────────────────────

let colorModalSelected = null;

function openColorModal() {
    const modal     = document.getElementById('color-modal');
    const container = document.getElementById('color-modal-picker');
    const errorEl   = document.getElementById('color-modal-error');
    if (!modal || !container) return;

    errorEl?.classList.add('hidden');
    colorModalSelected = state.myPlayerColor ?? '#3b82f6';

    container.innerHTML = '';
    for (const color of PLAYER_COLORS) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.dataset.color = color;
        btn.style.cssText = `width:36px;height:36px;border-radius:50%;background:${color};border:3px solid transparent;transition:border-color 0.12s,transform 0.12s;cursor:pointer;flex-shrink:0;`;
        if (color === colorModalSelected) {
            btn.style.borderColor = '#ffffff';
            btn.style.transform   = 'scale(1.2)';
        }
        btn.addEventListener('click', () => {
            colorModalSelected = color;
            container.querySelectorAll('button').forEach((b) => {
                const sel = b.dataset.color === color;
                b.style.borderColor = sel ? '#ffffff' : 'transparent';
                b.style.transform   = sel ? 'scale(1.2)' : 'scale(1)';
            });
        });
        container.appendChild(btn);
    }

    modal.classList.remove('hidden');
}

function closeColorModal() {
    document.getElementById('color-modal')?.classList.add('hidden');
}

function setupColorModal() {
    document.getElementById('btn-color-modal-close')?.addEventListener('click', closeColorModal);

    document.getElementById('color-modal')?.addEventListener('click', (e) => {
        if (e.target === document.getElementById('color-modal')) closeColorModal();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeColorModal();
    });

    document.getElementById('btn-color-modal-save')?.addEventListener('click', async () => {
        const color   = colorModalSelected;
        const errorEl = document.getElementById('color-modal-error');
        if (!color) return;
        errorEl.classList.add('hidden');

        const data = await apiPost('/player/color', { color });
        if (!data.ok) {
            if (data.reason === 'rate_limited') {
                errorEl.textContent = `Color change on cooldown. Try again in ${formatRetryAfter(data.retry_after ?? 60)}.`;
            } else {
                errorEl.textContent = data.message ?? 'Failed to save color.';
            }
            errorEl.classList.remove('hidden');
            return;
        }

        state.myPlayerColor = color;
        const saved = loadPlayerLocal();
        savePlayerLocal(state.myPlayerName ?? saved?.username ?? '', color, saved?.password ?? '');
        updatePlayerHUD();
        closeColorModal();
        showToast('🎨 Color updated!');
    });
}

// ─── Password modal ───────────────────────────────────────────────────────────

function openPasswordModal() {
    const modal = document.getElementById('password-modal');
    const errorEl = document.getElementById('password-modal-error');
    if (!modal) return;

    errorEl?.classList.add('hidden');
    const newEl = document.getElementById('input-new-password');
    if (newEl) newEl.value = '';

    modal.classList.remove('hidden');
    newEl?.focus();
}

function closePasswordModal() {
    document.getElementById('password-modal')?.classList.add('hidden');
}

function setupPasswordModal() {
    document.getElementById('btn-password-modal-close')?.addEventListener('click', closePasswordModal);

    document.getElementById('password-modal')?.addEventListener('click', (e) => {
        if (e.target === document.getElementById('password-modal')) closePasswordModal();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closePasswordModal();
    });

    document.getElementById('btn-password-modal-save')?.addEventListener('click', async () => {
        const errorEl = document.getElementById('password-modal-error');
        const newPassword = document.getElementById('input-new-password')?.value ?? '';
        errorEl.classList.add('hidden');

        if (newPassword.length < 5) {
            errorEl.textContent = 'New password must be at least 5 characters.';
            errorEl.classList.remove('hidden');
            return;
        }

        const data = await apiPost('/player/password', { password: newPassword });

        if (!data.ok) {
            if (data.reason === 'rate_limited') {
                errorEl.textContent = `Password change on cooldown — try again in ${formatRetryAfter(data.retry_after ?? 60)}.`;
            } else {
                errorEl.textContent = data.message ?? 'Failed to save password.';
            }
            errorEl.classList.remove('hidden');
            return;
        }

        const saved = loadPlayerLocal();
        savePlayerLocal(saved?.username ?? state.myPlayerName ?? '', saved?.color ?? state.myPlayerColor ?? '', newPassword);
        closePasswordModal();
        showToast(data.emailed ? '🔒 Password updated! A confirmation email was sent.' : '🔒 Password updated!');
    });
}

// ─── Players modal ────────────────────────────────────────────────────────────

async function openPlayersModal() {
    const modal = document.getElementById('players-modal');
    const list  = document.getElementById('players-list');
    if (!modal || !list) return;

    list.innerHTML = '<p class="text-slate-500 text-sm text-center py-6">Loading…</p>';
    modal.classList.remove('hidden');

    let top5 = [], myRank = null, players = [];
    try {
        const res  = await fetch(`${API_PREFIX}/players`, { headers: { Accept: 'application/json' } });
        const data = await res.json();
        top5    = data.top5    ?? [];
        myRank  = data.my_rank ?? null;
        players = data.players ?? [];
    } catch {
        list.innerHTML = '<p class="text-red-400 text-sm text-center py-6">Failed to load players.</p>';
        return;
    }

    list.innerHTML = '';

    // ── Leaderboard section ───────────────────────────────────────────────
    if (top5.length > 0) {
        const lbHeader = document.createElement('p');
        lbHeader.className = 'text-xs text-slate-500 uppercase tracking-wide px-1 pb-1';
        lbHeader.textContent = 'Leaderboard';
        list.appendChild(lbHeader);

        const medals = ['🥇', '🥈', '🥉'];

        top5.forEach((p, i) => {
            const isMe = p.id === state.myPlayerId;
            const row  = document.createElement('div');
            row.className = 'flex items-center gap-3 cursor-pointer ' + (isMe ? 'bg-emerald-900/40 ring-1 ring-emerald-600/50' : 'bg-slate-900/60 hover:bg-slate-700/60') + ' rounded-xl px-3 py-2.5 transition';
            row.addEventListener('click', () => { window.location.href = `/player/${encodeURIComponent(p.username)}`; });

            // Rank / medal
            const rankEl = document.createElement('span');
            rankEl.className = 'text-base w-6 text-center shrink-0';
            rankEl.textContent = medals[i] ?? `#${i + 1}`;

            // Avatar
            const avatar = document.createElement('div');
            avatar.className = 'relative overflow-hidden w-7 h-7 rounded-full flex items-center justify-center font-bold text-xs shrink-0';
            avatar.textContent      = p.username[0].toUpperCase();
            avatar.style.background = p.color;
            avatar.style.color      = isLightColor(p.color) ? '#0f172a' : '#ffffff';
            applyGravatar(avatar, p.gravatar);

            // Name
            const nameEl = document.createElement('div');
            nameEl.className = 'flex-1 min-w-0 flex items-center gap-1.5 font-semibold text-white text-sm';
            const nameText = document.createElement('span');
            nameText.className = 'truncate';
            nameText.textContent = p.username + (isMe ? ' (you)' : '');
            nameEl.appendChild(nameText);
            if (p.is_developer) nameEl.appendChild(makeDevBadge(p.color));

            // Score
            const scoreEl = document.createElement('div');
            scoreEl.className = 'text-xs font-mono shrink-0 ' + (p.score >= 0 ? 'text-emerald-400' : 'text-red-400');
            scoreEl.textContent = (p.score >= 0 ? '+' : '') + p.score.toLocaleString();

            row.appendChild(rankEl);
            row.appendChild(avatar);
            row.appendChild(nameEl);
            row.appendChild(scoreEl);
            list.appendChild(row);
        });

        // Separator + caller rank
        const sep = document.createElement('div');
        sep.className = 'flex items-center gap-2 px-1 py-1';

        const dots = document.createElement('span');
        dots.className = 'text-slate-600 text-sm font-mono';
        dots.textContent = '···';

        sep.appendChild(dots);

        if (myRank !== null && state.myPlayerId) {
            // Only show the rank pill if the caller isn't already in the top 5
            const inTop5 = top5.some(p => p.id === state.myPlayerId);
            if (!inTop5) {
                const rankPill = document.createElement('span');
                rankPill.className = 'text-xs font-mono text-slate-400 bg-slate-700 rounded-full px-2.5 py-0.5';
                rankPill.textContent = `You are #${myRank}`;
                sep.appendChild(rankPill);
            }
        }

        list.appendChild(sep);
    }

    // ── Active players section ────────────────────────────────────────────
    const activeHeader = document.createElement('p');
    activeHeader.className = 'text-xs text-slate-500 uppercase tracking-wide px-1 pb-1 pt-1';
    activeHeader.textContent = 'Active Now';
    list.appendChild(activeHeader);

    if (players.length === 0) {
        const empty = document.createElement('p');
        empty.className = 'text-slate-600 text-xs text-center py-3';
        empty.textContent = 'No active players right now.';
        list.appendChild(empty);
    } else {
        for (const p of players) {
            const isMe = p.id === state.myPlayerId;

            const row = document.createElement('div');
            row.className = 'flex items-center gap-3 cursor-pointer ' + (isMe ? 'bg-emerald-900/40 ring-1 ring-emerald-600/50' : 'bg-slate-900/60 hover:bg-slate-700/60') + ' rounded-xl px-4 py-3 transition';
            row.addEventListener('click', () => { window.location.href = `/player/${encodeURIComponent(p.username)}`; });

            const avatar = document.createElement('div');
            avatar.className = 'relative overflow-hidden w-9 h-9 rounded-full flex items-center justify-center font-bold text-sm shrink-0';
            avatar.textContent      = p.username[0].toUpperCase();
            avatar.style.background = p.color;
            avatar.style.color      = isLightColor(p.color) ? '#0f172a' : '#ffffff';
            applyGravatar(avatar, p.gravatar);

            const info = document.createElement('div');
            info.className = 'flex-1 min-w-0';

            const nameEl = document.createElement('div');
            nameEl.className = 'flex items-center gap-1.5 font-semibold text-white text-sm';
            const nameText = document.createElement('span');
            nameText.className = 'truncate';
            nameText.textContent = p.username + (isMe ? ' (you)' : '');
            nameEl.appendChild(nameText);
            if (p.is_developer) nameEl.appendChild(makeDevBadge(p.color));

            const scoreEl = document.createElement('div');
            scoreEl.className = 'text-xs font-mono mt-0.5 ' + (p.score >= 0 ? 'text-emerald-400' : 'text-red-400');
            scoreEl.textContent = (p.score >= 0 ? '+' : '') + p.score.toLocaleString() + ' pts this game';

            info.appendChild(nameEl);
            info.appendChild(scoreEl);
            row.appendChild(avatar);
            row.appendChild(info);

            if (!isMe && p.cursor_x != null && p.cursor_y != null) {
                const jumpBtn = document.createElement('button');
                jumpBtn.className = 'shrink-0 px-2.5 py-1 rounded-lg bg-emerald-700 hover:bg-emerald-600 active:bg-emerald-800 text-white text-xs font-semibold transition';
                jumpBtn.textContent = '→ Jump';
                jumpBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    gotoCell(p.cursor_x, p.cursor_y);
                    closePlayersModal();
                });
                row.appendChild(jumpBtn);
            }

            if (!isMe && window.IS_ROOM_OWNER) {
                const kickBtn = document.createElement('button');
                kickBtn.className = 'shrink-0 px-2.5 py-1 rounded-lg bg-red-900/70 hover:bg-red-800 text-red-200 text-xs font-semibold transition';
                kickBtn.textContent = 'Kick';
                kickBtn.addEventListener('click', async (e) => {
                    e.stopPropagation();
                    if (!confirm(`Remove ${p.username} from this room?`)) return;
                    kickBtn.disabled = true;
                    const data = await apiPost(`${API_PREFIX}/kick`, { player_id: p.id });
                    if (!data.ok) {
                        kickBtn.disabled = false;
                        showToast('⚠️ Failed to remove player.');
                        return;
                    }
                    row.remove();
                });
                row.appendChild(kickBtn);
            }

            list.appendChild(row);
        }
    }
}

/** Small "DEV" pill for developer-flagged players, colored to match their chosen color. */
function makeDevBadge(color) {
    const badge = document.createElement('span');
    badge.textContent = 'DEV';
    badge.title = 'Developer';
    badge.className = 'shrink-0 text-[10px] font-bold px-1.5 py-0.5 rounded-full';
    badge.style.background = color;
    badge.style.color = isLightColor(color) ? '#0f172a' : '#ffffff';
    return badge;
}

function closePlayersModal() {
    document.getElementById('players-modal')?.classList.add('hidden');
}

function setupPlayersModal() {
    document.getElementById('btn-players')?.addEventListener('click', openPlayersModal);
    document.getElementById('btn-players-close')?.addEventListener('click', closePlayersModal);
    document.getElementById('players-modal')?.addEventListener('click', (e) => {
        if (e.target === document.getElementById('players-modal')) closePlayersModal();
    });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closePlayersModal(); });
}

// ─── Heatmap labels ───────────────────────────────────────────────────────────

function scheduleHeatmapLabels() {
    clearTimeout(heatmapLabelTimer);
    heatmapLabelTimer = setTimeout(recomputeHeatmapLabels, 400);
}

function recomputeHeatmapLabels() {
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

function drawHeatmapLabels(cellPx) {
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

function setupHeatmap() {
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

// ─── Mobile "more actions" menu ───────────────────────────────────────────────
// On mobile the heatmap/players/help/create-room icons collapse into this
// dropdown; from the `sm` breakpoint up it's a no-op (buttons render inline).

function setupMoreMenu() {
    const wrapper = document.getElementById('more-menu-wrapper');
    const trigger = document.getElementById('btn-more');
    const panel   = document.getElementById('more-menu');
    if (!wrapper || !trigger || !panel) return;

    const isOpen = () => !panel.classList.contains('hidden');

    const open = () => {
        panel.classList.remove('hidden');
        trigger.setAttribute('aria-expanded', 'true');
    };
    const close = () => {
        panel.classList.add('hidden');
        trigger.setAttribute('aria-expanded', 'false');
    };

    trigger.addEventListener('click', (e) => {
        e.stopPropagation();
        isOpen() ? close() : open();
    });

    // Close after any action inside the panel is chosen.
    panel.addEventListener('click', (e) => {
        if (e.target.closest('button')) close();
    });

    document.addEventListener('click', (e) => {
        if (isOpen() && !wrapper.contains(e.target)) close();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') close();
    });
}

// ─── Help modal ───────────────────────────────────────────────────────────────

function setupHelp() {
    const modal    = document.getElementById('help-modal');
    const btnOpen  = document.getElementById('btn-help');
    const btnClose = document.getElementById('btn-help-close');
    if (!modal || !btnOpen) return;

    const open  = () => modal.classList.remove('hidden');
    const close = () => modal.classList.add('hidden');

    btnOpen.addEventListener('click', open);
    if (btnClose) btnClose.addEventListener('click', close);
    modal.addEventListener('click', (e) => { if (e.target === modal) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
}

// ─── About modal ────────────────────────────────────────────────────────────

function setupAbout() {
    const modal    = document.getElementById('about-modal');
    const btnOpen  = document.getElementById('btn-open-about');
    const btnClose = document.getElementById('btn-about-modal-close');
    if (!modal || !btnOpen) return;

    const open  = () => { hideProfile(); modal.classList.remove('hidden'); };
    const close = () => modal.classList.add('hidden');

    btnOpen.addEventListener('click', open);
    if (btnClose) btnClose.addEventListener('click', close);
    modal.addEventListener('click', (e) => { if (e.target === modal) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
}

// ─── Input ───────────────────────────────────────────────────────────────────

// Guard against synthetic mouse events that browsers fire after touchend.
let lastTouchTime = 0;
function wasRecentTouch() { return Date.now() - lastTouchTime < 500; }

canvas.addEventListener('mousedown', (e) => {
    if (wasRecentTouch()) return;
    cancelCtxMenuHold();
    hideCellContextMenu();
    hideCellHelp();
    if (e.button === 1) {
        e.preventDefault(); // Prevent middle-click autoscroll cursor
        return;             // Don't start drag tracking for middle click
    }
    if (e.button === 0) { leftDown = true;  pendingChord = false; }
    if (e.button === 2) {
        rightDown = true;
        pendingChord = false;
        // Holding right-click on a revealed cell (nothing to flag there) or
        // another player's flag (only its owner can remove it) opens the
        // context menu after LONG_PRESS_MS — a quick right-click stays a
        // no-op there, same as a quick tap doesn't flag on touch.
        const { x, y } = screenToCell(e.clientX, e.clientY);
        if (cellInBounds(x, y) && cellRightClickKind(y * state.width + x) !== null) {
            const clientX = e.clientX, clientY = e.clientY;
            ctxMenuHoldTimer = setTimeout(() => {
                ctxMenuHoldTimer = null;
                if (rightDown && !isDragging && !leftDown && !pendingChord) {
                    showCellContextMenu(x, y, clientX, clientY);
                }
            }, LONG_PRESS_MS);
        }
    }
    dragStart  = { x: e.clientX, y: e.clientY };
    panStart   = { x: pan.x,    y: pan.y    };
    isDragging = false;
});

canvas.addEventListener('mousemove', (e) => {
    if (!dragStart) return;
    const dx = e.clientX - dragStart.x;
    const dy = e.clientY - dragStart.y;
    if (Math.abs(dx) > 4 || Math.abs(dy) > 4) isDragging = true;
    if (isDragging) {
        cancelCtxMenuHold();
        pan.x = panStart.x + dx;
        pan.y = panStart.y + dy;
        render();
    }
});

canvas.addEventListener('dblclick', (e) => {
    if (wasRecentTouch()) return;
    if (isDragging) return;
    const { x, y } = screenToCell(e.clientX, e.clientY);
    if (!cellInBounds(x, y)) return;
    apiChord(x, y);
});

// ─── Flag hover tooltip ───────────────────────────────────────────────────────

let lastFlagTooltipIdx = null;

canvas.addEventListener('mousemove', (e) => {
    const { x, y } = screenToCell(e.clientX, e.clientY);
    if (!cellInBounds(x, y)) {
        if (hoverIdx !== null) { hoverIdx = null; render(); }
        hideFlagTooltip();
        return;
    }
    const idx   = y * state.width + x;

    // Track for cursor reporting
    lastCursorCell = { x, y };
    reportCursorMove(x, y);

    // Cell hover highlight
    if (hoverIdx !== idx) { hoverIdx = idx; render(); }

    const entry = state.flagged.get(idx);
    if (entry) {
        if (lastFlagTooltipIdx !== idx) {
            lastFlagTooltipIdx = idx;
            showFlagTooltip(entry.username, entry.color, state.detonatedFlags.has(idx), entry.placedAt ?? null);
        }
    } else {
        if (lastFlagTooltipIdx !== null) hideFlagTooltip();
    }
});

canvas.addEventListener('mouseleave', () => {
    // The canvas fills the whole viewport, so this fires when the cursor exits
    // the browser window. We'll never see the matching mouseup in that case, so
    // fully reset drag/button state here too — otherwise the next mousemove
    // (once the cursor re-enters) resumes panning from a stale drag origin,
    // producing a big jump, or leaves isDragging stuck true and silently eats
    // the next click (reveal/flag are gated on !isDragging).
    if (isDragging) scheduleSaveViewport();
    cancelCtxMenuHold();
    hoverIdx     = null;
    leftDown     = false;
    rightDown    = false;
    pendingChord = false;
    isDragging   = false;
    dragStart    = null;
    panStart     = null;
    render();
    hideFlagTooltip();
});

// Extra safety net: if the browser window loses focus mid-drag (e.g. the user
// alt-tabs away, or the button is released over an OS-level element outside
// the page), no DOM mouse event fires at all. Reset on blur so state can't
// get stuck.
window.addEventListener('blur', () => {
    if (isDragging) scheduleSaveViewport();
    cancelCtxMenuHold();
    leftDown     = false;
    rightDown    = false;
    pendingChord = false;
    isDragging   = false;
    dragStart    = null;
    panStart     = null;
});

function showFlagTooltip(username, color, isDetonated, placedAt) {
    document.getElementById('flag-tooltip-name').textContent = username;
    document.getElementById('flag-tooltip-dot').style.background = color;
    const labelEl = document.getElementById('flag-tooltip-label');
    const timeEl  = document.getElementById('flag-tooltip-time');
    labelEl.textContent = isDetonated ? '💥 Triggered by' : '🚩 Flagged by';
    if (placedAt) {
        const rtf  = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' });
        const secs = Math.round(placedAt - Date.now() / 1000);
        const abs  = Math.abs(secs);
        let rel;
        if      (abs < 60)    rel = rtf.format(secs, 'second');
        else if (abs < 3600)  rel = rtf.format(Math.round(secs / 60), 'minute');
        else if (abs < 86400) rel = rtf.format(Math.round(secs / 3600), 'hour');
        else                  rel = rtf.format(Math.round(secs / 86400), 'day');
        timeEl.textContent = ' ' + rel;
        timeEl.classList.remove('hidden');
    } else {
        timeEl.classList.add('hidden');
    }
    document.getElementById('flag-tooltip').classList.remove('hidden');
}

function hideFlagTooltip() {
    lastFlagTooltipIdx = null;
    document.getElementById('flag-tooltip').classList.add('hidden');
}

// ─── Cell context menu ─────────────────────────────────────────────────────
// A quick right-click can't do anything useful on a revealed cell (nothing to
// flag) or on another player's flag (only its owner can remove it), so
// holding the click instead opens this menu: copy a shareable link to these
// coords, look up who revealed/flagged the cell, or recenter the viewport
// here — plus a couple of tutorial popups.

let ctxMenuCell = null; // { x, y } of the cell the open menu refers to
let helpHighlightCell = null; // { x, y } outlined on the board while the help popover is open

/**
 * What a right-click on this cell should do: 'revealed' or 'foreign-flag'
 * open the hold-to-show context menu (nothing else applies), null means the
 * normal instant action still applies (flag an empty cell, or unflag your
 * own) so no menu/timer is involved at all.
 */
function cellRightClickKind(idx) {
    if (state.revealed.has(idx)) return 'revealed';
    const flag = state.flagged.get(idx);
    if (flag && flag.username !== state.myPlayerName) return 'foreign-flag';
    return null;
}

function cancelCtxMenuHold() {
    if (ctxMenuHoldTimer) { clearTimeout(ctxMenuHoldTimer); ctxMenuHoldTimer = null; }
}

function hideCellContextMenu() {
    ctxMenuCell = null;
    document.getElementById('cell-context-menu')?.classList.add('hidden');
}

function showCellContextMenu(x, y, clientX, clientY) {
    const menu = document.getElementById('cell-context-menu');
    if (!menu) return;
    hideCellHelp();
    ctxMenuCell = { x, y };

    const idx  = y * state.width + x;
    const kind = cellRightClickKind(idx);

    document.getElementById('ctx-coords').textContent = `(${x}, ${y})`;

    const username = kind === 'foreign-flag'
        ? (state.flagged.get(idx)?.username ?? null)
        : (revealedByUsername.get(idx) ?? null);
    const infoBtn = document.getElementById('ctx-player-info');
    infoBtn.dataset.username = username ?? '';
    infoBtn.classList.toggle('opacity-40', !username);

    document.getElementById('ctx-flag-wrong')?.classList.toggle('hidden', kind !== 'foreign-flag');

    // Reveal off-screen first so we can measure its size, then clamp the
    // real position into the viewport before it's actually shown.
    menu.style.left = '-9999px';
    menu.style.top  = '-9999px';
    menu.classList.remove('hidden');
    const left = Math.max(8, Math.min(clientX, window.innerWidth  - menu.offsetWidth  - 8));
    const top  = Math.max(8, Math.min(clientY, window.innerHeight - menu.offsetHeight - 8));
    menu.style.left = `${left}px`;
    menu.style.top  = `${top}px`;
}

// ── "Help me!" tutorial nudge ───────────────────────────────────────────────
// Explains what this specific revealed cell's number (or blank) means and
// what it implies about its neighbors, without ever naming a hidden cell as
// safe or mined — that's for the player to work out themselves.

/** The mine-adjacency count visible to the current player for a revealed
 * cell, honoring Fog of War (which hides the number on cells someone else
 * revealed). Shared with drawCell's own rendering of the same rule. */
function visibleCellCount(idx) {
    if (state.mutations.includes('fog_of_war') && revealedByPid.get(idx) !== state.myPlayerId) return 0;
    return state.revealed.get(idx);
}

/** All in-bounds neighbor [x, y] coordinates of a cell — 3 to 8 of them
 * depending on whether it's a corner, edge, or interior cell. */
function neighborCoords(x, y) {
    const coords = [];
    for (let dy = -1; dy <= 1; dy++) {
        for (let dx = -1; dx <= 1; dx++) {
            if (dx === 0 && dy === 0) continue;
            const nx = x + dx, ny = y + dy;
            if (nx >= 0 && nx < state.width && ny >= 0 && ny < state.height) coords.push([nx, ny]);
        }
    }
    return coords;
}

/** Counts a cell's neighbors by state, for the help nudge below. */
function neighborStats(x, y) {
    let flagged = 0, hiddenUnflagged = 0;
    for (const [nx, ny] of neighborCoords(x, y)) {
        const nIdx = ny * state.width + nx;
        if (state.flagged.has(nIdx)) flagged++;
        else if (!state.revealed.has(nIdx)) hiddenUnflagged++;
    }
    return { flagged, hiddenUnflagged };
}

/** A numbered cell's own unsolved "constraint": which of its neighbors are
 * still hidden-and-unflagged, and how many mines remain to be found among
 * them. Null if the cell isn't a usable clue (unrevealed, or its number is
 * hidden from this player by Fog of War). */
function cellConstraint(x, y) {
    const idx = y * state.width + x;
    if (state.mutations.includes('fog_of_war') && revealedByPid.get(idx) !== state.myPlayerId) return null;
    const count = state.revealed.get(idx);
    if (count === undefined) return null;
    const hidden = [];
    let flagged = 0;
    for (const [nx, ny] of neighborCoords(x, y)) {
        const nIdx = ny * state.width + nx;
        if (state.flagged.has(nIdx)) flagged++;
        else if (!state.revealed.has(nIdx)) hidden.push(nIdx);
    }
    return { hidden, remaining: count - flagged };
}

/**
 * Looks for the classic "subset" trick: a nearby number whose own hidden
 * neighbors are a subset (or superset) of this cell's, which pins down at
 * least one hidden cell around here as definitely safe or definitely a mine.
 * Only reports whether such a deduction exists — never which cell it points
 * to, since working that out is the point of the puzzle.
 */
function hasCrossReferenceDeduction(x, y) {
    const idx = y * state.width + x;
    const self = cellConstraint(x, y);
    if (!self || self.hidden.length === 0) return false;
    const selfSet = new Set(self.hidden);

    // Candidates: any other revealed number that shares a hidden neighbor with this cell.
    const candidates = new Set();
    for (const nIdx of self.hidden) {
        const nx = nIdx % state.width, ny = Math.floor(nIdx / state.width);
        for (const [cx, cy] of neighborCoords(nx, ny)) {
            const cIdx = cy * state.width + cx;
            if (cIdx !== idx && state.revealed.has(cIdx)) candidates.add(cIdx);
        }
    }

    for (const cIdx of candidates) {
        const cx = cIdx % state.width, cy = Math.floor(cIdx / state.width);
        const other = cellConstraint(cx, cy);
        if (!other || other.hidden.length === 0) continue;
        const otherSet = new Set(other.hidden);

        if (self.hidden.every(i => otherSet.has(i))) {
            const diffSize = other.hidden.length - self.hidden.length;
            const diffMines = other.remaining - self.remaining;
            if (diffSize > 0 && (diffMines === 0 || diffMines === diffSize)) return true;
        }
        if (other.hidden.every(i => selfSet.has(i))) {
            const diffSize = self.hidden.length - other.hidden.length;
            const diffMines = self.remaining - other.remaining;
            if (diffSize > 0 && (diffMines === 0 || diffMines === diffSize)) return true;
        }
    }
    return false;
}

function buildCellHelpText(x, y) {
    const idx = y * state.width + x;

    if (!state.revealed.has(idx)) {
        // The only flagged cells the menu opens for are other players' flags.
        const flagger = state.flagged.get(idx)?.username;
        const by = flagger ? `by ${flagger}` : 'by another player';
        return `This cell is flagged ${by}, meaning they believe it's a mine. You can't see what's actually underneath until the flag comes off or the cell gets revealed. If any of its neighbors are already revealed, compare their numbers against this flag to judge how confident it looks.`;
    }

    if (state.mutations.includes('fog_of_war') && revealedByPid.get(idx) !== state.myPlayerId) {
        return "Someone else revealed this cell, and Fog of War hides its number from you, you can only see numbers on cells you've personally opened.";
    }

    const count = state.revealed.get(idx) ?? 0;
    if (!count) {
        return "This cell has no number, which means none of its neighbors are mines, that's why they were all opened automatically along with it. Blank cells are always safe; the real puzzle starts where numbers begin to appear.";
    }

    const { flagged, hiddenUnflagged } = neighborStats(x, y);

    if (hiddenUnflagged === 0) {
        return `This cell shows ${count}, and every neighbor is already revealed or flagged. There's nothing left to work out here. Try a cell that still has hidden neighbors.`;
    }
    if (flagged === count) {
        return `This cell shows ${count}, and you've already flagged that many neighboring mines. That means every other hidden neighbor is guaranteed safe. Try chording here (both mouse buttons, or double-click) to open them all at once.`;
    }
    if (hiddenUnflagged === count - flagged) {
        return `This cell shows ${count}. You've flagged ${flagged} so far, and exactly ${hiddenUnflagged} hidden neighbor${hiddenUnflagged === 1 ? '' : 's'} remain, that means every one of them has to be a mine.`;
    }

    const base = `This cell shows ${count}, meaning that many of its neighbors are mines. ${flagged} ${flagged === 1 ? 'is' : 'are'} flagged so far, with ${hiddenUnflagged} neighbor${hiddenUnflagged === 1 ? '' : 's'} still hidden.`;
    if (hasCrossReferenceDeduction(x, y)) {
        return `${base} There does appear to be enough information near here to resolve at least part of it for certain. Compare this cell's hidden neighbors against the numbers around it and look for the overlap.`;
    }
    return `${base} Based on what's revealed so far, there isn't quite enough information here yet to be certain. You'll likely need to explore elsewhere (or make an educated guess) before this spot resolves further.`;
}

function hideCellHelp() {
    document.getElementById('cell-help-popover')?.classList.add('hidden');
    if (helpHighlightCell) {
        helpHighlightCell = null;
        render();
    }
}

/** A player can only remove their own flag, so a wrong flag someone else
 * placed would otherwise sit there forever, permanently blocking chording on
 * that cell. Explains the game's own safety net for that instead of actually
 * judging whether this particular flag looks right or wrong. */
function buildFlagWrongText() {
    return "If this flag turns out to be wrong (the cell isn't actually a mine), the game removes it automatically 10 minutes after it was placed, so a bad flag can't block chording here forever. A flag on an actual mine never expires.";
}

function showHelpPopover(x, y, text) {
    const popover = document.getElementById('cell-help-popover');
    if (!popover) return;
    hideCellContextMenu();

    document.getElementById('cell-help-text').textContent = text;

    helpHighlightCell = { x, y };
    render();

    const cellPx    = CELL * zoom;
    const cellLeft  = x * cellPx + pan.x;
    const cellTop   = y * cellPx + pan.y;
    const cellRight = cellLeft + cellPx;
    const cellMidY  = cellTop + cellPx / 2;
    const GAP = 14; // gap between the cell and the popover, so the cell stays visible

    // Reveal off-screen first so we can measure its size before positioning it.
    popover.style.left = '-9999px';
    popover.style.top  = '-9999px';
    popover.classList.remove('hidden');
    const w = popover.offsetWidth;
    const h = popover.offsetHeight;

    // Sit just to the right of the cell by default; flip to the left if that
    // would run off the edge of the screen.
    let left = cellRight + GAP;
    if (left + w + 8 > window.innerWidth) left = cellLeft - GAP - w;
    left = Math.max(8, Math.min(left, window.innerWidth - w - 8));

    const top = Math.max(8, Math.min(cellMidY - h / 2, window.innerHeight - h - 8));

    popover.style.left = `${left}px`;
    popover.style.top  = `${top}px`;
}

function showCellHelp(x, y) {
    showHelpPopover(x, y, buildCellHelpText(x, y));
}

function showFlagWrongHelp(x, y) {
    showHelpPopover(x, y, buildFlagWrongText());
}

function setupCellContextMenu() {
    const menu = document.getElementById('cell-context-menu');
    if (!menu) return;

    document.getElementById('ctx-copy-url')?.addEventListener('click', () => {
        if (!ctxMenuCell) return;
        const url = new URL(window.location.href);
        url.search = '';
        url.hash = '';
        url.searchParams.set('x', ctxMenuCell.x);
        url.searchParams.set('y', ctxMenuCell.y);
        navigator.clipboard.writeText(url.toString()).then(() => showToast('🔗 Link copied!'));
        hideCellContextMenu();
    });

    document.getElementById('ctx-player-info')?.addEventListener('click', (e) => {
        const username = e.currentTarget.dataset.username;
        if (username) window.location.href = `/player/${encodeURIComponent(username)}`;
        else showToast('No player info for this cell');
        hideCellContextMenu();
    });

    document.getElementById('ctx-center-here')?.addEventListener('click', () => {
        if (ctxMenuCell) gotoCell(ctxMenuCell.x, ctxMenuCell.y);
        hideCellContextMenu();
    });

    document.getElementById('ctx-help-me')?.addEventListener('click', (e) => {
        // Stop this click from also reaching the document-level "click
        // outside closes it" listener below, which would otherwise see the
        // popover we just opened as an outside click and immediately hide it.
        e.stopPropagation();
        if (!ctxMenuCell) return;
        showCellHelp(ctxMenuCell.x, ctxMenuCell.y);
    });

    document.getElementById('ctx-flag-wrong')?.addEventListener('click', (e) => {
        e.stopPropagation(); // see the ctx-help-me handler above
        if (!ctxMenuCell) return;
        showFlagWrongHelp(ctxMenuCell.x, ctxMenuCell.y);
    });

    document.getElementById('cell-help-close')?.addEventListener('click', hideCellHelp);

    document.addEventListener('click', (e) => {
        if (!menu.classList.contains('hidden') && !menu.contains(e.target)) hideCellContextMenu();
        const help = document.getElementById('cell-help-popover');
        if (help && !help.classList.contains('hidden') && !help.contains(e.target)) hideCellHelp();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { hideCellContextMenu(); hideCellHelp(); }
    });
    window.addEventListener('blur', () => { hideCellContextMenu(); hideCellHelp(); });
    window.addEventListener('resize', () => { hideCellContextMenu(); hideCellHelp(); });
    canvas.addEventListener('wheel', () => { hideCellContextMenu(); hideCellHelp(); }, { passive: true });
}

canvas.addEventListener('mouseup', (e) => {
    if (wasRecentTouch()) return;

    // ── Middle click → chord ──────────────────────────────────────────────
    if (e.button === 1) {
        if (!isDragging) {
            const { x, y } = screenToCell(e.clientX, e.clientY);
            if (cellInBounds(x, y)) apiChord(x, y);
        }
        isDragging = false;
        dragStart  = null;
        panStart   = null;
        return;
    }

    // ── Right button released — action already handled in contextmenu, or
    // (for a held right-click on a revealed cell) by the hold timer above ──
    if (e.button === 2) {
        cancelCtxMenuHold();
        rightDown  = false;
        isDragging = false;
        dragStart  = null;
        panStart   = null;
        return;
    }

    // ── Left button released ──────────────────────────────────────────────
    if (!isDragging) {
        const { x, y } = screenToCell(e.clientX, e.clientY);
        if (cellInBounds(x, y)) {
            if (rightDown && !pendingChord) {
                // Left released while right is still held → chord
                apiChord(x, y);
                pendingChord = true;
            } else if (!pendingChord) {
                apiReveal(x, y);
            }
        }
    } else {
        scheduleSaveViewport();
    }
    leftDown   = false;
    pendingChord = false;
    isDragging = false;
    dragStart  = null;
    panStart   = null;
});

canvas.addEventListener('contextmenu', (e) => {
    e.preventDefault();
    if (wasRecentTouch()) return;
    if (!isDragging) {
        const { x, y } = screenToCell(e.clientX, e.clientY);
        if (cellInBounds(x, y)) {
            if (leftDown && !pendingChord) {
                // Right clicked while left is held → chord
                cancelCtxMenuHold();
                apiChord(x, y);
                pendingChord = true;
            } else if (!pendingChord && cellRightClickKind(y * state.width + x) === null) {
                apiFlag(x, y);
            }
            // Revealed cells and other players' flags: opening the context
            // menu is handled by the mousedown hold-timer (see canvas
            // 'mousedown' above), which only fires after LONG_PRESS_MS, so a
            // quick right-click on either stays a no-op here.
        }
    }
    // rightDown reset happens in the button-2 mouseup branch
});

canvas.addEventListener('wheel', (e) => {
    e.preventDefault();
    const step    = 1 + zoomStepPct / 100;
    const factor  = e.deltaY < 0 ? step : 1 / step;
    const newZoom = Math.min(ZOOM_MAX, Math.max(getMinZoom(), zoom * factor));
    pan.x = e.clientX - (e.clientX - pan.x) * (newZoom / zoom);
    pan.y = e.clientY - (e.clientY - pan.y) * (newZoom / zoom);
    zoom  = newZoom;
    render();
    scheduleSaveViewport();
}, { passive: false });

// ─── Touch input ─────────────────────────────────────────────────────────────
let lastTouchDist = null;
let longPressTimer = null;
let wasMultiTouch  = false;         // true if ≥2 fingers were down this gesture
const LONG_PRESS_MS   = 300;
const DOUBLE_TAP_MS   = 300;        // max ms between taps to count as a double-tap
let lastTapInfo = null;             // {time, x, y} of most recent single tap

function cancelLongPress() {
    if (longPressTimer) { clearTimeout(longPressTimer); longPressTimer = null; }
}

function setFlagMode(active) {
    state.isFlagMode = active;
    const btn = document.getElementById('btn-flag-mode');
    if (!btn) return;
    btn.setAttribute('aria-pressed', String(active));
    if (active) {
        btn.classList.add('border-red-400', 'bg-red-900/60');
        btn.classList.remove('border-transparent', 'bg-slate-700/80');
    } else {
        btn.classList.remove('border-red-400', 'bg-red-900/60');
        btn.classList.add('border-transparent', 'bg-slate-700/80');
    }
}

canvas.addEventListener('touchstart', (e) => {
    lastTouchTime = Date.now();
    cancelLongPress();
    if (e.touches.length >= 2) {
        // Two or more fingers → pinch; cancel any single-finger tracking
        wasMultiTouch = true;
        lastTapInfo   = null;
        const [t1, t2] = e.touches;
        lastTouchDist  = Math.hypot(t2.clientX - t1.clientX, t2.clientY - t1.clientY);
        dragStart = panStart = null;
        isDragging = false;
    } else if (!wasMultiTouch) {
        // Single finger, not transitioning down from a pinch
        const t0 = e.touches[0];
        dragStart  = { x: t0.clientX, y: t0.clientY };
        panStart   = { x: pan.x, y: pan.y };
        isDragging = false;
        // Long-press → flag (only when not already in tap-to-flag mode)
        if (!state.isFlagMode) {
            const { x, y } = screenToCell(t0.clientX, t0.clientY);
            if (cellInBounds(x, y)) {
                longPressTimer = setTimeout(() => {
                    longPressTimer = null;
                    if (!isDragging) {
                        apiFlag(x, y);
                        if (navigator.vibrate) navigator.vibrate(50);
                    }
                }, LONG_PRESS_MS);
            }
        }
    }
}, { passive: true });

canvas.addEventListener('touchmove', (e) => {
    e.preventDefault();
    if (e.touches.length >= 2) {
        // Pinch-to-zoom + pan around the midpoint
        const [t1, t2] = e.touches;
        const dist  = Math.hypot(t2.clientX - t1.clientX, t2.clientY - t1.clientY);
        const midX  = (t1.clientX + t2.clientX) / 2;
        const midY  = (t1.clientY + t2.clientY) / 2;
        if (lastTouchDist) {
            const factor  = dist / lastTouchDist;
            const newZoom = Math.min(ZOOM_MAX, Math.max(getMinZoom(), zoom * factor));
            pan.x = midX - (midX - pan.x) * (newZoom / zoom);
            pan.y = midY - (midY - pan.y) * (newZoom / zoom);
            zoom  = newZoom;
        }
        lastTouchDist = dist;
        render();
    } else if (e.touches.length === 1 && dragStart) {
        const dx = e.touches[0].clientX - dragStart.x;
        const dy = e.touches[0].clientY - dragStart.y;
        if (Math.abs(dx) > 4 || Math.abs(dy) > 4) {
            isDragging = true;
            lastTapInfo = null;
            cancelLongPress();
        }
        if (isDragging) {
            pan.x = panStart.x + dx;
            pan.y = panStart.y + dy;
            render();
        }
    }
}, { passive: false });

canvas.addEventListener('touchend', (e) => {
    if (e.touches.length === 1) {
        // One finger still down after a pinch — reset drag origin so panning continues smoothly
        lastTouchDist = null;
        isDragging    = false;
        const t = e.touches[0];
        dragStart = { x: t.clientX, y: t.clientY };
        panStart  = { x: pan.x,     y: pan.y     };
        return;
    }

    // All fingers lifted
    cancelLongPress();

    if (!isDragging && !wasMultiTouch) {
        const t        = e.changedTouches[0];
        const { x, y } = screenToCell(t.clientX, t.clientY);
        if (cellInBounds(x, y)) {
            const now     = Date.now();
            const isDoubleTap = lastTapInfo
                && (now - lastTapInfo.time) < DOUBLE_TAP_MS
                && lastTapInfo.x === x && lastTapInfo.y === y;

            if (isDoubleTap) {
                // Double-tap → chord (regardless of flag mode)
                lastTapInfo = null;
                apiChord(x, y);
            } else {
                lastTapInfo = { time: now, x, y };
                if (state.isFlagMode) {
                    apiFlag(x, y);
                    if (navigator.vibrate) navigator.vibrate(30);
                } else {
                    apiReveal(x, y);
                }
            }
        }
    } else {
        scheduleSaveViewport();
    }

    wasMultiTouch = false;
    lastTouchDist = null;
    isDragging    = false;
    dragStart     = null;
    panStart      = null;
});

// ─── Buttons ─────────────────────────────────────────────────────────────────

    document.getElementById('mm-goto-form')?.addEventListener('submit', () => {
        const cx = parseInt(document.getElementById('mm-goto-x').value, 10);
        const cy = parseInt(document.getElementById('mm-goto-y').value, 10);
        if (!isNaN(cx) && !isNaN(cy)) gotoCell(cx, cy);
    });
// overlay-reset removed (win now uses win-banner; overlay reserved for future use)

// ─── Resize ──────────────────────────────────────────────────────────────────

function resize() {
    canvas.width  = window.innerWidth;
    canvas.height = window.innerHeight;
    zoom = Math.max(zoom, getMinZoom());
    render();
}

window.addEventListener('resize', resize);

// ─── Mobile setup ────────────────────────────────────────────────────────────

function setupMobile() {
    const isTouch = window.matchMedia('(pointer: coarse)').matches || 'ontouchstart' in window;
    if (!isTouch) return;

    // Show the flag-mode toggle button
    const flagBtn = document.getElementById('btn-flag-mode');
    if (flagBtn) {
        flagBtn.classList.remove('hidden');
        flagBtn.addEventListener('click', () => setFlagMode(!state.isFlagMode));
    }

    // Swap tip bar to touch-friendly copy
    const tipBar = document.getElementById('tip-bar');
    if (tipBar) {
        tipBar.textContent = 'Tap: reveal · Long-press: flag · Drag: pan · Pinch: zoom';
    }
}

// ─── Create Private Room ─────────────────────────────────────────────────────

// ─── Room owner controls ────────────────────────────────────────────────────
// Only wired up when the current player owns this private room
// (the modal itself is only rendered server-side in that case).

// Reflects current room state onto the owner-controls modal. Safe to call
// even when the modal isn't in the DOM (non-owners) — every lookup no-ops.
function syncRoomOwnerPanel() {
    const chordBtn = document.getElementById('btn-room-chording-toggle');
    if (chordBtn) {
        chordBtn.textContent = state.chordingEnabled ? 'Enabled' : 'Disabled';
        chordBtn.classList.toggle('bg-emerald-700', state.chordingEnabled);
        chordBtn.classList.toggle('hover:bg-emerald-600', state.chordingEnabled);
        chordBtn.classList.toggle('text-white', state.chordingEnabled);
        chordBtn.classList.toggle('bg-slate-600', !state.chordingEnabled);
        chordBtn.classList.toggle('hover:bg-slate-500', !state.chordingEnabled);
        chordBtn.classList.toggle('text-slate-200', !state.chordingEnabled);
    }
    const nameInput = document.getElementById('room-owner-name');
    if (nameInput && document.activeElement !== nameInput) {
        nameInput.value = state.roomName ?? '';
    }
}

function setupRoomOwner() {
    if (!window.IS_ROOM_OWNER) return;

    const modal          = document.getElementById('room-owner-modal');
    const btnOpen        = document.getElementById('btn-room-owner');
    const btnClose       = document.getElementById('btn-room-owner-close');
    const copyBtn        = document.getElementById('room-owner-copy-btn');
    const urlInput       = document.getElementById('room-owner-url');
    const endBtn         = document.getElementById('btn-room-end');
    const deleteBtn      = document.getElementById('btn-room-delete');
    const nameInput      = document.getElementById('room-owner-name');
    const nameSaveBtn    = document.getElementById('room-owner-name-save');
    const chordToggleBtn = document.getElementById('btn-room-chording-toggle');
    const regenerateBtn  = document.getElementById('btn-room-regenerate');
    if (!modal || !btnOpen) return;

    const open  = () => { modal.classList.remove('hidden'); syncRoomOwnerPanel(); };
    const close = () => modal.classList.add('hidden');

    btnOpen.addEventListener('click', open);
    btnClose?.addEventListener('click', close);
    modal.addEventListener('click', (e) => { if (e.target === modal) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });

    copyBtn?.addEventListener('click', () => {
        navigator.clipboard.writeText(urlInput.value).then(() => {
            const orig = copyBtn.textContent;
            copyBtn.textContent = 'Copied!';
            setTimeout(() => { copyBtn.textContent = orig; }, 2000);
        });
    });

    nameSaveBtn?.addEventListener('click', async () => {
        nameSaveBtn.disabled = true;
        const data = await apiPost(`${API_PREFIX}/rename`, { name: nameInput.value.trim() });
        nameSaveBtn.disabled = false;
        if (!data.ok) {
            showToast('⚠️ Failed to rename the room — please try again.');
            return;
        }
        state.roomName = data.name ?? null;
        const badge = document.getElementById('hud-room-name');
        if (badge) badge.textContent = state.roomName ? ` ${state.roomName}` : ' Private Room';
        showToast('✅ Room name saved.');
    });

    chordToggleBtn?.addEventListener('click', async () => {
        chordToggleBtn.disabled = true;
        const data = await apiPost(`${API_PREFIX}/toggle-chording`);
        chordToggleBtn.disabled = false;
        if (!data.ok) {
            showToast('⚠️ Failed to update chording — please try again.');
            return;
        }
        state.chordingEnabled = data.enabled;
        syncRoomOwnerPanel();
    });

    regenerateBtn?.addEventListener('click', async () => {
        if (!confirm("Regenerate this board? Fresh mines will be shuffled in and everyone's score for this room resets to 0.")) return;
        regenerateBtn.disabled = true;
        const data = await apiPost(`${API_PREFIX}/regenerate`);
        regenerateBtn.disabled = false;
        if (!data.ok) {
            showToast('⚠️ Failed to regenerate the board — please try again.');
            return;
        }
        close();
    });

    endBtn?.addEventListener('click', async () => {
        if (isGameOver()) return;
        if (!confirm('End this game early? No one will be able to reveal cells after that.')) return;
        endBtn.disabled = true;
        const data = await apiPost(`${API_PREFIX}/end`);
        endBtn.disabled = false;
        if (!data.ok) {
            showToast('⚠️ Failed to end the game — please try again.');
            return;
        }
        state.status = 'ended';
        updateHUD();
        close();
    });

    deleteBtn?.addEventListener('click', async () => {
        if (!confirm('Delete this room permanently? This cannot be undone.')) return;
        deleteBtn.disabled = true;
        const data = await apiPost(`${API_PREFIX}/delete`);
        if (!data.ok) {
            deleteBtn.disabled = false;
            showToast('⚠️ Failed to delete the room — please try again.');
            return;
        }
        window.location.href = '/';
    });
}

function setupCreateRoom() {
    const overlay        = document.getElementById('create-room-overlay');
    if (!overlay) return; // Not present on room pages

    const btn            = document.getElementById('btn-create-room');
    const cancelBtn      = document.getElementById('room-cancel-btn');
    const createBtn      = document.getElementById('room-create-btn');
    const closeBtn       = document.getElementById('room-close-btn');
    const copyBtn        = document.getElementById('room-copy-btn');
    const errorEl        = document.getElementById('room-create-error');
    const formEl         = document.getElementById('create-room-form');
    const resultEl       = document.getElementById('create-room-result');
    const urlInput       = document.getElementById('room-invite-url');
    const openLink       = document.getElementById('room-open-link');
    const roomListSec    = document.getElementById('room-list-section');
    const roomList       = document.getElementById('room-list');
    const roomListEmpty  = document.getElementById('room-list-empty');
    const roomNewBtn     = document.getElementById('room-new-btn');
    const roomFormFields = document.getElementById('room-form-fields');

    async function loadMyRooms() {
        if (!roomList) return;
        try {
            const res  = await fetch('/room/my-rooms', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await res.json();
            if (!data.ok) {
                roomListSec?.classList.add('hidden');
                return;
            }

            if (!data.rooms.length) {
                roomList.innerHTML = '';
                roomListEmpty?.classList.remove('hidden');
                roomListEmpty?.classList.add('flex');
                roomListSec?.classList.remove('hidden');
                return;
            }

            roomListEmpty?.classList.add('hidden');
            roomListEmpty?.classList.remove('flex');
            roomList.innerHTML = data.rooms.map(r => {
                const dims  = `${r.width}×${r.height} · ${r.mine_count} mines`;
                const label = r.name ? `${escapeHtml(r.name)} · ${dims}` : dims;
                const badge = r.status === 'active'
                    ? '<span class="text-emerald-400">active</span>'
                    : `<span class="text-slate-500">${r.status}</span>`;
                return `<div class="flex items-center justify-between gap-2 text-sm">
                    <span class="truncate text-slate-300">${label} ${badge}</span>
                    <span class="flex gap-1 shrink-0">
                        <a href="${r.url}" class="px-2 py-0.5 rounded bg-slate-700 hover:bg-slate-600 text-xs text-slate-200">Join</a>
                        <button data-copy-url="${r.url}" class="px-2 py-0.5 rounded bg-slate-700 hover:bg-slate-600 text-xs text-slate-200">Copy</button>
                    </span>
                </div>`;
            }).join('');
            roomListSec?.classList.remove('hidden');
        } catch {
            roomListSec?.classList.add('hidden');
        }
    }

    // Event delegation for copy buttons in the room list
    roomList?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-copy-url]');
        if (!btn) return;
        const url = btn.dataset.copyUrl;
        navigator.clipboard.writeText(url).then(() => {
            const orig = btn.textContent;
            btn.textContent = 'Copied!';
            setTimeout(() => { btn.textContent = orig; }, 2000);
        });
    });

    function collapseNewRoom() {
        roomFormFields?.classList.add('hidden');
        roomNewBtn?.classList.remove('hidden');
        errorEl.classList.add('hidden');
        errorEl.textContent = '';
        createBtn.disabled = false;
        createBtn.textContent = 'Create Room';
    }
    function openModal() {
        formEl.classList.remove('hidden');
        resultEl.classList.add('hidden');
        collapseNewRoom();
        overlay.classList.remove('hidden');
        loadMyRooms();
    }
    function closeModal() { overlay.classList.add('hidden'); }

    roomNewBtn?.addEventListener('click', () => {
        roomNewBtn.classList.add('hidden');
        roomFormFields?.classList.remove('hidden');
    });

    btn?.addEventListener('click', openModal);
    cancelBtn?.addEventListener('click', collapseNewRoom);
    closeBtn?.addEventListener('click', closeModal);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) closeModal(); });

    createBtn?.addEventListener('click', async () => {
        const width  = parseInt(document.getElementById('room-width').value, 10);
        const height = parseInt(document.getElementById('room-height').value, 10);
        const mines  = parseFloat(document.getElementById('room-mines').value);

        if (!width || !height || !mines
            || width  < 10 || width  > 500
            || height < 10 || height > 500
            || mines  < 1  || mines  > 90) {
            errorEl.textContent = 'Invalid settings. Width/height: 10–500, Mine %: 1–90.';
            errorEl.classList.remove('hidden');
            return;
        }

        createBtn.disabled    = true;
        createBtn.textContent = 'Creating…';
        errorEl.classList.add('hidden');

        const data = await apiPost('/room', { width, height, mine_pct: mines });
        createBtn.disabled    = false;
        createBtn.textContent = 'Create Room';

        if (!data.ok) {
            errorEl.textContent = data.reason === 'no_session'
                ? 'You must be logged in to create a private room.'
                : data.reason === 'private_rooms_disabled'
                    ? 'Private rooms are currently disabled by the admin.'
                    : 'Failed to create room — please try again.';
            errorEl.classList.remove('hidden');
            return;
        }

        urlInput.value = data.url;
        openLink.href  = data.url;
        formEl.classList.add('hidden');
        resultEl.classList.remove('hidden');
        // Refresh the room list so the new room appears next time the form step is shown
        loadMyRooms();
    });

    copyBtn?.addEventListener('click', () => {
        navigator.clipboard.writeText(urlInput.value).then(() => {
            copyBtn.textContent = 'Copied!';
            setTimeout(() => { copyBtn.textContent = 'Copy'; }, 2000);
        });
    });
}

// ─── Boot ────────────────────────────────────────────────────────────────────

resize();
setupEcho();
setupConnectionMonitor();
setupIdleMonitor();
setupOnboarding();
setupSettingsModal();
setupAnnouncementModal();
initAnnouncement();
initAchievementUnlock();
setupIconThemePicker();
setupZoomStepSlider();
setupColorModal();
setupPasswordModal();
setupPlayersModal();
document.getElementById('btn-mutations-modal-close')?.addEventListener('click', hideMutationsModal);
document.getElementById('hud-mutations')?.addEventListener('click', () => showMutationsModal(null));
setupHeatmap();
setupHelp();
setupAbout();
setupMoreMenu();
setupMobile();
setupScorePanel();
setupCreateRoom();
setupRoomOwner();
loadMinimapSetting();
loadCursorsSetting();
loadEdgePulsesSetting();
loadPerformanceModeSetting();
loadIconThemeSetting();
loadZoomStepSetting();
setupCellContextMenu();
loadState();

// Win summary dismiss on backdrop click
document.getElementById('win-summary').addEventListener('click', (e) => {
    if (e.target === document.getElementById('win-summary') || !document.getElementById('win-summary-card').contains(e.target)) {
        hideWinSummary();
    }
});
