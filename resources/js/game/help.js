import { hideProfile } from './player.js';

// ─── Help modal ───────────────────────────────────────────────────────────────

export function setupHelp() {
    const modal    = document.getElementById('help-modal');
    const btnOpen  = document.getElementById('btn-help');
    const btnClose = document.getElementById('btn-help-close');
    if (!modal || !btnOpen) return;

    const open  = () => modal.classList.remove('hidden');
    const close = () => modal.classList.add('hidden');

    btnOpen.addEventListener('click', open);
    if (btnClose) btnClose.addEventListener('click', close);
    modal.addEventListener('click', (e) => { if (e.target === modal) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
}

// ─── About modal ────────────────────────────────────────────────────────────

export function setupAbout() {
    const modal    = document.getElementById('about-modal');
    const btnOpen  = document.getElementById('btn-open-about');
    const btnClose = document.getElementById('btn-about-modal-close');
    if (!modal || !btnOpen) return;

    const open  = () => { hideProfile(); modal.classList.remove('hidden'); };
    const close = () => modal.classList.add('hidden');

    btnOpen.addEventListener('click', open);
    if (btnClose) btnClose.addEventListener('click', close);
    modal.addEventListener('click', (e) => { if (e.target === modal) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
}
