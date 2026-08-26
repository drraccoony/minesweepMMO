import { state } from './state.js';
import { apiReveal, apiFlag, apiChord } from './api.js';
import {
    canvas, pan, zoom, setZoom, ZOOM_MAX, getMinZoom,
    screenToCell, cellInBounds, scheduleSaveViewport, zoomStepPct,
} from './viewport.js';
import { setLastCursorCell, reportCursorMove } from './render.js';
import { cellRightClickKind, showCellContextMenu, hideCellContextMenu, hideCellHelp } from './context-menu.js';
// Circular with render.js is safe: only touched inside function bodies.
import { render } from './render.js';

// ─── Canvas / viewport (interaction state) ────────────────────────────────────

export let hoverIdx    = null;
let isDragging  = false;
let dragStart   = null;
let panStart    = null;

// Chord button tracking
let leftDown    = false;   // left mouse button is currently held
let rightDown   = false;   // right mouse button is currently held
let ctxMenuHoldTimer = null; // pending "hold right-click to open the cell context menu" timer
let pendingChord = false;  // a chord was already dispatched; skip sibling-button action

const LONG_PRESS_MS   = 300;

function cancelCtxMenuHold() {
    if (ctxMenuHoldTimer) { clearTimeout(ctxMenuHoldTimer); ctxMenuHoldTimer = null; }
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
    setLastCursorCell({ x, y });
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
    setZoom(newZoom);
    render();
    scheduleSaveViewport();
}, { passive: false });

// ─── Touch input ─────────────────────────────────────────────────────────────
let lastTouchDist = null;
let longPressTimer = null;
let wasMultiTouch  = false;         // true if ≥2 fingers were down this gesture
const DOUBLE_TAP_MS   = 300;        // max ms between taps to count as a double-tap
let lastTapInfo = null;             // {time, x, y} of most recent single tap

function cancelLongPress() {
    if (longPressTimer) { clearTimeout(longPressTimer); longPressTimer = null; }
}

export function setFlagMode(active) {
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
            setZoom(newZoom);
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

// ─── Mobile "more actions" menu ───────────────────────────────────────────────
// On mobile the heatmap/players/help/create-room icons collapse into this
// dropdown; from the `sm` breakpoint up it's a no-op (buttons render inline).

export function setupMoreMenu() {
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

// ─── Mobile setup ────────────────────────────────────────────────────────────

export function setupMobile() {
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
