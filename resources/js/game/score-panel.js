import { state } from './state.js';

// ─── Score breakdown panel ────────────────────────────────────────────────────

function flagCountRange(n) {
    if (n <= 0)   return '0';
    if (n <= 10)  return '1–10';
    if (n <= 50)  return '11–50';
    if (n <= 200) return '51–200';
    if (n <= 500) return '201–500';
    return '500+';
}

export function refreshScorePanel() {
    const highStakes  = state.mutations?.includes('high_stakes');
    const penaltyPer  = highStakes ? 30 : 3;
    const mineHitTotal = Math.max(0, state.myRevealScore - state.myScore);
    const mineHits     = Math.round(mineHitTotal / penaltyPer);

    const penaltyEl = document.getElementById('sp-mine-penalty');
    if (penaltyEl) {
        penaltyEl.textContent = highStakes
            ? '−30 pts per mine hit (High Stakes)'
            : '−3 pts per mine hit';
        penaltyEl.classList.toggle('text-red-400', highStakes);
        penaltyEl.classList.toggle('text-slate-500', !highStakes);
    }

    let myFlagCount = 0;
    for (const [idx, flag] of state.flagged) {
        if (flag.username === state.myPlayerName && !state.detonatedFlags.has(idx)) myFlagCount++;
    }

    document.getElementById('sp-reveal').textContent = `+${state.myRevealScore.toLocaleString()}`;

    const minesRow = document.getElementById('sp-mines-row');
    if (mineHits > 0) {
        document.getElementById('sp-mines').textContent =
            `−${mineHitTotal.toLocaleString()} (${mineHits}×)`;
        minesRow.classList.remove('hidden');
    } else {
        minesRow.classList.add('hidden');
    }

    const scoreEl = document.getElementById('sp-score');
    scoreEl.textContent = `${state.myScore.toLocaleString()} pts`;
    scoreEl.className = `font-mono tabular-nums ${state.myScore < 0 ? 'text-red-400' : 'text-emerald-400'}`;

    const flagsRow = document.getElementById('sp-flags-row');
    if (myFlagCount > 0) {
        document.getElementById('sp-flags').textContent = flagCountRange(myFlagCount);
        flagsRow.classList.remove('hidden');
    } else {
        flagsRow.classList.add('hidden');
    }

    document.getElementById('sp-lifetime').textContent =
        `${state.myLifetimeScore.toLocaleString()} pts`;
}

export function setupScorePanel() {
    const scoreEl = document.getElementById('hud-score');
    const panel   = document.getElementById('score-panel');

    scoreEl.addEventListener('click', (e) => {
        e.stopPropagation();
        if (panel.classList.contains('hidden')) {
            refreshScorePanel();
            panel.classList.remove('hidden');
        } else {
            panel.classList.add('hidden');
        }
    });

    document.addEventListener('click', (e) => {
        if (!panel.classList.contains('hidden') && !panel.contains(e.target)) {
            panel.classList.add('hidden');
        }
    });
}
