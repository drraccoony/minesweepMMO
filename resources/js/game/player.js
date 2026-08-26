import { state } from './state.js';
// Circular with api.js is safe: only touched inside function bodies.
import { apiPost, formatRetryAfter } from './api.js';
import { showToast, updateHUD, maybShowMutationsModal } from './hud.js';
import { refreshScorePanel } from './score-panel.js';
import { startCursorPoll, cursorsVisible, setCursorsVisible, edgePulsesVisible, setEdgePulsesVisible, performanceMode, setPerformanceMode } from './render.js';
import { setMinimapVisible } from './minimap.js';

// ─── Player colours ───────────────────────────────────────────────────────────

export const PLAYER_COLORS = [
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

export function savePlayerLocal(username, color, password) {
    localStorage.setItem('minesweeper_player', JSON.stringify({ username, color, password }));
}

export function loadPlayerLocal() {
    try {
        const raw = localStorage.getItem('minesweeper_player');
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}

// ─── Player HUD (avatar button) ───────────────────────────────────────────────

export function isLightColor(hex) {
    const r = parseInt(hex.slice(1, 3), 16);
    const g = parseInt(hex.slice(3, 5), 16);
    const b = parseInt(hex.slice(5, 7), 16);
    return (r * 0.299 + g * 0.587 + b * 0.114) > 170;
}

// Overlays a Gravatar image on a colored-initial avatar element (which must already
// have `relative overflow-hidden`). Falls back to the initial/color underneath if
// the image 404s (no Gravatar for that email) or fails to load.
export function applyGravatar(el, gravatarUrl) {
    if (!gravatarUrl) return;
    const img = document.createElement('img');
    img.src = gravatarUrl;
    img.alt = '';
    img.className = 'absolute inset-0 w-full h-full object-cover';
    img.onerror = () => img.remove();
    el.appendChild(img);
}

export function updatePlayerHUD() {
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

export function showOnboarding(tab = 'new') {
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

export function hideOnboarding() {
    const el = document.getElementById('onboarding');
    if (el) el.classList.add('hidden');
}

// ─── Profile panel ────────────────────────────────────────────────────────────

export function showProfile() {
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

export function hideProfile() {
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

export function setupOnboarding() {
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

export function openSettingsModal() {
    document.getElementById('settings-modal')?.classList.remove('hidden');
}

export function closeSettingsModal() {
    document.getElementById('settings-modal')?.classList.add('hidden');
}

export function setupSettingsModal() {
    document.getElementById('btn-settings-modal-close')?.addEventListener('click', closeSettingsModal);

    document.getElementById('settings-modal')?.addEventListener('click', (e) => {
        if (e.target === document.getElementById('settings-modal')) closeSettingsModal();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeSettingsModal();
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

export function setupColorModal() {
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

export function setupPasswordModal() {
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
