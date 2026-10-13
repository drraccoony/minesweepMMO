import { state, API_PREFIX } from './state.js';
import { apiPost, applyTimeout, addDetonation, clearLocalState, handleKicked } from './api.js';
import {
    render, recordCursor, triggerEdgePulse, stopCursorPoll,
    scheduleRevealAnims, scheduleFlagAnim, unscheduleFlagAnim,
} from './render.js';
import {
    revealedBy, revealedByRgb, revealedByUsername, revealedByPid, usernameToColor,
    heatmapEnabled, scheduleHeatmapLabels,
} from './heatmap.js';
import { hexToRgb, initMinimap } from './minimap.js';
import { canvas, pan, zoom, setZoom, CELL, getMinZoom, VP_KEY } from './viewport.js';
import {
    pushFeed, showWinBanner, showWinSummary, hideWinBanner, hideWinSummary,
    showToast, updateHUD, updateMutationBadges, maybShowMutationsModal,
} from './hud.js';
import { syncRoomOwnerPanel } from './room.js';
import { updatePlayerHUD, loadPlayerLocal, savePlayerLocal } from './player.js';

// ─── WebSocket listeners ─────────────────────────────────────────────────────

export function setupEcho() {
    window.Echo.channel(window.BOARD_CHANNEL ?? 'game')
        .listen('.cells.revealed', (e) => {
            if (!Array.isArray(e.cells)) return;
            const rgb = e.color ? hexToRgb(e.color) : null;
            // Cells we already revealed locally (our own HTTP response lands before the
            // echoed broadcast) must not re-animate, or they flash back to unrevealed.
            const freshCells = e.cells.filter(([idx]) => !state.revealed.has(idx));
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
            scheduleRevealAnims(freshCells, e.ox, e.oy);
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
                unscheduleFlagAnim(e.idx);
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
            setZoom(Math.max(getMinZoom(), zoom));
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

// ─── Connection status ────────────────────────────────────────────────────────

/**
 * Shows a persistent, friendly banner if the Reverb WebSocket connection
 * can't be established/maintained — e.g. the Reverb server is down. Unlike
 * showToast(), this doesn't auto-hide on a timer; it only clears once the
 * connection actually recovers, since an outage can outlast a toast.
 */
export function setupConnectionMonitor() {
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
export function setupIdleMonitor() {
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
