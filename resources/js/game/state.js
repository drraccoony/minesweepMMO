// ─── Game state ───────────────────────────────────────────────────────────────

export const state = {
    width:          200,
    height:         100,
    mineCount:      3600,
    status:         'new',         // new | playing | won
    revealed:       new Map(),     // idx → adjacentCount (0–8)
    flagged:        new Map(),     // idx → {color, username}
    detonations:    new Map(),     // idx → expiry timestamp ms  (flash effects)
    myPlayerId:     null,          // assigned after player joins/rejoins
    myTimeoutUntil: null,          // Unix seconds — null when not timed out
    myPlayerName:   null,          // display username
    myPlayerColor:  '#3b82f6',     // player's chosen colour
    cursors:        new Map(),     // playerId → {cx, cy, color, username, lastSeen}
    isSpectating:   false,         // true after the user chose "Just spectate"
    isFlagMode:     false,         // true when taps flag instead of reveal (mobile toggle)
    detonatedFlags: new Set(),     // idx of cells that are permanently flagged mine hits
    isAdmin:        false,         // true when an admin session cookie is present
    chordingEnabled: true,         // toggled by admin; prevents/allows chording
    mutations: [],                 // active mutation keys for the current public game
    myScore:        0,             // score for the current game
    myLifetimeScore: 0,            // cumulative score across all games
    myRevealScore:  0,             // cells+milestone pts only (excludes end-game flag bonus)
    winFlagBonus:   null,          // null = unknown; number = pts from valid flags at game end
    roomName:       null,          // this private room's display name, if the owner set one
};

// ─── Routing ─────────────────────────────────────────────────────────────────
/** Base path for all game API calls. '/game' for the public board, '/room/{slug}' for private rooms. */
export const API_PREFIX = window.ROOM_SLUG ? `/room/${window.ROOM_SLUG}` : '/game';

// 'won' = board fully cleared; 'ended' = the room owner ended the game early.
export function isGameOver() {
    return state.status === 'won' || state.status === 'ended';
}

export function isTimedOut() {
    return state.myTimeoutUntil !== null && state.myTimeoutUntil > Date.now() / 1000;
}
