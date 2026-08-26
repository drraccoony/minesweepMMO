import { state } from './state.js';

// ─── Action feed ───────────────────────────────────────────────────────────────

const FEED_LIFETIME_MS = 180_000; // 3 minutes

function feedMaxItems() {
    return window.matchMedia('(max-width: 639px)').matches ? 5 : 10;
}

export function pushFeed(icon, text, color) {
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

export function updateHUD() {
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

export function showToast(message, durationMs = 3000) {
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

export function showWinBanner() {
    document.getElementById('win-banner').classList.remove('hidden');
    updateHUD();
}

export function hideWinBanner() {
    document.getElementById('win-banner').classList.add('hidden');
    updateHUD();
}

// ─── Win summary modal ───────────────────────────────────────────────────────

export function showWinSummary() {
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

export function hideWinSummary() {
    document.getElementById('win-summary').classList.add('hidden');
}

export function setupWinSummary() {
    // Win summary dismiss on backdrop click
    document.getElementById('win-summary').addEventListener('click', (e) => {
        if (e.target === document.getElementById('win-summary') || !document.getElementById('win-summary-card').contains(e.target)) {
            hideWinSummary();
        }
    });
}

// ─── General overlay ─────────────────────────────────────────────────────────

export function showOverlay(title, sub) {
    document.getElementById('overlay-title').textContent = title;
    document.getElementById('overlay-sub').textContent   = sub;
    document.getElementById('overlay').classList.remove('hidden');
}

export function hideOverlay() {
    document.getElementById('overlay').classList.add('hidden');
}

// ─── Timeout overlay with countdown ─────────────────────────────────────────

let countdownInterval = null;

export function showTimeoutOverlay(until) {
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

export function hideTimeoutOverlay() {
    if (countdownInterval) {
        clearInterval(countdownInterval);
        countdownInterval = null;
    }
    document.getElementById('timeout-overlay').classList.add('hidden');
}

// ─── Mutation badges & modal ──────────────────────────────────────────────────

const MUTATION_BADGE_META = {
    hardcore:          { icon: '☠️', label: 'Hardcore',      cls: 'text-orange-300 border-orange-700/60 bg-orange-950/70' },
    high_stakes:       { icon: '💸', label: 'High Stakes',   cls: 'text-red-300 border-red-700/60 bg-red-950/70' },
    no_flagging:       { icon: '🚫', label: 'No Flags',      cls: 'text-yellow-300 border-yellow-700/60 bg-yellow-950/70' },
    purists_wet_dream: { icon: '🧹', label: 'Purist',        cls: 'text-blue-300 border-blue-700/60 bg-blue-950/70' },
    fog_of_war:        { icon: '🌫️', label: 'Fog of War',    cls: 'text-slate-300 border-slate-600 bg-slate-800' },
    battle_royale:     { icon: '⚔️', label: 'Territory Control', cls: 'text-green-300 border-green-700/60 bg-green-950/70' },
};

export function updateMutationBadges() {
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

export function showMutationsModal(seenKey) {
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

export function hideMutationsModal() {
    const el = document.getElementById('mutations-modal');
    if (!el) return;
    if (el.dataset.seenKey) sessionStorage.setItem(el.dataset.seenKey, '1');
    el.classList.add('hidden');
}

export function maybShowMutationsModal() {
    if (!state.mutations || state.mutations.length === 0) return;
    const seenKey = 'mutations_seen:' + JSON.stringify([...state.mutations].sort());
    if (sessionStorage.getItem(seenKey)) return;
    showMutationsModal(seenKey);
}

export function setupMutationsModal() {
    document.getElementById('btn-mutations-modal-close')?.addEventListener('click', hideMutationsModal);
    document.getElementById('hud-mutations')?.addEventListener('click', () => showMutationsModal(null));
}

// ─── Achievement unlock toasts ──────────────────────────────────────────────────

let achievementToastQueue = Promise.resolve();

// Queues one toast per unlocked achievement so simultaneous unlocks don't clobber each other.
export function showAchievementToasts(unlocked) {
    if (!Array.isArray(unlocked) || unlocked.length === 0) return;
    for (const a of unlocked) {
        achievementToastQueue = achievementToastQueue.then(() => new Promise(resolve => {
            showToast(`🏆 Achievement Unlocked: ${a.name}`, 4000);
            setTimeout(resolve, 4200);
        }));
    }
}

export function initAchievementUnlock() {
    // Strip the ?badge= param regardless of outcome so a reload can't re-trigger it.
    const url = new URL(window.location.href);
    if (url.searchParams.has('badge')) {
        url.searchParams.delete('badge');
        window.history.replaceState({}, '', url.pathname + url.search + url.hash);
    }

    showAchievementToasts(window.ACHIEVEMENTS_UNLOCKED);
}

// ─── Announcement ─────────────────────────────────────────────────────────────

export let announcementTargetMs  = null;
let announcementLockBoard = false;
let announcementTimer     = null;

export function isBoardLocked() {
    if (window.ROOM_SLUG) return false; // announcement lock only applies to the public board
    return announcementLockBoard && announcementTargetMs !== null && Date.now() < announcementTargetMs;
}

// Formats a millisecond duration as "2d 4h 15m", "3h 5m 20s", or "5m 20s".
export function formatCountdown(ms) {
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

export function initAnnouncement() {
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

export function setupAnnouncementModal() {
    document.getElementById('announcement-bar')?.addEventListener('click', openAnnouncementModal);
    document.getElementById('btn-announcement-modal-close')?.addEventListener('click', closeAnnouncementModal);

    document.getElementById('announcement-modal')?.addEventListener('click', (e) => {
        if (e.target === document.getElementById('announcement-modal')) closeAnnouncementModal();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeAnnouncementModal();
    });
}
