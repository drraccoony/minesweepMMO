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
    flagged:        new Set(),     // idx
    detonations:    new Map(),     // idx → expiry timestamp ms  (flash effects)
    myPlayerId:     null,          // assigned by server on state load
    myTimeoutUntil: null,          // Unix seconds — null when not timed out
};

// ─── Canvas / viewport ───────────────────────────────────────────────────────

const CELL      = 32;
const canvas    = document.getElementById('game-canvas');
const ctx       = canvas.getContext('2d');

let pan         = { x: 0, y: 0 };
let zoom        = 1.0;
let isDragging  = false;
let dragStart   = null;
let panStart    = null;

// ─── Colours ─────────────────────────────────────────────────────────────────

const C = {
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

// ─── Helpers ─────────────────────────────────────────────────────────────────

function screenToCell(sx, sy) {
    return {
        x: Math.floor((sx - pan.x) / (CELL * zoom)),
        y: Math.floor((sy - pan.y) / (CELL * zoom)),
    };
}

function cellInBounds(x, y) {
    return x >= 0 && x < state.width && y >= 0 && y < state.height;
}

function isTimedOut() {
    return state.myTimeoutUntil !== null && state.myTimeoutUntil > Date.now() / 1000;
}

// ─── Render ──────────────────────────────────────────────────────────────────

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

    if (cellPx < 2) {
        for (let cy = y0; cy <= y1; cy++) {
            for (let cx = x0; cx <= x1; cx++) {
                const idx = cy * state.width + cx;
                const sx  = cx * cellPx + pan.x;
                const sy  = cy * cellPx + pan.y;
                const exp = state.detonations.get(idx);
                if (exp && now < exp)             ctx.fillStyle = C.detonated;
                else if (state.revealed.has(idx)) ctx.fillStyle = '#94a3b8';
                else if (state.flagged.has(idx))  ctx.fillStyle = '#f97316';
                else                              ctx.fillStyle = C.unrevealed;
                ctx.fillRect(sx, sy, Math.max(1, cellPx - 0.2), Math.max(1, cellPx - 0.2));
            }
        }
        return;
    }

    for (let cy = y0; cy <= y1; cy++) {
        for (let cx = x0; cx <= x1; cx++) {
            drawCell(cx, cy, cellPx, now);
        }
    }
}

function drawCell(cx, cy, cellPx, now) {
    const idx        = cy * state.width + cx;
    const sx         = cx * cellPx + pan.x;
    const sy         = cy * cellPx + pan.y;
    const isRevealed = state.revealed.has(idx);
    const isFlagged  = state.flagged.has(idx);
    const exp        = state.detonations.get(idx);
    const isDet      = exp && now < exp;

    if (isDet)           ctx.fillStyle = C.detonated;
    else if (isRevealed) ctx.fillStyle = C.revealed;
    else if (isFlagged)  ctx.fillStyle = C.flagBg;
    else                 ctx.fillStyle = C.unrevealed;
    ctx.fillRect(sx, sy, cellPx, cellPx);

    ctx.strokeStyle = isRevealed ? C.revBorder : C.unrevBorder;
    ctx.lineWidth   = Math.max(0.5, cellPx * 0.03);
    ctx.strokeRect(sx + 0.5, sy + 0.5, cellPx - 1, cellPx - 1);

    if (cellPx < 8) return;

    const cx2 = sx + cellPx * 0.5;
    const cy2 = sy + cellPx * 0.5;
    ctx.textAlign    = 'center';
    ctx.textBaseline = 'middle';

    if (isDet) {
        ctx.font = `${cellPx * 0.6}px sans-serif`;
        ctx.fillText('💥', cx2, cy2);
    } else if (isFlagged) {
        ctx.font = `${cellPx * 0.6}px sans-serif`;
        ctx.fillText('🚩', cx2, cy2);
    } else if (isRevealed) {
        const count = state.revealed.get(idx);
        if (count > 0) {
            ctx.fillStyle = C.numbers[count] ?? C.numbers[8];
            ctx.font      = `bold ${Math.round(cellPx * 0.62)}px monospace`;
            ctx.fillText(count, cx2, cy2);
        }
    }
}

// ─── API helpers ─────────────────────────────────────────────────────────────

function csrfToken() {
    return document.querySelector('meta[name=csrf-token]')?.content ?? '';
}

async function apiPost(url) {
    const res = await fetch(url, {
        method:  'POST',
        headers: {
            'X-CSRF-TOKEN': csrfToken(),
            'Accept':       'application/json',
        },
    });
    return res.json();
}

async function apiReveal(x, y) {
    if (state.status === 'won') return;
    if (isTimedOut()) return;
    const idx = y * state.width + x;
    if (state.revealed.has(idx) || state.flagged.has(idx)) return;

    const data = await apiPost(`/game/reveal/${x}/${y}`);
    if (!data.ok) {
        // Mine hit (reason: 'mine') or server-enforced timeout rejection
        if (data.reason === 'mine' || data.reason === 'timeout') {
            applyTimeout(data.until);
        }
        return;
    }
    applyReveal(data);
}

async function apiFlag(x, y) {
    if (state.status === 'won') return;
    if (isTimedOut()) return;
    const data = await apiPost(`/game/flag/${x}/${y}`);
    if (!data.ok) return;
    if (data.flagged) state.flagged.add(data.idx);
    else              state.flagged.delete(data.idx);
    render();
    updateHUD();
}

async function apiReset() {
    await apiPost('/game/reset');
    // game.reset broadcast resets state for all players, including this one
}

// ─── State mutation ───────────────────────────────────────────────────────────

function applyReveal(data) {
    if (Array.isArray(data.cells)) {
        for (const [idx, count] of data.cells) {
            state.revealed.set(idx, count);
            state.flagged.delete(idx);
        }
    }
    state.status = data.status ?? state.status;
    if (data.status === 'won') {
        showOverlay('🎉 Board Cleared!', 'You and your team cleared every mine!', true);
    }
    render();
    updateHUD();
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
    state.myTimeoutUntil = null;
    state.status = 'new';
    hideTimeoutOverlay();
}

async function loadState() {
    const res  = await fetch('/game/state', { headers: { Accept: 'application/json' } });
    const data = await res.json();

    clearLocalState();
    state.width         = data.width;
    state.height        = data.height;
    state.mineCount     = data.mine_count;
    state.status        = data.status;
    state.myPlayerId    = data.player_id ?? null;

    for (const [idx, count] of data.revealed ?? []) {
        state.revealed.set(idx, count);
    }
    for (const idx of data.flagged ?? []) {
        state.flagged.add(idx);
    }

    // Restore timeout if still active (e.g. after page refresh)
    if (data.timeout_until && data.timeout_until > Date.now() / 1000) {
        state.myTimeoutUntil = data.timeout_until;
        showTimeoutOverlay(data.timeout_until);
    }

    pan.x = (canvas.width  - state.width  * CELL * zoom) * 0.5;
    pan.y = (canvas.height - state.height * CELL * zoom) * 0.5;

    if (data.status === 'won') {
        showOverlay('🎉 Board Cleared!', 'All mines have been identified!', true);
    } else {
        hideOverlay();
    }

    render();
    updateHUD();
}

// ─── WebSocket listeners ─────────────────────────────────────────────────────

function setupEcho() {
    window.Echo.channel('game')
        .listen('.cells.revealed', (e) => {
            if (!Array.isArray(e.cells)) return;
            for (const [idx, count] of e.cells) {
                state.revealed.set(idx, count);
                state.flagged.delete(idx);
            }
            state.status = e.status ?? state.status;
            if (e.status === 'won') {
                showOverlay('🎉 Board Cleared!', 'You all did it!', true);
            }
            render();
            updateHUD();
        })
        .listen('.cell.flagged', (e) => {
            if (e.flagged) state.flagged.add(e.idx);
            else           state.flagged.delete(e.idx);
            render();
            updateHUD();
        })
        .listen('.player.timeout', (e) => {
            // Show the detonation flash for everyone
            addDetonation(e.idx);
            // Only the affected player gets the timeout overlay
            if (e.player_id === state.myPlayerId) {
                applyTimeout(e.until);
            }
        })
        .listen('.game.reset', (e) => {
            clearLocalState();
            state.width     = e.width     ?? state.width;
            state.height    = e.height    ?? state.height;
            state.mineCount = e.mineCount ?? state.mineCount;
            hideOverlay();
            render();
            updateHUD();
        });
}

// ─── HUD ─────────────────────────────────────────────────────────────────────

function updateHUD() {
    const safeTotal = state.width * state.height - state.mineCount;
    const labels    = {
        new:     '⏳ Waiting for first click…',
        playing: '🎮 Playing',
        won:     '🎉 Board Cleared!',
    };
    document.getElementById('hud-status').textContent =
        labels[state.status] ?? state.status;
    document.getElementById('hud-cells').textContent =
        `${state.revealed.size.toLocaleString()} / ${safeTotal.toLocaleString()} cells`;
    document.getElementById('hud-flags').textContent =
        `🚩 ${state.flagged.size} / ${state.mineCount.toLocaleString()} mines`;
}

// ─── Win / general overlay ───────────────────────────────────────────────────

function showOverlay(title, sub, showReset) {
    document.getElementById('overlay-title').textContent   = title;
    document.getElementById('overlay-sub').textContent     = sub;
    document.getElementById('overlay-reset').style.display = showReset ? '' : 'none';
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

// ─── Input ───────────────────────────────────────────────────────────────────

canvas.addEventListener('mousedown', (e) => {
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
        pan.x = panStart.x + dx;
        pan.y = panStart.y + dy;
        render();
    }
});

canvas.addEventListener('mouseup', (e) => {
    if (!isDragging) {
        const { x, y } = screenToCell(e.clientX, e.clientY);
        if (cellInBounds(x, y) && e.button === 0) apiReveal(x, y);
    }
    isDragging = false;
    dragStart  = null;
    panStart   = null;
});

canvas.addEventListener('contextmenu', (e) => {
    e.preventDefault();
    if (!isDragging) {
        const { x, y } = screenToCell(e.clientX, e.clientY);
        if (cellInBounds(x, y)) apiFlag(x, y);
    }
});

canvas.addEventListener('wheel', (e) => {
    e.preventDefault();
    const factor  = e.deltaY < 0 ? 1.15 : 1 / 1.15;
    const newZoom = Math.min(10, Math.max(0.04, zoom * factor));
    pan.x = e.clientX - (e.clientX - pan.x) * (newZoom / zoom);
    pan.y = e.clientY - (e.clientY - pan.y) * (newZoom / zoom);
    zoom  = newZoom;
    render();
}, { passive: false });

// Touch – pinch-zoom + pan
let lastTouchDist = null;

canvas.addEventListener('touchstart', (e) => {
    if (e.touches.length === 2) {
        const [t1, t2] = e.touches;
        lastTouchDist  = Math.hypot(t2.clientX - t1.clientX, t2.clientY - t1.clientY);
        dragStart = panStart = null;
    } else {
        dragStart  = { x: e.touches[0].clientX, y: e.touches[0].clientY };
        panStart   = { x: pan.x, y: pan.y };
        isDragging = false;
    }
}, { passive: true });

canvas.addEventListener('touchmove', (e) => {
    e.preventDefault();
    if (e.touches.length === 2) {
        const [t1, t2] = e.touches;
        const dist  = Math.hypot(t2.clientX - t1.clientX, t2.clientY - t1.clientY);
        const midX  = (t1.clientX + t2.clientX) / 2;
        const midY  = (t1.clientY + t2.clientY) / 2;
        if (lastTouchDist) {
            const factor  = dist / lastTouchDist;
            const newZoom = Math.min(10, Math.max(0.04, zoom * factor));
            pan.x = midX - (midX - pan.x) * (newZoom / zoom);
            pan.y = midY - (midY - pan.y) * (newZoom / zoom);
            zoom  = newZoom;
        }
        lastTouchDist = dist;
        render();
    } else if (e.touches.length === 1 && dragStart) {
        const dx = e.touches[0].clientX - dragStart.x;
        const dy = e.touches[0].clientY - dragStart.y;
        if (Math.abs(dx) > 4 || Math.abs(dy) > 4) isDragging = true;
        if (isDragging) {
            pan.x = panStart.x + dx;
            pan.y = panStart.y + dy;
            render();
        }
    }
}, { passive: false });

canvas.addEventListener('touchend', (e) => {
    if (e.changedTouches.length === 1 && !isDragging) {
        const t         = e.changedTouches[0];
        const { x, y }  = screenToCell(t.clientX, t.clientY);
        if (cellInBounds(x, y)) apiReveal(x, y);
    }
    lastTouchDist = null;
    isDragging    = false;
    dragStart     = null;
    panStart      = null;
});

// ─── Buttons ─────────────────────────────────────────────────────────────────

document.getElementById('hud-reset').addEventListener('click', apiReset);

document.getElementById('overlay-reset').addEventListener('click', () => {
    hideOverlay();
    apiReset();
});

// ─── Resize ──────────────────────────────────────────────────────────────────

function resize() {
    canvas.width  = window.innerWidth;
    canvas.height = window.innerHeight;
    render();
}

window.addEventListener('resize', resize);

// ─── Boot ────────────────────────────────────────────────────────────────────

resize();
setupEcho();
loadState();
