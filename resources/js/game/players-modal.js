import { state, API_PREFIX } from './state.js';
import { apiPost } from './api.js';
import { isLightColor, applyGravatar } from './player.js';
import { gotoCell } from './viewport.js';
import { showToast } from './hud.js';

// ─── Players modal ────────────────────────────────────────────────────────────

const PLAYERS_MODAL_REFRESH_MS = 5_000;
let playersModalRefreshTimer = null;

export async function openPlayersModal() {
    const modal = document.getElementById('players-modal');
    const list  = document.getElementById('players-list');
    if (!modal || !list) return;

    list.innerHTML = '<p class="text-slate-500 text-sm text-center py-6">Loading…</p>';
    modal.classList.remove('hidden');

    await renderPlayersModal();

    if (!playersModalRefreshTimer) {
        playersModalRefreshTimer = setInterval(renderPlayersModal, PLAYERS_MODAL_REFRESH_MS);
    }
}

async function renderPlayersModal() {
    const modal = document.getElementById('players-modal');
    const list  = document.getElementById('players-list');
    if (!modal || !list || modal.classList.contains('hidden')) return;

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
            row.className = 'flex items-center gap-2 cursor-pointer ' + (isMe ? 'bg-emerald-900/40 ring-1 ring-emerald-600/50' : 'bg-slate-900/60 hover:bg-slate-700/60') + ' rounded-lg px-2.5 py-1.5 transition';
            row.addEventListener('click', () => { window.location.href = `/player/${encodeURIComponent(p.username)}`; });

            const avatar = document.createElement('div');
            avatar.className = 'relative overflow-hidden w-6 h-6 rounded-full flex items-center justify-center font-bold text-[11px] shrink-0';
            avatar.textContent      = p.username[0].toUpperCase();
            avatar.style.background = p.color;
            avatar.style.color      = isLightColor(p.color) ? '#0f172a' : '#ffffff';
            applyGravatar(avatar, p.gravatar);

            const nameEl = document.createElement('div');
            nameEl.className = 'flex-1 min-w-0 flex items-center gap-1.5 font-semibold text-white text-sm';
            const nameText = document.createElement('span');
            nameText.className = 'truncate';
            nameText.textContent = p.username + (isMe ? ' (you)' : '');
            nameEl.appendChild(nameText);
            if (p.is_developer) nameEl.appendChild(makeDevBadge(p.color));

            const scoreEl = document.createElement('div');
            scoreEl.className = 'text-xs font-mono shrink-0 ' + (p.score >= 0 ? 'text-emerald-400' : 'text-red-400');
            scoreEl.textContent = (p.score >= 0 ? '+' : '') + p.score.toLocaleString();

            row.appendChild(avatar);
            row.appendChild(nameEl);
            row.appendChild(scoreEl);

            if (!isMe && p.cursor_x != null && p.cursor_y != null) {
                const jumpBtn = document.createElement('button');
                jumpBtn.className = 'shrink-0 w-6 h-6 flex items-center justify-center rounded-md bg-emerald-700 hover:bg-emerald-600 active:bg-emerald-800 text-white text-xs font-semibold transition';
                jumpBtn.textContent = '→';
                jumpBtn.title = 'Jump to cursor';
                jumpBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    gotoCell(p.cursor_x, p.cursor_y);
                    closePlayersModal();
                });
                row.appendChild(jumpBtn);
            }

            if (!isMe && window.IS_ROOM_OWNER) {
                const kickBtn = document.createElement('button');
                kickBtn.className = 'shrink-0 px-1.5 h-6 rounded-md bg-red-900/70 hover:bg-red-800 text-red-200 text-[11px] font-semibold transition';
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
    if (playersModalRefreshTimer) {
        clearInterval(playersModalRefreshTimer);
        playersModalRefreshTimer = null;
    }
}

export function setupPlayersModal() {
    document.getElementById('btn-players')?.addEventListener('click', openPlayersModal);
    document.getElementById('btn-players-close')?.addEventListener('click', closePlayersModal);
    document.getElementById('players-modal')?.addEventListener('click', (e) => {
        if (e.target === document.getElementById('players-modal')) closePlayersModal();
    });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closePlayersModal(); });
}
