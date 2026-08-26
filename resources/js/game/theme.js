// Circular with render.js is safe here: both only touch each other's exports
// inside function bodies, never at module-evaluation time.
import { render } from './render.js';

// ─── Colours ─────────────────────────────────────────────────────────────────

export const PALETTE_MODERN = {
    bg:          '#0f172a',
    unrevealed:  '#334155',
    unrevBorder: '#475569',
    revealed:    '#e2e8f0',
    revBorder:   '#cbd5e0',
    flagBg:      '#7f1d1d',
    detonated:   '#ef4444',
    numbers: [
        null,
        '#2563eb',  // 1
        '#16a34a',  // 2
        '#dc2626',  // 3
        '#7c3aed',  // 4
        '#9a3412',  // 5
        '#0891b2',  // 6
        '#0f172a',  // 7
        '#64748b',  // 8
    ],
};

// A dark board where unrevealed cells carry a soft diagonal highlight (light
// corner fading to a deeper tone) and revealed cells sit flatter and darker,
// inverting PALETTE_MODERN's light-revealed/dark-unrevealed relationship.
export const PALETTE_MIDNIGHT = {
    bg:           '#0a0f1f',
    unrevealed:   '#29365a',
    unrevealedHi: '#3a4a78',
    unrevBorder:  '#4a5b8c',
    revealed:     '#141b30',
    revBorder:    '#232c4a',
    flagBg:       '#7a2622',
    detonated:    '#ff5b50',
    numbers: [
        null,
        '#5b8dff',  // 1
        '#34c37c',  // 2
        '#ff6b60',  // 3
        '#a98cff',  // 4
        '#f2b155',  // 5
        '#2dd4c8',  // 6
        '#f4f6fd',  // 7
        '#94a3b8',  // 8
    ],
};

// Matches the original Windows Minesweeper's gray/beveled look and number colors.
export const PALETTE_CLASSIC = {
    bg:          '#808080',
    unrevealed:  '#c0c0c0',
    unrevBorder: '#808080',
    revealed:    '#c0c0c0',
    revBorder:   '#808080',
    flagBg:      '#c0c0c0',
    detonated:   '#ff0000',
    numbers: [
        null,
        '#0000ff',  // 1
        '#008000',  // 2
        '#ff0000',  // 3
        '#000080',  // 4
        '#800000',  // 5
        '#008080',  // 6
        '#000000',  // 7
        '#808080',  // 8
    ],
};

// Active board palette; swapped by setIconTheme(). Kept as `C` since every
// render call site below already reads C.<field> directly.
export let C = PALETTE_MODERN;

// ─── Gameboard theme (icons + colors) ─────────────────────────────────────────

const ICON_THEME_KEY = 'minesweeper_icon_theme';
let iconTheme = 'classic';

// Each theme bundles an icon set with a board color palette.
export const THEMES = {
    classic:     { icons: 'emoji',  palette: PALETTE_MODERN },
    fontawesome: { icons: 'fa',     palette: PALETTE_MODERN },
    windows:     { icons: 'sprite', palette: PALETTE_CLASSIC },
    midnight:    { icons: 'emoji',  palette: PALETTE_MIDNIGHT },
};

// Board glyphs per icon set. "emoji" draws the emoji as before; "fa" draws a Font
// Awesome solid glyph (its private-use-area codepoint) in a matching color, since
// unlike color emoji, FA glyphs are painted with the canvas fill color. "sprite" is
// drawn from scratch with canvas primitives below — an original vector recreation
// of the classic mine/flag look, not a copy of any existing artwork.
export const BOARD_ICONS = {
    flag:      { emoji: '🚩', fa: '\uf024', faColor: '#ffffff' },
    explosion: { emoji: '💥', fa: '\ue4e9', faColor: '#ef4444' },
};

// Original vector recreation of a classic spiky mine: a black ball with 8 radiating
// spikes and a small highlight dot, sized relative to the cell.
function drawClassicMineSprite(ctx, x, y, size) {
    const r = size * 0.28;

    ctx.strokeStyle = '#000000';
    ctx.lineWidth = Math.max(1, size * 0.09);
    ctx.lineCap = 'round';
    for (let i = 0; i < 8; i++) {
        const a = (i / 8) * Math.PI * 2;
        ctx.beginPath();
        ctx.moveTo(x + Math.cos(a) * r * 0.75, y + Math.sin(a) * r * 0.75);
        ctx.lineTo(x + Math.cos(a) * r * 1.7,  y + Math.sin(a) * r * 1.7);
        ctx.stroke();
    }

    ctx.fillStyle = '#000000';
    ctx.beginPath();
    ctx.arc(x, y, r, 0, Math.PI * 2);
    ctx.fill();

    ctx.fillStyle = '#ffffff';
    ctx.beginPath();
    ctx.arc(x - r * 0.35, y - r * 0.35, r * 0.22, 0, Math.PI * 2);
    ctx.fill();
}

// Original vector recreation of a classic red flag on a black pole and base.
function drawClassicFlagSprite(ctx, x, y, size) {
    const poleX  = x - size * 0.08;
    const top    = y - size * 0.32;
    const bottom = y + size * 0.32;

    ctx.strokeStyle = '#000000';
    ctx.lineWidth = Math.max(1, size * 0.07);
    ctx.lineCap = 'butt';
    ctx.beginPath();
    ctx.moveTo(poleX, top);
    ctx.lineTo(poleX, bottom);
    ctx.stroke();

    ctx.fillStyle = '#ef4444';
    ctx.beginPath();
    ctx.moveTo(poleX, top);
    ctx.lineTo(poleX + size * 0.4, top + size * 0.16);
    ctx.lineTo(poleX, top + size * 0.32);
    ctx.closePath();
    ctx.fill();

    ctx.strokeStyle = '#000000';
    ctx.lineWidth = Math.max(1, size * 0.1);
    ctx.beginPath();
    ctx.moveTo(poleX - size * 0.18, bottom);
    ctx.lineTo(poleX + size * 0.18, bottom);
    ctx.stroke();
}

// Draws a themed board icon (flag / mine) centered at (x, y) at the given size.
export function drawBoardIcon(ctx, name, x, y, size) {
    const def = BOARD_ICONS[name];
    if (!def) return;
    const iconSet = THEMES[iconTheme].icons;
    if (iconSet === 'fa') {
        ctx.font = `900 ${size}px "Font Awesome 7 Free"`;
        ctx.fillStyle = def.faColor;
        ctx.fillText(def.fa, x, y);
    } else if (iconSet === 'sprite') {
        if (name === 'flag') {
            drawClassicFlagSprite(ctx, x, y, size);
        } else {
            drawClassicMineSprite(ctx, x, y, size);
        }
    } else {
        ctx.font = `${size}px sans-serif`;
        ctx.fillText(def.emoji, x, y);
    }
}

export function setIconTheme(theme) {
    iconTheme = THEMES[theme] ? theme : 'classic';
    C = THEMES[iconTheme].palette;
    localStorage.setItem(ICON_THEME_KEY, iconTheme);

    document.querySelectorAll('.icon-theme-option').forEach(btn => {
        const selected = btn.dataset.theme === iconTheme;
        btn.classList.toggle('border-emerald-500', selected);
        btn.classList.toggle('bg-slate-700',        selected);
        btn.classList.toggle('text-white',          selected);
        btn.classList.toggle('border-slate-600',    !selected);
        btn.classList.toggle('text-slate-400',      !selected);
    });

    render();

    // Canvas text doesn't repaint itself once a webfont finishes loading, so force
    // one more render when the Font Awesome font becomes available.
    if (THEMES[iconTheme].icons === 'fa' && document.fonts?.load) {
        document.fonts.load('900 32px "Font Awesome 7 Free"').then(() => render());
    }
}

export function loadIconThemeSetting() {
    const raw = localStorage.getItem(ICON_THEME_KEY);
    setIconTheme(THEMES[raw] ? raw : 'classic');
}

export function setupIconThemePicker() {
    document.querySelectorAll('.icon-theme-option').forEach(btn => {
        btn.addEventListener('click', () => setIconTheme(btn.dataset.theme));
    });
}
