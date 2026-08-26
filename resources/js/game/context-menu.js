import { state } from './state.js';
import { CELL, canvas, pan, zoom, gotoCell } from './viewport.js';
import { showToast } from './hud.js';
import { revealedByUsername, revealedByPid } from './heatmap.js';
// Circular with render.js is safe: only touched inside function bodies.
import { render } from './render.js';

// ─── Cell context menu ─────────────────────────────────────────────────────
// A quick right-click can't do anything useful on a revealed cell (nothing to
// flag) or on another player's flag (only its owner can remove it), so
// holding the click instead opens this menu: copy a shareable link to these
// coords, look up who revealed/flagged the cell, or recenter the viewport
// here — plus a couple of tutorial popups.

let ctxMenuCell = null; // { x, y } of the cell the open menu refers to
export let helpHighlightCell = null; // { x, y } outlined on the board while the help popover is open

/**
 * What a right-click on this cell should do: 'revealed' or 'foreign-flag'
 * open the hold-to-show context menu (nothing else applies), null means the
 * normal instant action still applies (flag an empty cell, or unflag your
 * own) so no menu/timer is involved at all.
 */
export function cellRightClickKind(idx) {
    if (state.revealed.has(idx)) return 'revealed';
    const flag = state.flagged.get(idx);
    if (flag && flag.username !== state.myPlayerName) return 'foreign-flag';
    return null;
}

export function hideCellContextMenu() {
    ctxMenuCell = null;
    document.getElementById('cell-context-menu')?.classList.add('hidden');
}

export function showCellContextMenu(x, y, clientX, clientY) {
    const menu = document.getElementById('cell-context-menu');
    if (!menu) return;
    hideCellHelp();
    ctxMenuCell = { x, y };

    const idx  = y * state.width + x;
    const kind = cellRightClickKind(idx);

    document.getElementById('ctx-coords').textContent = `(${x}, ${y})`;

    const username = kind === 'foreign-flag'
        ? (state.flagged.get(idx)?.username ?? null)
        : (revealedByUsername.get(idx) ?? null);
    const infoBtn = document.getElementById('ctx-player-info');
    infoBtn.dataset.username = username ?? '';
    infoBtn.classList.toggle('opacity-40', !username);

    document.getElementById('ctx-flag-wrong')?.classList.toggle('hidden', kind !== 'foreign-flag');

    // Reveal off-screen first so we can measure its size, then clamp the
    // real position into the viewport before it's actually shown.
    menu.style.left = '-9999px';
    menu.style.top  = '-9999px';
    menu.classList.remove('hidden');
    const left = Math.max(8, Math.min(clientX, window.innerWidth  - menu.offsetWidth  - 8));
    const top  = Math.max(8, Math.min(clientY, window.innerHeight - menu.offsetHeight - 8));
    menu.style.left = `${left}px`;
    menu.style.top  = `${top}px`;
}

// ── "Help me!" tutorial nudge ───────────────────────────────────────────────
// Explains what this specific revealed cell's number (or blank) means and
// what it implies about its neighbors, without ever naming a hidden cell as
// safe or mined — that's for the player to work out themselves.

/** All in-bounds neighbor [x, y] coordinates of a cell — 3 to 8 of them
 * depending on whether it's a corner, edge, or interior cell. */
function neighborCoords(x, y) {
    const coords = [];
    for (let dy = -1; dy <= 1; dy++) {
        for (let dx = -1; dx <= 1; dx++) {
            if (dx === 0 && dy === 0) continue;
            const nx = x + dx, ny = y + dy;
            if (nx >= 0 && nx < state.width && ny >= 0 && ny < state.height) coords.push([nx, ny]);
        }
    }
    return coords;
}

/** Counts a cell's neighbors by state, for the help nudge below. */
function neighborStats(x, y) {
    let flagged = 0, hiddenUnflagged = 0;
    for (const [nx, ny] of neighborCoords(x, y)) {
        const nIdx = ny * state.width + nx;
        if (state.flagged.has(nIdx)) flagged++;
        else if (!state.revealed.has(nIdx)) hiddenUnflagged++;
    }
    return { flagged, hiddenUnflagged };
}

/** A numbered cell's own unsolved "constraint": which of its neighbors are
 * still hidden-and-unflagged, and how many mines remain to be found among
 * them. Null if the cell isn't a usable clue (unrevealed, or its number is
 * hidden from this player by Fog of War). */
function cellConstraint(x, y) {
    const idx = y * state.width + x;
    if (state.mutations.includes('fog_of_war') && revealedByPid.get(idx) !== state.myPlayerId) return null;
    const count = state.revealed.get(idx);
    if (count === undefined) return null;
    const hidden = [];
    let flagged = 0;
    for (const [nx, ny] of neighborCoords(x, y)) {
        const nIdx = ny * state.width + nx;
        if (state.flagged.has(nIdx)) flagged++;
        else if (!state.revealed.has(nIdx)) hidden.push(nIdx);
    }
    return { hidden, remaining: count - flagged };
}

/**
 * Looks for the classic "subset" trick: a nearby number whose own hidden
 * neighbors are a subset (or superset) of this cell's, which pins down at
 * least one hidden cell around here as definitely safe or definitely a mine.
 * Only reports whether such a deduction exists — never which cell it points
 * to, since working that out is the point of the puzzle.
 */
function hasCrossReferenceDeduction(x, y) {
    const idx = y * state.width + x;
    const self = cellConstraint(x, y);
    if (!self || self.hidden.length === 0) return false;
    const selfSet = new Set(self.hidden);

    // Candidates: any other revealed number that shares a hidden neighbor with this cell.
    const candidates = new Set();
    for (const nIdx of self.hidden) {
        const nx = nIdx % state.width, ny = Math.floor(nIdx / state.width);
        for (const [cx, cy] of neighborCoords(nx, ny)) {
            const cIdx = cy * state.width + cx;
            if (cIdx !== idx && state.revealed.has(cIdx)) candidates.add(cIdx);
        }
    }

    for (const cIdx of candidates) {
        const cx = cIdx % state.width, cy = Math.floor(cIdx / state.width);
        const other = cellConstraint(cx, cy);
        if (!other || other.hidden.length === 0) continue;
        const otherSet = new Set(other.hidden);

        if (self.hidden.every(i => otherSet.has(i))) {
            const diffSize = other.hidden.length - self.hidden.length;
            const diffMines = other.remaining - self.remaining;
            if (diffSize > 0 && (diffMines === 0 || diffMines === diffSize)) return true;
        }
        if (other.hidden.every(i => selfSet.has(i))) {
            const diffSize = self.hidden.length - other.hidden.length;
            const diffMines = self.remaining - other.remaining;
            if (diffSize > 0 && (diffMines === 0 || diffMines === diffSize)) return true;
        }
    }
    return false;
}

function buildCellHelpText(x, y) {
    const idx = y * state.width + x;

    if (!state.revealed.has(idx)) {
        // The only flagged cells the menu opens for are other players' flags.
        const flagger = state.flagged.get(idx)?.username;
        const by = flagger ? `by ${flagger}` : 'by another player';
        return `This cell is flagged ${by}, meaning they believe it's a mine. You can't see what's actually underneath until the flag comes off or the cell gets revealed. If any of its neighbors are already revealed, compare their numbers against this flag to judge how confident it looks.`;
    }

    if (state.mutations.includes('fog_of_war') && revealedByPid.get(idx) !== state.myPlayerId) {
        return "Someone else revealed this cell, and Fog of War hides its number from you, you can only see numbers on cells you've personally opened.";
    }

    const count = state.revealed.get(idx) ?? 0;
    if (!count) {
        return "This cell has no number, which means none of its neighbors are mines, that's why they were all opened automatically along with it. Blank cells are always safe; the real puzzle starts where numbers begin to appear.";
    }

    const { flagged, hiddenUnflagged } = neighborStats(x, y);

    if (hiddenUnflagged === 0) {
        return `This cell shows ${count}, and every neighbor is already revealed or flagged. There's nothing left to work out here. Try a cell that still has hidden neighbors.`;
    }
    if (flagged === count) {
        return `This cell shows ${count}, and you've already flagged that many neighboring mines. That means every other hidden neighbor is guaranteed safe. Try chording here (both mouse buttons, or double-click) to open them all at once.`;
    }
    if (hiddenUnflagged === count - flagged) {
        return `This cell shows ${count}. You've flagged ${flagged} so far, and exactly ${hiddenUnflagged} hidden neighbor${hiddenUnflagged === 1 ? '' : 's'} remain, that means every one of them has to be a mine.`;
    }

    const base = `This cell shows ${count}, meaning that many of its neighbors are mines. ${flagged} ${flagged === 1 ? 'is' : 'are'} flagged so far, with ${hiddenUnflagged} neighbor${hiddenUnflagged === 1 ? '' : 's'} still hidden.`;
    if (hasCrossReferenceDeduction(x, y)) {
        return `${base} There does appear to be enough information near here to resolve at least part of it for certain. Compare this cell's hidden neighbors against the numbers around it and look for the overlap.`;
    }
    return `${base} Based on what's revealed so far, there isn't quite enough information here yet to be certain. You'll likely need to explore elsewhere (or make an educated guess) before this spot resolves further.`;
}

export function hideCellHelp() {
    document.getElementById('cell-help-popover')?.classList.add('hidden');
    if (helpHighlightCell) {
        helpHighlightCell = null;
        render();
    }
}

/** A player can only remove their own flag, so a wrong flag someone else
 * placed would otherwise sit there forever, permanently blocking chording on
 * that cell. Explains the game's own safety net for that instead of actually
 * judging whether this particular flag looks right or wrong. */
function buildFlagWrongText() {
    return "If this flag turns out to be wrong (the cell isn't actually a mine), the game removes it automatically 10 minutes after it was placed, so a bad flag can't block chording here forever. A flag on an actual mine never expires.";
}

function showHelpPopover(x, y, text) {
    const popover = document.getElementById('cell-help-popover');
    if (!popover) return;
    hideCellContextMenu();

    document.getElementById('cell-help-text').textContent = text;

    helpHighlightCell = { x, y };
    render();

    const cellPx    = CELL * zoom;
    const cellLeft  = x * cellPx + pan.x;
    const cellTop   = y * cellPx + pan.y;
    const cellRight = cellLeft + cellPx;
    const cellMidY  = cellTop + cellPx / 2;
    const GAP = 14; // gap between the cell and the popover, so the cell stays visible

    // Reveal off-screen first so we can measure its size before positioning it.
    popover.style.left = '-9999px';
    popover.style.top  = '-9999px';
    popover.classList.remove('hidden');
    const w = popover.offsetWidth;
    const h = popover.offsetHeight;

    // Sit just to the right of the cell by default; flip to the left if that
    // would run off the edge of the screen.
    let left = cellRight + GAP;
    if (left + w + 8 > window.innerWidth) left = cellLeft - GAP - w;
    left = Math.max(8, Math.min(left, window.innerWidth - w - 8));

    const top = Math.max(8, Math.min(cellMidY - h / 2, window.innerHeight - h - 8));

    popover.style.left = `${left}px`;
    popover.style.top  = `${top}px`;
}

export function showCellHelp(x, y) {
    showHelpPopover(x, y, buildCellHelpText(x, y));
}

export function showFlagWrongHelp(x, y) {
    showHelpPopover(x, y, buildFlagWrongText());
}

export function setupCellContextMenu() {
    const menu = document.getElementById('cell-context-menu');
    if (!menu) return;

    document.getElementById('ctx-copy-url')?.addEventListener('click', () => {
        if (!ctxMenuCell) return;
        const url = new URL(window.location.href);
        url.search = '';
        url.hash = '';
        url.searchParams.set('x', ctxMenuCell.x);
        url.searchParams.set('y', ctxMenuCell.y);
        navigator.clipboard.writeText(url.toString()).then(() => showToast('🔗 Link copied!'));
        hideCellContextMenu();
    });

    document.getElementById('ctx-player-info')?.addEventListener('click', (e) => {
        const username = e.currentTarget.dataset.username;
        if (username) window.location.href = `/player/${encodeURIComponent(username)}`;
        else showToast('No player info for this cell');
        hideCellContextMenu();
    });

    document.getElementById('ctx-center-here')?.addEventListener('click', () => {
        if (ctxMenuCell) gotoCell(ctxMenuCell.x, ctxMenuCell.y);
        hideCellContextMenu();
    });

    document.getElementById('ctx-help-me')?.addEventListener('click', (e) => {
        // Stop this click from also reaching the document-level "click
        // outside closes it" listener below, which would otherwise see the
        // popover we just opened as an outside click and immediately hide it.
        e.stopPropagation();
        if (!ctxMenuCell) return;
        showCellHelp(ctxMenuCell.x, ctxMenuCell.y);
    });

    document.getElementById('ctx-flag-wrong')?.addEventListener('click', (e) => {
        e.stopPropagation(); // see the ctx-help-me handler above
        if (!ctxMenuCell) return;
        showFlagWrongHelp(ctxMenuCell.x, ctxMenuCell.y);
    });

    document.getElementById('cell-help-close')?.addEventListener('click', hideCellHelp);

    document.addEventListener('click', (e) => {
        if (!menu.classList.contains('hidden') && !menu.contains(e.target)) hideCellContextMenu();
        const help = document.getElementById('cell-help-popover');
        if (help && !help.classList.contains('hidden') && !help.contains(e.target)) hideCellHelp();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { hideCellContextMenu(); hideCellHelp(); }
    });
    window.addEventListener('blur', () => { hideCellContextMenu(); hideCellHelp(); });
    window.addEventListener('resize', () => { hideCellContextMenu(); hideCellHelp(); });
    canvas.addEventListener('wheel', () => { hideCellContextMenu(); hideCellHelp(); }, { passive: true });
}
