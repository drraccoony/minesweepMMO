import { state, API_PREFIX, isGameOver } from './state.js';
import { apiPost } from './api.js';
import { showToast, updateHUD } from './hud.js';

function escapeHtml(str) {
    return str.replace(/[&<>"']/g, c => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));
}

// ─── Room owner controls ────────────────────────────────────────────────────
// Only wired up when the current player owns this private room
// (the modal itself is only rendered server-side in that case).

// Reflects current room state onto the owner-controls modal. Safe to call
// even when the modal isn't in the DOM (non-owners) — every lookup no-ops.
export function syncRoomOwnerPanel() {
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

export function setupRoomOwner() {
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

export function setupCreateRoom() {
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
