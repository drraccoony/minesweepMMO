import './echo.js';
import { state, API_PREFIX } from './state.js';
import { apiPost, clearLocalState } from './api.js';
import { render, startCursorPoll } from './render.js';
import {
    canvas, zoom, setZoom, getMinZoom, pan, CELL,
    resize, applyCoordsFromUrl, restoreViewport,
} from './viewport.js';
import { initMinimap, loadMinimapSetting, setupMinimapGotoForm, hexToRgb } from './minimap.js';
import {
    revealedBy, revealedByRgb, revealedByUsername, revealedByPid, usernameToColor,
    setupHeatmap,
} from './heatmap.js';
import {
    updateHUD, updateMutationBadges, maybShowMutationsModal,
    showWinBanner, hideWinBanner, showWinSummary, showTimeoutOverlay,
    setupAnnouncementModal, initAnnouncement, initAchievementUnlock,
    setupMutationsModal, setupWinSummary,
} from './hud.js';
import {
    updatePlayerHUD, loadPlayerLocal, savePlayerLocal, showOnboarding,
    setupOnboarding, setupSettingsModal, setupColorModal, setupPasswordModal,
} from './player.js';
import { setupPlayersModal } from './players-modal.js';
import { setupScorePanel } from './score-panel.js';
import { setupCellContextMenu } from './context-menu.js';
import { setupMoreMenu, setupMobile } from './input.js';
import { setupHelp, setupAbout } from './help.js';
import { setupCreateRoom, setupRoomOwner, syncRoomOwnerPanel } from './room.js';
import { setupEcho, setupConnectionMonitor, setupIdleMonitor } from './websocket.js';
import {
    loadCursorsSetting, loadEdgePulsesSetting, loadPerformanceModeSetting,
} from './render.js';
import { loadIconThemeSetting, setupIconThemePicker } from './theme.js';
import { loadZoomStepSetting, setupZoomStepSlider } from './viewport.js';

// ─── Boot ────────────────────────────────────────────────────────────────────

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
        setZoom(Math.max(zoom, getMinZoom()));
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
setupMutationsModal();
setupHeatmap();
setupHelp();
setupAbout();
setupMoreMenu();
setupMobile();
setupScorePanel();
setupCreateRoom();
setupRoomOwner();
setupMinimapGotoForm();
loadMinimapSetting();
loadCursorsSetting();
loadEdgePulsesSetting();
loadPerformanceModeSetting();
loadIconThemeSetting();
loadZoomStepSetting();
setupCellContextMenu();
setupWinSummary();
loadState();
