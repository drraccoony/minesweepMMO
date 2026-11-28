// Unattended digital-signage view of the live public board. Polls the
// existing public /game/state endpoint (no session, no writes) and redraws.
// Starts zoomed in on the densest revealed area and slowly drifts across the
// board, bouncing at the edges — a screensaver-style pan, not user-driven.

const POLL_MS = 5000;
const TARGET_CELL_PX = 46;          // legible-from-a-distance cell size
const FADE_MS = 700;                 // crossfade duration between board updates

// ?speed=<cells/sec> overrides the drift pace, e.g. /signage?speed=1.2
// (0 disables panning entirely). Falls back to the default and ignores
// garbage input rather than letting a bad query param break the page.
const DEFAULT_PAN_SPEED = 0.5;
const MAX_PAN_SPEED = 5;
function readPanSpeed() {
    const raw = new URLSearchParams(window.location.search).get('speed');
    const parsed = parseFloat(raw);
    if (!Number.isFinite(parsed) || parsed < 0) return DEFAULT_PAN_SPEED;
    return Math.min(MAX_PAN_SPEED, parsed);
}
const PAN_SPEED_CELLS_PER_SEC = readPanSpeed();

// ?followaction=<seconds> periodically fades to black, jumps the camera to
// wherever a player is currently active (or a random completed area if no
// one is), then fades back in. Omit the param (or pass 0) to disable it.
function readFollowIntervalSec() {
    const raw = new URLSearchParams(window.location.search).get('followaction');
    if (raw === null) return 0;
    const parsed = parseFloat(raw);
    if (!Number.isFinite(parsed) || parsed <= 0) return 0;
    return parsed;
}
const FOLLOW_INTERVAL_SEC = readFollowIntervalSec();

// ?fadespeed=<seconds> overrides how long the fade-to-black/fade-in each take
// (each leg, not the round trip), e.g. /signage?fadespeed=0.3 for a snappy cut
// or ?fadespeed=2 for a slow dissolve. Falls back to the default and ignores
// garbage input rather than letting a bad query param break the page.
const DEFAULT_FADE_TRANSITION_SEC = 0.7;
const MAX_FADE_TRANSITION_SEC = 5;
function readFadeSpeedSec() {
    const raw = new URLSearchParams(window.location.search).get('fadespeed');
    const parsed = parseFloat(raw);
    if (!Number.isFinite(parsed) || parsed <= 0) return DEFAULT_FADE_TRANSITION_SEC;
    return Math.min(MAX_FADE_TRANSITION_SEC, parsed);
}
const FADE_TRANSITION_SEC = readFadeSpeedSec();
const FADE_TRANSITION_MS = FADE_TRANSITION_SEC * 1000;

const CELL = 32;
const canvas = document.getElementById('signage-canvas');
const ctx = canvas.getContext('2d');
const statusEl = document.getElementById('signage-status');
const leaderboardEl = document.getElementById('signage-leaderboard');
const positionEl = document.getElementById('signage-position');
const playerCountEl = document.getElementById('signage-player-count');
const completionBarEl = document.getElementById('signage-completion-bar');
const completionPctEl = document.getElementById('signage-completion-pct');
const fadeEl = document.getElementById('signage-fade');
if (fadeEl) fadeEl.style.transitionDuration = `${FADE_TRANSITION_SEC}s`;

const EMPTY_SET = new Set();

let board = { width: 0, height: 0, revealed: new Map(), flagged: new Map() };
// Snapshot of the board just before the most recent update, and the set of
// cell indices that changed since then — both kept only for the crossfade
// window, and null/empty once the fade finishes or on a fresh board.
let prevBoard = null;
let changedCells = EMPTY_SET;
let fadeStart = 0;
let pan = { x: 0, y: 0 };
let zoom = 1;
let haveData = false;
let initialized = false;

// Rough player cursor positions, from /game/players — refreshed on the same
// interval as the leaderboard, not on every animation frame.
let cursors = [];

// World-space velocity in px/sec; direction is arbitrary (non-axis-aligned
// reads as a more natural drift than a straight horizontal/vertical sweep).
let vel = { x: 0, y: 0 };

// Matches PALETTE_MODERN in game/theme.js — the default board theme.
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

/** Pan bounds that keep the board covering the full canvas (no letterboxing). */
function panBounds() {
    const cellPx = CELL * zoom;
    const boardPxW = board.width * cellPx;
    const boardPxH = board.height * cellPx;
    return {
        minX: Math.min(0, canvas.width - boardPxW),
        maxX: Math.max(0, canvas.width - boardPxW),
        minY: Math.min(0, canvas.height - boardPxH),
        maxY: Math.max(0, canvas.height - boardPxH),
    };
}

function clampPanToBounds() {
    const b = panBounds();
    pan.x = Math.min(b.maxX, Math.max(b.minX, pan.x));
    pan.y = Math.min(b.maxY, Math.max(b.minY, pan.y));
}

/** Zoom in enough to read the board, but never so far out it stops covering the screen. */
function computeZoom() {
    if (!board.width || !board.height) return 1;
    const targetZoom = TARGET_CELL_PX / CELL;
    const coverZoom = Math.max(canvas.width / (board.width * CELL), canvas.height / (board.height * CELL));
    return Math.max(targetZoom, coverZoom);
}

/**
 * Finds a "completed" cluster of revealed cells — i.e. a part of the board
 * that's been worked on — by bucketing into coarse tiles and picking
 * randomly among the busiest ones. Randomized (rather than always the single
 * busiest bucket) so a page reload doesn't keep landing on the same spot.
 * Falls back to the board centre on a fresh/empty board.
 */
function findHotspot() {
    if (board.revealed.size === 0) {
        return { x: board.width / 2, y: board.height / 2 };
    }

    const bucketSize = 20;
    const bucketsX = Math.max(1, Math.ceil(board.width / bucketSize));
    const counts = new Map();
    for (const idx of board.revealed.keys()) {
        const cx = idx % board.width;
        const cy = Math.floor(idx / board.width);
        const key = Math.floor(cy / bucketSize) * bucketsX + Math.floor(cx / bucketSize);
        counts.set(key, (counts.get(key) ?? 0) + 1);
    }

    const entries = [...counts.entries()].sort((a, b) => b[1] - a[1]);
    const busiest = entries[0][1];
    // "Completed" = within 40% of the busiest bucket's density.
    const candidates = entries.filter(([, count]) => count >= busiest * 0.4);
    const [key] = candidates[Math.floor(Math.random() * candidates.length)];

    const bx = key % bucketsX;
    const by = Math.floor(key / bucketsX);

    return {
        x: Math.min(board.width, (bx + 0.5) * bucketSize),
        y: Math.min(board.height, (by + 0.5) * bucketSize),
    };
}

/** Updates the "Previewing at X, Y" label with the cell currently at the viewport centre. */
let lastShownX = null, lastShownY = null;
function updatePositionLabel() {
    if (!positionEl || !haveData) return;
    const cellPx = CELL * zoom;
    const cx = Math.floor((canvas.width / 2 - pan.x) / cellPx);
    const cy = Math.floor((canvas.height / 2 - pan.y) / cellPx);
    if (cx === lastShownX && cy === lastShownY) return;
    lastShownX = cx;
    lastShownY = cy;
    positionEl.textContent = `Previewing at X ${cx}, Y ${cy}`;
}

function centerOn(cellX, cellY) {
    const cellPx = CELL * zoom;
    pan.x = canvas.width / 2 - cellX * cellPx;
    pan.y = canvas.height / 2 - cellY * cellPx;
    clampPanToBounds();
}

function startDrift() {
    const angle = Math.random() * Math.PI * 2; // random heading each load
    const speedPx = PAN_SPEED_CELLS_PER_SEC * CELL * zoom;
    vel.x = Math.cos(angle) * speedPx;
    vel.y = Math.sin(angle) * speedPx;
}

/** A currently-active player's cursor, if any; otherwise a random completed area (same as the initial-load hotspot). */
function pickFollowTarget() {
    if (cursors.length > 0) {
        const p = cursors[Math.floor(Math.random() * cursors.length)];
        return { x: p.x, y: p.y };
    }
    return findHotspot();
}

let followTransitioning = false;

/** Fades to black, jumps the camera to the given cell, then fades back in. */
function followTo(cellX, cellY) {
    if (followTransitioning) return;

    if (!fadeEl) {
        centerOn(cellX, cellY);
        startDrift();
        return;
    }

    followTransitioning = true;
    fadeEl.style.opacity = '1';
    setTimeout(() => {
        centerOn(cellX, cellY);
        startDrift();
        // Force the jump to paint while still fully black, then start the fade-in.
        requestAnimationFrame(() => {
            render();
            fadeEl.style.opacity = '0';
            setTimeout(() => { followTransitioning = false; }, FADE_TRANSITION_MS);
        });
    }, FADE_TRANSITION_MS);
}

function resizeCanvas() {
    canvas.width = window.innerWidth;
    canvas.height = window.innerHeight;
    if (haveData) {
        zoom = computeZoom();
        clampPanToBounds();
    }
    render();
    updatePositionLabel();
}

/** Draws a single cell's content (background, border, icon/number) at its screen position. */
function drawCellAt(boardState, cx, cy, cellPx) {
    const idx = cy * boardState.width + cx;
    const sx = cx * cellPx + pan.x;
    const sy = cy * cellPx + pan.y;
    const flag = boardState.flagged.get(idx);
    const isRevealed = boardState.revealed.has(idx);

    if (flag?.detonated) ctx.fillStyle = C.detonated;
    else if (isRevealed)  ctx.fillStyle = C.revealed;
    else if (flag)        ctx.fillStyle = flag.color || C.flagBg;
    else                   ctx.fillStyle = C.unrevealed;

    ctx.fillRect(sx, sy, cellPx, cellPx);

    ctx.strokeStyle = isRevealed ? C.revBorder : C.unrevBorder;
    ctx.lineWidth = Math.max(0.5, cellPx * 0.03);
    ctx.strokeRect(sx + 0.5, sy + 0.5, cellPx - 1, cellPx - 1);

    const midX = sx + cellPx / 2;
    const midY = sy + cellPx / 2;

    if (flag?.detonated) {
        ctx.font = `${Math.round(cellPx * 0.6)}px sans-serif`;
        ctx.fillText('💥', midX, midY);
    } else if (flag) {
        ctx.font = `${Math.round(cellPx * 0.6)}px sans-serif`;
        ctx.fillText('🚩', midX, midY);
    } else if (isRevealed) {
        const count = boardState.revealed.get(idx);
        if (count > 0) {
            ctx.fillStyle = C.numbers[count] ?? C.numbers[8];
            ctx.font = `bold ${Math.round(cellPx * 0.62)}px monospace`;
            ctx.fillText(String(count), midX, midY);
        }
    }
}

/**
 * Cells whose revealed/flagged state differs between two board snapshots —
 * i.e. what actually changed on the last poll. Used to scope the crossfade
 * to just the handful of cells that updated, not the whole viewport.
 */
function diffChangedCells(oldBoard, newBoard) {
    const changed = new Set();

    for (const idx of newBoard.revealed.keys()) {
        if (!oldBoard.revealed.has(idx)) changed.add(idx);
    }
    for (const [idx, flag] of newBoard.flagged) {
        const prev = oldBoard.flagged.get(idx);
        if (!prev || prev.color !== flag.color || prev.detonated !== flag.detonated) changed.add(idx);
    }
    for (const idx of oldBoard.flagged.keys()) {
        if (!newBoard.flagged.has(idx)) changed.add(idx);
    }

    return changed;
}

function render(now = performance.now()) {
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = C.bg;
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    if (!haveData) return;

    const cellPx = CELL * zoom;
    const x0 = Math.max(0, Math.floor(-pan.x / cellPx));
    const y0 = Math.max(0, Math.floor(-pan.y / cellPx));
    const x1 = Math.min(board.width - 1, Math.ceil((canvas.width - pan.x) / cellPx));
    const y1 = Math.min(board.height - 1, Math.ceil((canvas.height - pan.y) / cellPx));

    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';

    // Base layer: the current state, always fully opaque — nothing here ever
    // dims, so unrelated/unchanged cells never visibly pulse.
    for (let cy = y0; cy <= y1; cy++) {
        for (let cx = x0; cx <= x1; cx++) {
            drawCellAt(board, cx, cy, cellPx);
        }
    }

    // Overlay only the cells that actually changed, fading their old
    // appearance out to reveal the new one already drawn beneath them.
    const t = prevBoard ? Math.min(1, (now - fadeStart) / FADE_MS) : 1;
    if (t < 1) {
        ctx.globalAlpha = 1 - t;
        for (const idx of changedCells) {
            const cx = idx % prevBoard.width;
            const cy = Math.floor(idx / prevBoard.width);
            if (cx < x0 || cx > x1 || cy < y0 || cy > y1) continue;
            drawCellAt(prevBoard, cx, cy, cellPx);
        }
        ctx.globalAlpha = 1;
    } else if (prevBoard) {
        prevBoard = null; // fade finished — stop paying for the overlay pass
        changedCells = EMPTY_SET;
    }

    drawCursors(cellPx, x0, x1, y0, y1);
}

/** Rough cursor markers for active players currently within the visible viewport. */
function drawCursors(cellPx, x0, x1, y0, y1) {
    for (const p of cursors) {
        if (p.x < x0 || p.x > x1 || p.y < y0 || p.y > y1) continue;

        const sx = p.x * cellPx + pan.x + cellPx / 2;
        const sy = p.y * cellPx + pan.y + cellPx / 2;
        const r = Math.max(5, cellPx * 0.16);

        ctx.beginPath();
        ctx.fillStyle = p.color || '#94a3b8';
        ctx.arc(sx, sy, r, 0, Math.PI * 2);
        ctx.fill();
        ctx.lineWidth = 2;
        ctx.strokeStyle = 'rgba(15,23,42,0.85)';
        ctx.stroke();

        ctx.font = '600 12px sans-serif';
        const labelW = ctx.measureText(p.username).width;
        const boxW = labelW + 10;
        const boxH = 18;
        const boxX = sx - boxW / 2;
        const boxY = sy - r - boxH - 4;

        ctx.fillStyle = 'rgba(15,23,42,0.85)';
        ctx.fillRect(boxX, boxY, boxW, boxH);
        ctx.fillStyle = '#f8fafc';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(p.username, sx, boxY + boxH / 2 + 1);
    }
}

async function poll() {
    try {
        const res = await fetch('/game/state', { headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        const data = await res.json();

        const dimsChanged = data.width !== board.width || data.height !== board.height;

        const revealed = new Map();
        for (const entry of data.revealed ?? []) {
            revealed.set(entry[0], entry[1]);
        }
        const flagged = new Map();
        for (const entry of data.flagged ?? []) {
            const [idx, color, username, detonated] = entry;
            flagged.set(idx, { color, username, detonated: !!detonated });
        }

        const newBoard = { width: data.width, height: data.height, revealed, flagged };

        // Crossfade from the outgoing state to the new one — but only when the
        // camera isn't also jumping to a new spot (dims-changed/first-load),
        // since fading content while the view also cuts would look broken.
        if (haveData && !dimsChanged) {
            const diff = diffChangedCells(board, newBoard);
            if (diff.size > 0) {
                prevBoard = board;
                changedCells = diff;
                fadeStart = performance.now();
            } else {
                prevBoard = null;
                changedCells = EMPTY_SET;
            }
        } else {
            prevBoard = null;
            changedCells = EMPTY_SET;
        }

        board = newBoard;
        haveData = true;
        if (statusEl) statusEl.textContent = '';

        if (completionBarEl && completionPctEl) {
            const safeCells = Math.max(1, data.width * data.height - (data.mine_count ?? 0));
            const pct = Math.min(100, (revealed.size / safeCells) * 100);
            completionBarEl.style.width = `${pct}%`;
            completionPctEl.textContent = `${pct.toFixed(1)}%`;
        }

        if (dimsChanged || !initialized) {
            zoom = computeZoom();
            const hotspot = findHotspot();
            centerOn(hotspot.x, hotspot.y);
            startDrift();
            initialized = true;
        }
    } catch {
        if (statusEl) statusEl.textContent = haveData ? '' : 'Connecting…';
    }
}

function isLightColor(hex) {
    const r = parseInt(hex.slice(1, 3), 16);
    const g = parseInt(hex.slice(3, 5), 16);
    const b = parseInt(hex.slice(5, 7), 16);
    return (r * 0.299 + g * 0.587 + b * 0.114) > 170;
}

const MEDALS = ['🥇', '🥈', '🥉'];

function renderLeaderboard(top5) {
    if (!leaderboardEl) return;
    leaderboardEl.innerHTML = '';

    if (top5.length === 0) {
        const empty = document.createElement('li');
        empty.className = 'text-sm text-slate-500';
        empty.textContent = 'No players yet.';
        leaderboardEl.appendChild(empty);
        return;
    }

    top5.forEach((p, i) => {
        const row = document.createElement('li');
        row.className = 'flex items-center gap-2.5 bg-slate-800/70 rounded-xl px-2.5 py-2';

        const rank = document.createElement('span');
        rank.className = 'text-base w-5 text-center shrink-0';
        rank.textContent = MEDALS[i] ?? `#${i + 1}`;

        const avatar = document.createElement('span');
        avatar.className = 'w-7 h-7 rounded-full flex items-center justify-center font-bold text-xs shrink-0';
        avatar.textContent = (p.username?.[0] ?? '?').toUpperCase();
        avatar.style.background = p.color ?? '#64748b';
        avatar.style.color = isLightColor(p.color ?? '#64748b') ? '#0f172a' : '#ffffff';

        const name = document.createElement('span');
        name.className = 'flex-1 min-w-0 truncate text-sm font-semibold text-white';
        name.textContent = p.username;

        const score = document.createElement('span');
        score.className = 'text-xs font-mono shrink-0 ' + (p.score >= 0 ? 'text-emerald-400' : 'text-red-400');
        score.textContent = (p.score >= 0 ? '+' : '') + p.score.toLocaleString();

        row.append(rank, avatar, name, score);
        leaderboardEl.appendChild(row);
    });
}

async function pollPlayers() {
    try {
        const res = await fetch('/game/players', { headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        const data = await res.json();
        renderLeaderboard(data.top5 ?? []);
        if (playerCountEl) playerCountEl.textContent = (data.players ?? []).length;
        cursors = (data.players ?? [])
            .filter((p) => p.cursor_x !== null && p.cursor_y !== null)
            .map((p) => ({ x: p.cursor_x, y: p.cursor_y, color: p.color, username: p.username }));
    } catch {
        // Leave the previous leaderboard/cursors showing rather than blanking them out.
    }
}

let lastFrame = null;
function tick(now) {
    if (lastFrame === null) lastFrame = now;
    const dt = (now - lastFrame) / 1000;
    lastFrame = now;

    if (initialized) {
        const b = panBounds();

        pan.x += vel.x * dt;
        if (pan.x < b.minX) { pan.x = b.minX; vel.x = Math.abs(vel.x); }
        if (pan.x > b.maxX) { pan.x = b.maxX; vel.x = -Math.abs(vel.x); }

        pan.y += vel.y * dt;
        if (pan.y < b.minY) { pan.y = b.minY; vel.y = Math.abs(vel.y); }
        if (pan.y > b.maxY) { pan.y = b.maxY; vel.y = -Math.abs(vel.y); }
    }

    render(now);
    updatePositionLabel();
    requestAnimationFrame(tick);
}

window.addEventListener('resize', resizeCanvas);
resizeCanvas();
poll();
pollPlayers();
setInterval(poll, POLL_MS);
setInterval(pollPlayers, POLL_MS);
requestAnimationFrame(tick);

if (FOLLOW_INTERVAL_SEC > 0) {
    setInterval(() => {
        if (!haveData) return;
        const target = pickFollowTarget();
        followTo(target.x, target.y);
    }, FOLLOW_INTERVAL_SEC * 1000);
}
