import { state, API_PREFIX, isGameOver, isTimedOut } from './state.js';
// Circular with render.js, hud.js, heatmap.js are safe: only touched inside function bodies.
import { render } from './render.js';
import { scheduleFlagAnim, unscheduleFlagAnim, scheduleRippleAnims, scheduleRevealAnims, clearAllAnimations } from './render.js';
import { revealedByPid, clearHeatmapData } from './heatmap.js';
import {
    updateHUD, showToast, showWinBanner, showWinSummary,
    isBoardLocked, formatCountdown, announcementTargetMs,
    showAchievementToasts, hideTimeoutOverlay, showTimeoutOverlay,
} from './hud.js';
import { updatePlayerHUD, showOnboarding } from './player.js';

// ─── API helpers ─────────────────────────────────────────────────────────────

function csrfToken() {
    return document.querySelector('meta[name=csrf-token]')?.content ?? '';
}

export async function apiPost(url, body = null) {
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
export function formatRetryAfter(seconds) {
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
export function handleKicked() {
    if (handlingKick) return;
    handlingKick = true;
    showToast('🚫 You were removed from this room.');
    setTimeout(() => { window.location.href = '/'; }, 1200);
}

export async function apiReveal(x, y) {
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

export async function apiFlag(x, y) {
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
            unscheduleFlagAnim(idx);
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
            unscheduleFlagAnim(idx);
            render();
            updateHUD();
        }
        if (data.reason === 'out_of_territory') showToast('⚔️ You can only flag cells adjacent to your territory');
        else if (data.reason === 'rate_limited') showToast('⚠️ Flagging too fast — slow down!!');
        else if (data.reason === 'flag_limit') showToast(`🚩 Flag limit reached (max ${data.limit ?? '?'}) — reveal and flag mines accurately to raise it`);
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

export async function apiChord(x, y) {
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

export function applyReveal(data, ox, oy) {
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
export function applyTimeout(until) {
    if (state.myTimeoutUntil && until <= state.myTimeoutUntil) return;
    state.myTimeoutUntil = until;
    showTimeoutOverlay(until);
}

/**
 * Show a 💥 flash on a cell for 4 seconds, visible to all players.
 */
export function addDetonation(idx) {
    const expiry = Date.now() + 4000;
    state.detonations.set(idx, expiry);
    scheduleRippleAnims(idx);
    setTimeout(() => {
        state.detonations.delete(idx);
        render();
    }, 4100);
    render();
}

export function clearLocalState() {
    state.revealed.clear();
    state.flagged.clear();
    state.detonations.clear();
    state.detonatedFlags.clear();
    state.cursors.clear();
    clearAllAnimations();
    clearHeatmapData();
    state.myTimeoutUntil = null;
    state.status = 'new';
    state.myScore = 0;
    state.myRevealScore = 0;
    state.winFlagBonus = null;
    hideTimeoutOverlay();
}
