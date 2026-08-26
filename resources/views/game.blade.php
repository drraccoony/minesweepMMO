<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="A large multiplayer online Minesweeper. Join others and sweep the board together!">
    <title>Minesweep Online</title>

    {{-- PWA --}}
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#0f172a">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Minesweep Online">
    <link rel="apple-touch-icon" href="/images/icons/icon-192.png">

    {{-- OpenGraph / Social --}}
    <meta property="og:title" content="Minesweep Online">
    <meta property="og:description" content="A large multiplayer online Minesweeper. Join others and sweep the board together!">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ asset('images/thumb2.png') }}">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="1280">
    <meta property="og:image:height" content="640">

    {{-- Twitter / X card --}}
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Minesweep Online">
    <meta name="twitter:description" content="A large multiplayer online Minesweeper. Join others and sweep the board together!">
    <meta name="twitter:image" content="{{ asset('images/thumb2.png') }}">
    <meta property="twitter:url" content="{{ url('/') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    <script>window.GAME_ZOOM_MIN = {{ $zoomMin }};window.GAME_ZOOM_MAX = {{ $zoomMax }};window.GAME_CURSOR_INTERVAL = {{ $cursorInterval }};window.GAME_CURSOR_TTL = {{ $cursorTtl }};window.GAME_IDLE_TIMEOUT = {{ $idleTimeout }};window.ROOM_SLUG = @json($roomSlug ?? null);window.BOARD_CHANNEL = @json($boardChannel ?? 'game');window.MUTATION_DEFS = @json(config('game.mutations'));window.ANNOUNCEMENT = @json($announcement ?? null);window.ACHIEVEMENTS_UNLOCKED = @json($unlockedAchievements ?? []);window.MY_GRAVATAR_URL = @json($myGravatar ?? null);window.IS_ROOM_OWNER = @json($isRoomOwner ?? false);</script>
    <style>
        @media (max-width: 639px) {
            .feed { max-width: min(180px, calc(50vw - 1.5rem)) !important; gap: 2px !important; }
        }
    </style>
</head>
<body class="overflow-hidden bg-slate-900 text-slate-100 select-none">

    {{-- Game canvas --}}
    <canvas id="game-canvas" class="block touch-none"></canvas>

    {{-- Board loading state — shown until the initial board fetch resolves --}}
    <div id="board-loading"
         class="fixed inset-0 z-30 flex flex-col items-center justify-center gap-3 bg-slate-900">
        <div id="board-loading-bar-track" class="relative w-48 h-1.5 rounded-full bg-slate-700 overflow-hidden">
            <div id="board-loading-bar-fill" class="indeterminate absolute inset-y-0 left-0 w-0 rounded-full bg-emerald-400"></div>
        </div>
        <p id="board-loading-text" class="text-slate-400 text-sm font-mono tracking-wide">Loading board…</p>
    </div>

    {{-- HUD --}}
    <div id="hud" class="fixed top-0 inset-x-0 flex items-center gap-1.5 sm:gap-3 px-2 sm:px-4 py-2 bg-slate-900/90 backdrop-blur-xs border-b border-slate-700 text-sm font-mono z-20">
        <span class="hidden sm:inline font-bold text-base text-emerald-400 shrink-0">MinesweepOnline</span>
        <span id="hud-status"  class="hidden sm:inline text-slate-300 truncate min-w-0">Loading…</span>
        <span id="hud-cells"   class="text-slate-400 opacity-0 hidden sm:inline shrink-0"></span>
        <span id="hud-flags"   class="text-slate-400 opacity-0 hidden md:inline shrink-0"></span>
        {{-- Mutation pill — populated by JS, only visible for public game --}}
        <button id="hud-mutations" class="hidden items-center gap-1 shrink-0 text-xs border px-2 py-0.5 rounded-full whitespace-nowrap font-sans text-purple-300 border-purple-700/60 bg-purple-950/70 hover:bg-purple-900/70 transition" type="button"></button>
        <div class="ml-auto flex items-center gap-1 sm:gap-2 shrink-0">
            {{-- Score display — hidden until player is registered --}}
            <span id="hud-score"
                class="hidden text-base sm:text-lg font-mono text-emerald-400 shrink-0 tabular-nums cursor-pointer select-none"
                title="Click for score breakdown">
            </span>
            {{-- Private room indicator — shown when on a private room URL --}}
            @if(!empty($roomSlug))
            <span class="text-xs bg-slate-700 text-slate-300 px-2 py-0.5 rounded-full shrink-0 select-none max-w-[40vw] sm:max-w-none truncate">
                <i class="fa-solid fa-lock"></i><span id="hud-room-name" class="hidden sm:inline">{{ $roomName ? ' '.$roomName : ' Private Room' }}</span>
            </span>
            @endif
            {{-- Action icons — collapse into a dropdown menu on mobile --}}
            <div id="more-menu-wrapper" class="relative sm:contents">
                {{-- Mobile trigger --}}
                <button id="btn-more" type="button"
                    class="sm:hidden w-7 h-7 rounded-full flex items-center justify-center text-slate-400 hover:text-white hover:bg-slate-700 transition text-sm shrink-0"
                    title="More actions" aria-haspopup="true" aria-expanded="false">
                    <i class="fa-solid fa-ellipsis-vertical"></i>
                </button>

                {{-- Dropdown panel on mobile; transparent wrapper (buttons render inline) from sm: up --}}
                <div id="more-menu"
                     class="hidden sm:contents absolute right-0 top-full mt-2 w-56 bg-slate-800 border border-slate-600 rounded-xl shadow-2xl py-1.5 z-30">
                    {{-- Create private game button — hidden until player is logged in; not shown inside a room --}}
                    @if(empty($roomSlug))
                    <button id="btn-create-room"
                        class="hidden w-full sm:w-7 h-9 sm:h-7 sm:rounded-full rounded-lg flex items-center gap-2.5 sm:justify-center px-3 sm:px-0 text-slate-300 sm:text-slate-400 hover:bg-slate-700 hover:text-white transition text-sm shrink-0"
                        title="Create private game">
                        <i class="fa-solid fa-lock w-4 sm:w-auto text-center"></i>
                        <span class="sm:hidden">Create private game</span>
                    </button>
                    @endif
                    {{-- Territory heatmap toggle --}}
                    <button id="btn-heatmap"
                        class="w-full sm:w-7 h-9 sm:h-7 sm:rounded-full rounded-lg flex items-center gap-2.5 sm:justify-center px-3 sm:px-0 text-slate-300 sm:text-slate-400 hover:bg-slate-700 hover:text-white transition text-sm shrink-0"
                        title="Territory heatmap">
                        <i class="fa-solid fa-table-cells w-4 sm:w-auto text-center"></i>
                        <span class="sm:hidden">Territory heatmap</span>
                    </button>
                    {{-- Players button --}}
                    <button id="btn-players"
                        class="w-full sm:w-7 h-9 sm:h-7 sm:rounded-full rounded-lg flex items-center gap-2.5 sm:justify-center px-3 sm:px-0 text-slate-300 sm:text-slate-400 hover:bg-slate-700 hover:text-white transition text-sm shrink-0"
                        title="Active players">
                        <i class="fa-solid fa-users w-4 sm:w-auto text-center"></i>
                        <span class="sm:hidden">Active players</span>
                    </button>
                    {{-- Help button --}}
                    <button id="btn-help"
                        class="w-full sm:w-7 h-9 sm:h-7 sm:rounded-full rounded-lg flex items-center gap-2.5 sm:justify-center px-3 sm:px-0 text-slate-300 sm:text-slate-400 hover:bg-slate-700 hover:text-white transition text-sm sm:font-bold shrink-0"
                        title="How to play">
                        <i class="fa-solid fa-question w-4 sm:w-auto text-center"></i>
                        <span class="sm:hidden">How to play</span>
                    </button>
                    {{-- Room owner controls — only shown to the player who created this private room --}}
                    @if($isRoomOwner ?? false)
                    <button id="btn-room-owner"
                        class="w-full sm:w-7 h-9 sm:h-7 sm:rounded-full rounded-lg flex items-center gap-2.5 sm:justify-center px-3 sm:px-0 text-amber-300 hover:bg-slate-700 hover:text-amber-200 transition text-sm shrink-0"
                        title="Room controls">
                        <i class="fa-solid fa-crown w-4 sm:w-auto text-center"></i>
                        <span class="sm:hidden">Room controls</span>
                    </button>
                    @endif
                </div>
            </div>
            {{-- Player avatar button — hidden until player is registered --}}
            <button id="player-avatar-btn"
                class="hidden relative overflow-hidden w-8 h-8 rounded-full flex items-center justify-center text-white font-bold text-sm ring-2 ring-slate-600 hover:ring-white transition shrink-0"
                title="Your profile">
                ?
            </button>
            <button id="btn-join-from-spectate"
                class="hidden px-3 py-1 rounded bg-emerald-700 hover:bg-emerald-600 active:bg-emerald-800 text-white font-semibold transition text-xs shrink-0">
                Join
            </button>
        </div>
    </div>

    {{-- Connection status banner — shown when the live-update connection drops --}}
    <div id="connection-banner"
         class="hidden fixed inset-x-0 z-20 flex items-center justify-center gap-2 px-4 py-1.5
                bg-amber-900/95 border-b border-amber-700 text-amber-100 text-xs sm:text-sm text-center"
         style="top: 48px;">
        <i class="fa-solid fa-triangle-exclamation shrink-0"></i>
        <span>Having trouble connecting to live updates. The board may be out of date. Reconnecting…</span>
    </div>

    {{-- Action feed — top-left, below HUD --}}
    <div id="action-feed"
         class="feed fixed left-4 z-10 flex flex-col gap-1 pointer-events-none"
         style="top: 48px; max-width: min(260px, calc(100vw - 2rem));"
         aria-live="polite" aria-label="Action feed">
    </div>

    {{-- Tip bar (+ announcement bar stacked above it) --}}
    <div class="fixed bottom-0 inset-x-0 flex flex-col items-center gap-1.5 pb-2 pointer-events-none z-10">
        <button id="announcement-bar" type="button"
            class="hidden pointer-events-auto max-w-[92vw] sm:max-w-md items-center gap-2 text-xs text-slate-200
                   bg-slate-800/90 hover:bg-slate-700/90 border border-slate-600 px-3 py-1.5 rounded-full transition">
            <i class="fa-solid fa-bullhorn text-amber-400 shrink-0"></i>
            <span id="announcement-excerpt" class="font-semibold truncate"></span>
            <span id="announcement-countdown" class="font-mono text-emerald-400 shrink-0 tabular-nums"></span>
        </button>
        <span id="tip-bar" class="text-xs text-slate-500 bg-slate-900/60 px-3 py-1 rounded-full">
            Left-click: reveal &nbsp;·&nbsp; Right-click: flag &nbsp;·&nbsp; Drag: pan &nbsp;·&nbsp; Scroll: zoom
        </span>
    </div>

    {{-- Announcement modal --}}
    <div id="announcement-modal"
         class="hidden fixed inset-0 z-40 flex items-center justify-center bg-black/50 backdrop-blur-sm">
        <div class="bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl w-full max-w-sm mx-4 p-6">
            <div class="flex items-start justify-between gap-3 mb-4">
                <div class="min-w-0">
                    <p class="text-xs text-amber-400 uppercase tracking-wide mb-0.5 flex items-center gap-1.5">
                        <i class="fa-solid fa-bullhorn"></i> Announcement
                    </p>
                    <h2 id="announcement-modal-title" class="text-xl font-bold text-white truncate"></h2>
                </div>
                <button id="btn-announcement-modal-close"
                    class="w-8 h-8 flex items-center justify-center rounded-full text-slate-400 hover:text-white hover:bg-slate-700 transition text-xl leading-none shrink-0">
                    &times;
                </button>
            </div>
            <div id="announcement-modal-body" class="md-content text-sm text-slate-200 leading-relaxed mb-5"></div>
            <div class="bg-slate-900 rounded-xl p-4 text-center">
                <p id="announcement-modal-countdown" class="text-2xl font-mono font-bold text-emerald-400 tabular-nums"></p>
                <p id="announcement-modal-target" class="text-xs text-slate-500 mt-1"></p>
            </div>
            <p id="announcement-modal-lock-note" class="hidden text-xs text-amber-400 mt-3 items-center gap-1.5">
                <i class="fa-solid fa-lock"></i> The gameboard is locked until this event starts.
            </p>
        </div>
    </div>

    {{-- Idle / "Are you still there?" modal --}}
    <div id="idle-modal"
         class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/70 backdrop-blur-sm">
        <div class="bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl w-full max-w-sm mx-4 p-6 text-center">
            <div class="text-4xl mb-3">💤</div>
            <h2 class="text-xl font-bold text-white mb-2">Are you still there?</h2>
            <p class="text-slate-400 text-sm mb-6">
                You've been idle for a while, so we disconnected your live connection to free up a spot for other players.
            </p>
            <button id="btn-idle-im-here"
                class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 active:bg-emerald-700 text-white font-bold transition">
                I'm here!
            </button>
        </div>
    </div>

    {{-- Server full modal — shown when Reverb rejects the connection over its connection quota --}}
    <div id="server-full-modal"
         class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/70 backdrop-blur-sm">
        <div class="bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl w-full max-w-sm mx-4 p-6 text-center">
            <div class="text-4xl mb-3">🚦</div>
            <h2 class="text-xl font-bold text-white mb-2">Server is full</h2>
            <p class="text-slate-400 text-sm mb-4">
                All player slots are taken right now. We'll keep trying to find you an open spot.
            </p>
            <p class="text-sm text-slate-500">
                Retrying in <span id="server-full-countdown" class="text-emerald-400 font-mono font-bold tabular-nums">10</span>s…
            </p>
        </div>
    </div>

    {{-- Flag mode toggle — shown on touch devices via JS --}}
    <button id="btn-flag-mode"
        class="hidden fixed bottom-10 right-4 z-10 w-12 h-12 rounded-full flex items-center justify-center text-2xl bg-slate-700/80 backdrop-blur border-2 border-transparent shadow-lg transition active:scale-95 select-none"
        aria-label="Toggle flag mode"
        aria-pressed="false"
        title="Flag mode — tap cells to flag/unflag">
        🚩
    </button>

    {{-- Flag hover tooltip (sits just below the top navbar) --}}
    <div id="flag-tooltip"
         class="hidden fixed bottom-15 inset-x-0 flex justify-center pt-2 pointer-events-none z-10">
        <span class="text-xs text-white bg-slate-900/90 px-3 py-1 rounded-md flex items-center gap-2">
            <span id="flag-tooltip-dot" class="inline-block w-2.5 h-2.5 rounded-full shrink-0"></span>
            <span id="flag-tooltip-label">🚩 Flagged by</span> <strong id="flag-tooltip-name" class="font-semibold ml-0.5"></strong>
            <span id="flag-tooltip-time" class="text-slate-400 hidden"></span>
        </span>
    </div>

    {{-- Cell context menu — right-click (and hold) a revealed cell, or another
         player's flag, since a quick right-click can't flag/unflag either --}}
    <div id="cell-context-menu"
         class="hidden fixed z-50 w-56 bg-slate-800 border border-slate-600 rounded-lg shadow-2xl py-1 text-sm select-none">
        <div id="ctx-coords" class="px-3 py-1.5 text-xs text-slate-500 font-mono border-b border-slate-700 mb-1"></div>
        <button type="button" id="ctx-copy-url"
            class="w-full text-left px-3 py-2 text-slate-200 hover:bg-slate-700 transition flex items-center gap-2.5">
            <i class="fa-solid fa-link w-4 text-slate-400"></i> Copy URL of these coords
        </button>
        <button type="button" id="ctx-player-info"
            class="w-full text-left px-3 py-2 text-slate-200 hover:bg-slate-700 transition flex items-center gap-2.5">
            <i class="fa-solid fa-user w-4 text-slate-400"></i> Player Info
        </button>
        <button type="button" id="ctx-center-here"
            class="w-full text-left px-3 py-2 text-slate-200 hover:bg-slate-700 transition flex items-center gap-2.5">
            <i class="fa-solid fa-crosshairs w-4 text-slate-400"></i> Center here
        </button>
        <div class="border-t border-slate-700 my-1"></div>
        <button type="button" id="ctx-flag-wrong"
            class="hidden w-full text-left px-3 py-2 text-amber-400 hover:bg-slate-700 transition flex items-center gap-2.5">
            <i class="fa-solid fa-flag w-4"></i> This flag is wrong!
        </button>
        <button type="button" id="ctx-help-me"
            class="w-full text-left px-3 py-2 text-emerald-400 hover:bg-slate-700 transition flex items-center gap-2.5">
            <i class="fa-solid fa-lightbulb w-4"></i> Help me!
        </button>
    </div>

    {{-- "Help me!" tutorial nudge — a contextual hint about the cell, never the answer --}}
    <div id="cell-help-popover"
         class="hidden fixed z-50 w-72 bg-slate-800 border border-slate-600 rounded-lg shadow-2xl p-4 text-sm">
        <div class="flex items-center justify-between mb-2">
            <span class="font-semibold text-emerald-400 flex items-center gap-1.5">
                <i class="fa-solid fa-lightbulb"></i> Help
            </span>
            <button type="button" id="cell-help-close"
                class="w-6 h-6 flex items-center justify-center rounded-full text-slate-400 hover:text-white hover:bg-slate-700 transition text-lg leading-none">
                &times;
            </button>
        </div>
        <p id="cell-help-text" class="text-slate-300 leading-relaxed"></p>
    </div>

    {{-- Mini-map --}}
    <canvas id="minimap"
            class="fixed right-4 z-10 rounded border border-slate-700 cursor-crosshair shadow-sm"
            style="top: 48px; image-rendering: pixelated; opacity: 0.7; transition: opacity 0.2s;"
            onmouseenter="this.style.opacity='1'"
            onmouseleave="this.style.opacity='0.7'"
            title="Mini-map — click or drag to pan"></canvas>
    {{-- Mini-map coordinate HUD --}}
    <div id="minimap-hud"
         class="fixed right-4 z-10 font-mono text-xs text-slate-300"
         style="top: 168px; width: 200px;">
        {{-- Current centre coordinates --}}
        <div class="bg-slate-900/85 border border-slate-700 rounded px-2 py-1 flex items-center justify-between">
            <span class="text-slate-500 mr-1">📍</span>
            <span class="text-slate-400">X</span>
            <span id="mm-coord-x" class="text-emerald-400 w-12 text-right">—</span>
            <span class="text-slate-400 ml-2">Y</span>
            <span id="mm-coord-y" class="text-emerald-400 w-12 text-right">—</span>
        </div>
        {{-- Jump to coordinates --}}
        <form id="mm-goto-form"
              class="mt-1 bg-slate-900/85 border border-slate-700 rounded px-2 py-1 flex items-center gap-1"
              onsubmit="return false;">
            <span class="text-slate-500 shrink-0"></span>
            <input id="mm-goto-x" type="number" placeholder="X"
                   class="w-16 bg-slate-800 border border-slate-600 rounded px-1 py-0.5 text-white text-xs
                          focus:outline-none focus:border-emerald-500"
                   min="0">
            <input id="mm-goto-y" type="number" placeholder="Y"
                   class="w-16 bg-slate-800 border border-slate-600 rounded px-1 py-0.5 text-white text-xs
                          focus:outline-none focus:border-emerald-500"
                   min="0">
            <button type="submit"
                    class="ml-auto shrink-0 px-2 py-0.5 rounded bg-emerald-700 hover:bg-emerald-600
                           active:bg-emerald-800 text-white text-xs font-semibold transition">
                Go
            </button>
        </form>
    </div>
    {{-- Score breakdown panel — shown when clicking the HUD score --}}
    <div id="score-panel"
         class="hidden fixed right-4 z-50 w-72 bg-slate-900 border border-slate-700 rounded-xl shadow-2xl p-4 text-sm"
         style="top: 48px;">

        {{-- How it works --}}
        <div class="text-xs text-slate-500 uppercase tracking-wide mb-2">How scoring works</div>
        <div class="space-y-0.5 text-xs text-slate-500 mb-4">
            <div>+1 pt per cell revealed</div>
            <div>+3 bonus every 5 cells cleared</div>
            <div id="sp-mine-penalty">−3 pts per mine hit</div>
            <div>+1 per valid flag at game end</div>
        </div>

        {{-- This game breakdown --}}
        <div class="border-t border-slate-700 pt-3 space-y-1.5">
            <div class="text-xs text-slate-500 uppercase tracking-wide mb-2">This game</div>
            <div class="flex justify-between">
                <span class="text-slate-400">Cells &amp; bonuses</span>
                <span id="sp-reveal" class="font-mono text-slate-200 tabular-nums"></span>
            </div>
            <div id="sp-mines-row" class="flex justify-between">
                <span class="text-slate-400">Mine hits</span>
                <span id="sp-mines" class="font-mono text-red-400 tabular-nums"></span>
            </div>
            <div class="flex justify-between font-semibold border-t border-slate-700 pt-1.5">
                <span class="text-white">Score</span>
                <span id="sp-score" class="font-mono tabular-nums"></span>
            </div>
        </div>

        {{-- Pending flags --}}
        <div id="sp-flags-row" class="border-t border-slate-700 pt-3 mt-3">
            <div class="flex justify-between items-baseline">
                <span class="text-slate-400">Mines Flagged</span>
                <span id="sp-flags" class="font-mono text-amber-400 tabular-nums"></span>
            </div>
            <div class="text-xs text-slate-600 mt-0.5">Approximate count. Exact value revealed at game end.</div>
        </div>

        {{-- Lifetime --}}
        <div class="border-t border-slate-700 pt-3 mt-3 flex justify-between">
            <span class="text-slate-400">Lifetime score</span>
            <span id="sp-lifetime" class="font-mono text-slate-300 tabular-nums"></span>
        </div>
    </div>

    {{-- Win banner — small persistent pill shown when board is cleared --}}
    <div id="win-banner"
         class="hidden fixed left-1/2 -translate-x-1/2 z-20 pointer-events-none"
         style="top: 56px;">
        <div class="bg-emerald-950/95 backdrop-blur border border-emerald-700 rounded-full px-5 py-2 shadow-lg flex items-center gap-3 whitespace-nowrap">
            <span class="text-emerald-300 font-bold text-sm">🎉 Board Cleared!</span>
            <span class="text-emerald-600 text-xs">A game admin may start a new game soon.</span>
        </div>
    </div>

    {{-- Win summary modal — shown once on game end, dismissable --}}
    <div id="win-summary"
         class="hidden fixed inset-0 flex items-center justify-center bg-black/70 backdrop-blur-sm z-40">
        <div id="win-summary-card"
             class="bg-slate-900 border border-emerald-800 rounded-2xl shadow-2xl p-8 max-w-xs w-full mx-4">
            <div class="text-center mb-6">
                <div class="text-5xl mb-3">🎉</div>
                <h2 class="text-xl font-bold text-emerald-300">Board Cleared!</h2>
            </div>
            {{-- Score breakdown, shown only for logged-in players with tracking data --}}
            <div id="win-score-breakdown" class="hidden mb-6">
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between">
                        <span class="text-slate-400">Cells revealed</span>
                        <span id="win-reveal-pts" class="font-mono text-slate-200 tabular-nums"></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-400">Flagged mines</span>
                        <span id="win-flag-pts" class="font-mono text-slate-200 tabular-nums"></span>
                    </div>
                    <div class="border-t border-slate-700 pt-2 flex justify-between font-semibold">
                        <span class="text-white">Final Score</span>
                        <span id="win-total-pts" class="font-mono text-emerald-400 tabular-nums text-base"></span>
                    </div>
                </div>
            </div>
            <p class="text-center text-slate-500 text-xs">An admin may start a new game soon.</p>
            <p class="text-center text-slate-600 text-xs mt-1">Click anywhere to dismiss</p>
        </div>
    </div>

    {{-- Create Private Game modal --}}
    @if(empty($roomSlug))
    <div id="create-room-overlay"
         class="hidden fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex items-center justify-center">
        <div class="bg-slate-800 border border-slate-600 rounded-xl p-6 w-full max-w-md mx-4 space-y-4">
            <h2 class="text-lg font-bold text-white">Private Games</h2>
            <p class="text-xs text-slate-500">
                <i class="fa-solid fa-circle-info"></i>
                Achievements can't be earned in private rooms, Only in the public game.
            </p>

            {{-- Previous rooms list — populated by JS --}}
            <div id="room-list-section" class="hidden space-y-2">
                <div class="text-xs text-slate-500 uppercase tracking-wide">Your rooms</div>
                <div id="room-list" class="space-y-1.5 max-h-52 overflow-y-auto pr-0.5"></div>
                {{-- Empty state — shown when the player has no private rooms yet --}}
                <div id="room-list-empty" class="hidden flex-col items-center gap-1.5 py-4 text-center">
                    <i class="fa-solid fa-lock text-slate-600 text-lg"></i>
                    <p class="text-sm text-slate-400">No private games yet</p>
                    <p class="text-xs text-slate-600">Create one below to play with friends.</p>
                </div>
                <div class="border-t border-slate-700"></div>
            </div>

            {{-- Form step --}}
            <div id="create-room-form" class="space-y-3">
                <button id="room-new-btn"
                        class="w-full px-4 py-2 bg-emerald-700 hover:bg-emerald-600 active:bg-emerald-800 text-white font-semibold rounded transition text-sm">
                    + New Room
                </button>

                <div id="room-form-fields" class="hidden space-y-3">
                    <div class="text-xs text-slate-500 uppercase tracking-wide">New room options</div>
                    <div>
                        <label class="block text-sm text-slate-300 mb-1">Width <span class="text-slate-500">(10–500)</span></label>
                        <input id="room-width" type="number" min="10" max="500" value="80"
                               class="w-full bg-slate-700 border border-slate-600 rounded px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-500">
                    </div>
                    <div>
                        <label class="block text-sm text-slate-300 mb-1">Height <span class="text-slate-500">(10–500)</span></label>
                        <input id="room-height" type="number" min="10" max="500" value="40"
                               class="w-full bg-slate-700 border border-slate-600 rounded px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-500">
                    </div>
                    <div>
                        <label class="block text-sm text-slate-300 mb-1">Mine density <span class="text-slate-500">(%)</span></label>
                        <input id="room-mines" type="number" min="1" max="90" value="18"
                               class="w-full bg-slate-700 border border-slate-600 rounded px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-500">
                    </div>
                    <p id="room-create-error" class="hidden text-red-400 text-sm"></p>
                    <div class="flex gap-2 pt-1">
                        <button id="room-create-btn"
                                class="flex-1 px-4 py-2 bg-emerald-700 hover:bg-emerald-600 active:bg-emerald-800 text-white font-semibold rounded transition text-sm">
                            Create Room
                        </button>
                        <button id="room-cancel-btn"
                                class="px-4 py-2 bg-slate-700 hover:bg-slate-600 text-white rounded transition text-sm">
                            Cancel
                        </button>
                    </div>
                </div>
            </div>

            {{-- Result step --}}
            <div id="create-room-result" class="hidden space-y-3">
                <p class="text-sm text-slate-300">Room created! Share this invite link:</p>
                <div class="flex gap-2">
                    <input id="room-invite-url" type="text" readonly
                           class="flex-1 bg-slate-900 border border-slate-600 rounded px-3 py-2 text-emerald-400 text-sm font-mono focus:outline-none cursor-text min-w-0">
                    <button id="room-copy-btn"
                            class="shrink-0 px-3 py-2 bg-slate-700 hover:bg-slate-600 text-white rounded transition text-sm">
                        Copy
                    </button>
                </div>
                <div class="flex gap-2">
                    <a id="room-open-link" href="#" target="_blank"
                       class="flex-1 text-center px-4 py-2 bg-emerald-700 hover:bg-emerald-600 text-white font-semibold rounded transition text-sm">
                        Open Room
                    </a>
                    <button id="room-close-btn"
                            class="px-4 py-2 bg-slate-700 hover:bg-slate-600 text-white rounded transition text-sm">
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- Room Owner Controls modal --}}
    @if($isRoomOwner ?? false)
    <div id="room-owner-modal"
         class="hidden fixed inset-0 z-40 flex items-center justify-center bg-black/50 backdrop-blur-sm">
        <div class="bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl w-full max-w-sm mx-4 p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-crown text-amber-400"></i> Room Controls
                </h2>
                <button id="btn-room-owner-close"
                    class="w-8 h-8 flex items-center justify-center rounded-full text-slate-400 hover:text-white hover:bg-slate-700 transition text-xl leading-none">
                    &times;
                </button>
            </div>

            <div class="space-y-4">
                <div>
                    <label class="block text-xs text-slate-500 uppercase tracking-wide mb-1">Room name</label>
                    <div class="flex gap-2">
                        <input id="room-owner-name" type="text" maxlength="40" placeholder="Unnamed room"
                               value="{{ $roomName ?? '' }}"
                               class="flex-1 bg-slate-900 border border-slate-600 rounded px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-500 min-w-0">
                        <button id="room-owner-name-save"
                                class="shrink-0 px-3 py-2 bg-slate-700 hover:bg-slate-600 text-white rounded transition text-sm">
                            Save
                        </button>
                    </div>
                </div>

                <div>
                    <label class="block text-xs text-slate-500 uppercase tracking-wide mb-1">Invite link</label>
                    <div class="flex gap-2">
                        <input id="room-owner-url" type="text" readonly
                               value="{{ route('room.show', ['room' => $roomSlug]) }}"
                               class="flex-1 bg-slate-900 border border-slate-600 rounded px-3 py-2 text-emerald-400 text-sm font-mono focus:outline-none cursor-text min-w-0">
                        <button id="room-owner-copy-btn"
                                class="shrink-0 px-3 py-2 bg-slate-700 hover:bg-slate-600 text-white rounded transition text-sm">
                            Copy
                        </button>
                    </div>
                </div>

                <div class="border-t border-slate-700 pt-4 space-y-3">
                    <div class="flex items-center justify-between gap-4">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-slate-200">Chording</p>
                            <p class="text-xs text-slate-500 mt-0.5">Allow chording in this room, independent of the public game's setting.</p>
                        </div>
                        <button id="btn-room-chording-toggle" type="button"
                                class="shrink-0 px-3 py-1.5 rounded-lg text-xs font-semibold transition bg-slate-600 hover:bg-slate-500 text-slate-200">
                            &hellip;
                        </button>
                    </div>

                    <div>
                        <button id="btn-room-regenerate" type="button"
                                class="w-full px-4 py-2 bg-slate-700 hover:bg-slate-600 text-white font-semibold rounded transition text-sm">
                            <i class="fa-solid fa-arrows-rotate mr-1"></i> Regenerate Board
                        </button>
                        <p class="text-xs text-slate-500 mt-1">Shuffles fresh mines onto the same size board and resets scores for this room.</p>
                    </div>
                </div>

                <div class="border-t border-slate-700 pt-4 space-y-3">
                    <div>
                        <button id="btn-room-end" type="button"
                                class="w-full px-4 py-2 bg-amber-900/50 hover:bg-amber-900 border border-amber-700 text-amber-200 font-semibold rounded transition text-sm">
                            <i class="fa-solid fa-flag-checkered mr-1"></i> End Game Early
                        </button>
                        <p class="text-xs text-slate-500 mt-1">Marks this board as finished. No one can reveal cells after that.</p>
                    </div>
                    <div>
                        <button id="btn-room-delete" type="button"
                                class="w-full px-4 py-2 bg-red-950/60 hover:bg-red-900 border border-red-800 text-red-300 font-semibold rounded transition text-sm">
                            <i class="fa-solid fa-trash mr-1"></i> Delete Room
                        </button>
                        <p class="text-xs text-slate-500 mt-1">Permanently deletes this room and its scores. This cannot be undone.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- General overlay (unused for win — kept for future use) --}}
    <div id="overlay" class="hidden fixed inset-0 flex items-center justify-center bg-black/60 backdrop-blur-sm z-20">
        <div class="bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl p-10 text-center max-w-sm w-full mx-4">
            <h1 id="overlay-title" class="text-4xl font-bold mb-3"></h1>
            <p  id="overlay-sub"   class="text-slate-300 mb-6"></p>
        </div>
    </div>

    {{-- Toast notification --}}
    <div id="toast"
         class="hidden fixed bottom-24 left-1/2 -translate-x-1/2 z-50 bg-slate-800 border border-slate-600 text-slate-200 text-sm font-medium rounded-xl shadow-2xl px-5 py-3 pointer-events-none transition-opacity duration-300">
    </div>

    {{-- Timeout tooltip (below HUD) --}}
    <div id="timeout-overlay"
         class="hidden fixed top-18 left-1/2 -translate-x-1/2 z-50 pointer-events-none
                flex items-center gap-2 px-4 py-2 rounded-full
                bg-red-950/90 border border-red-700/70 shadow-md shadow-red-950/60 text-sm whitespace-nowrap">
        <span class="text-base leading-none">💥</span>
        <span class="text-red-200 font-medium">You hit a mine! You can resume play in</span>
        <span id="timeout-countdown" class="text-red-300 mt-1 font-mono font-bold tabular-nums text-center"></span>
    </div>

    {{-- ─── Profile panel (dropdown from avatar button) ─────────────────────── --}}
    <div id="profile-panel"
         class="hidden fixed top-12 right-4 z-30 bg-slate-800 border border-slate-600 rounded-xl shadow-2xl w-64 p-5">
        <a id="profile-link" href="#"
           class="flex items-center gap-3 mb-4 rounded-lg hover:bg-slate-700/50 transition -mx-1 px-1 py-1">
            <div id="profile-avatar-large"
                 class="relative overflow-hidden w-12 h-12 rounded-full flex items-center justify-center text-white font-bold text-xl shrink-0">
            </div>
            <div class="overflow-hidden">
                <p id="profile-username" class="font-bold text-white truncate text-base"></p>
                <p class="text-xs text-slate-400">View profile →</p>
            </div>
        </a>
        <div class="bg-slate-900 rounded-lg p-3 mb-4">
            <p class="text-xs text-slate-500 mb-1 uppercase tracking-wide">Your password</p>
            <div class="flex items-center justify-between gap-2">
                <p id="profile-password" class="font-mono text-2xl tracking-widest text-emerald-400 font-bold truncate"></p>
                <div class="flex items-center gap-1.5 shrink-0">
                    <button id="btn-toggle-password" type="button"
                        class="w-7 h-7 flex items-center justify-center rounded bg-slate-700 hover:bg-slate-600 active:bg-slate-500 text-slate-300 transition"
                        title="Show password" aria-label="Show password" aria-pressed="false">
                        <i class="fa-solid fa-eye text-xs"></i>
                    </button>
                    <button id="btn-copy-password" type="button"
                        class="w-7 h-7 flex items-center justify-center rounded bg-slate-700 hover:bg-slate-600 active:bg-slate-500 text-slate-300 transition"
                        title="Copy password" aria-label="Copy password">
                        <i class="fa-solid fa-copy text-xs"></i>
                    </button>
                </div>
            </div>
            <p class="text-xs text-slate-600 mt-1">Use this to rejoin on another device</p>
        </div>
        {{-- Settings section --}}
        <div class="border-t border-slate-700 mt-4 pt-3 mb-3">
            <p class="text-xs text-slate-500 mb-2 uppercase tracking-wide">Quick Settings</p>
            <label id="setting-minimap-label" class="flex items-center justify-between cursor-pointer select-none py-0.5">
                <span class="text-sm text-slate-300">Mini-map</span>
                {{-- Toggle switch --}}
                <div id="setting-minimap-track"
                     class="relative w-10 h-5 rounded-full transition-colors duration-200 bg-emerald-600">
                    <div id="setting-minimap-thumb"
                         class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform duration-200 translate-x-5">
                    </div>
                </div>
            </label>
            <label id="setting-cursors-label" class="flex items-center justify-between cursor-pointer select-none py-0.5">
                <span class="text-sm text-slate-300">Player Cursors</span>
                {{-- Toggle switch --}}
                <div id="setting-cursors-track"
                     class="relative w-10 h-5 rounded-full transition-colors duration-200 bg-emerald-600">
                    <div id="setting-cursors-thumb"
                         class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform duration-200 translate-x-5">
                    </div>
                </div>
            </label>
            <label id="setting-edgepulse-label" class="flex items-center justify-between cursor-pointer select-none py-0.5">
                <span class="text-sm text-slate-300">Edge Activity</span>
                {{-- Toggle switch --}}
                <div id="setting-edgepulse-track"
                     class="relative w-10 h-5 rounded-full transition-colors duration-200 bg-emerald-600">
                    <div id="setting-edgepulse-thumb"
                         class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform duration-200 translate-x-5">
                    </div>
                </div>
            </label>
            <button id="btn-more-settings" type="button"
                class="text-xs text-slate-400 hover:text-slate-200 underline underline-offset-2 transition mt-2">
                More settings →
            </button>
        </div>
        <div class="flex gap-2 mb-2">
            <a class="w-full py-1.5 text-center rounded-lg bg-yellow-400 hover:bg-yellow-200 text-slate-800 text-sm transition"
                href="https://ko-fi.com/drraccoon" target="_blank">
                Donate
            </a>
        </div>
        <a href="https://t.me/minesweep_online" target="_blank" rel="noopener noreferrer"
            class="flex items-center justify-center gap-1.5 w-full py-1.5 rounded-lg bg-sky-600 hover:bg-sky-500 text-white text-sm transition mb-2">
            <i class="fa-brands fa-telegram"></i> Telegram Group Chat
        </a>
        <button id="btn-switch-account"
            class="w-full py-1.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-300 text-sm transition mb-2">
            Switch Account
        </button>
        <div class="flex items-center justify-center gap-2 text-center">
            <button type="button" id="btn-open-about"
                class="text-xs text-slate-500 hover:text-slate-300 underline underline-offset-2 transition">
                About
            </button>
            <span class="text-xs text-slate-700">&middot;</span>
            <a href="{{ route('privacy') }}"
                class="text-xs text-slate-500 hover:text-slate-300 underline underline-offset-2 transition">
                Privacy Policy
            </a>
        </div>

    </div>

    {{-- ─── Settings modal ─────────────────────────────────────────────────────── --}}
    <div id="settings-modal"
         class="hidden fixed inset-0 z-40 flex items-center justify-center bg-black/50 backdrop-blur-sm">
        <div class="bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl w-full max-w-sm mx-4 p-6">
            <div class="flex items-center justify-between mb-5">
                <h2 class="text-xl font-bold text-white">Settings</h2>
                <button id="btn-settings-modal-close"
                    class="w-8 h-8 flex items-center justify-center rounded-full text-slate-400 hover:text-white hover:bg-slate-700 transition text-xl leading-none">
                    &times;
                </button>
            </div>
            <div class="space-y-2">
                <button id="btn-change-color"
                    class="w-full py-2.5 px-3 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-200 text-sm transition flex items-center justify-between">
                    <span>Player Color</span>
                    <i class="fa-solid fa-chevron-right text-xs text-slate-500"></i>
                </button>
                <button id="btn-change-password"
                    class="w-full py-2.5 px-3 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-200 text-sm transition flex items-center justify-between">
                    <span>Password</span>
                    <i class="fa-solid fa-chevron-right text-xs text-slate-500"></i>
                </button>
            </div>
            <div class="border-t border-slate-700 mt-4 pt-3">
                <p class="text-xs text-slate-500 mb-1 uppercase tracking-wide">Theme Support</p>
                <p class="text-xs text-slate-600 mb-2">Changes the gameboard's icons &amp; colors.</p>
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" data-theme="classic"
                        class="icon-theme-option py-2.5 rounded-lg border border-slate-600 text-slate-400 text-xs font-semibold transition">
                        <span class="block text-lg mb-1">🚩 💥</span>
                        Classic
                        <span class="block text-[10px] normal-case font-normal text-slate-500 mt-0.5">Emoji icons</span>
                    </button>
                    <button type="button" data-theme="fontawesome"
                        class="icon-theme-option py-2.5 rounded-lg border border-slate-600 text-slate-400 text-xs font-semibold transition">
                        <span class="block text-lg mb-1"><i class="fa-solid fa-flag"></i> <i class="fa-solid fa-explosion"></i></span>
                        Font Awesome
                        <span class="block text-[10px] normal-case font-normal text-slate-500 mt-0.5">FA icons</span>
                    </button>
                    <button type="button" data-theme="windows"
                        class="icon-theme-option py-2.5 rounded-lg border border-slate-600 text-slate-400 text-xs font-semibold transition">
                        <span class="flex items-center justify-center gap-1.5 mb-1">
                            <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true">
                                <line x1="6" y1="2" x2="6" y2="13" stroke="#000" stroke-width="1.5"/>
                                <polygon points="6,2 13,5 6,8" fill="#ef4444"/>
                                <line x1="3" y1="13" x2="9" y2="13" stroke="#000" stroke-width="1.5"/>
                            </svg>
                            <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true">
                                <g stroke="#000" stroke-width="1.5" stroke-linecap="round">
                                    <line x1="8" y1="1" x2="8" y2="15"/>
                                    <line x1="1" y1="8" x2="15" y2="8"/>
                                    <line x1="3" y1="3" x2="13" y2="13"/>
                                    <line x1="13" y1="3" x2="3" y2="13"/>
                                </g>
                                <circle cx="8" cy="8" r="4" fill="#000"/>
                                <circle cx="6.5" cy="6.5" r="1.1" fill="#fff"/>
                            </svg>
                        </span>
                        Windows Classic
                        <span class="block text-[10px] normal-case font-normal text-slate-500 mt-0.5">Windows-style board</span>
                    </button>
                    <button type="button" data-theme="midnight"
                        class="icon-theme-option py-2.5 rounded-lg border border-slate-600 text-slate-400 text-xs font-semibold transition">
                        <span class="flex items-center justify-center gap-1.5 mb-1">
                            <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true">
                                <defs>
                                    <linearGradient id="theme-swatch-midnight" x1="0" y1="0" x2="16" y2="16" gradientUnits="userSpaceOnUse">
                                        <stop offset="0" stop-color="#3a4a78"/>
                                        <stop offset="1" stop-color="#29365a"/>
                                    </linearGradient>
                                </defs>
                                <rect width="16" height="16" rx="2" fill="url(#theme-swatch-midnight)"/>
                            </svg>
                            <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true">
                                <rect width="16" height="16" rx="2" fill="#141b30"/>
                                <text x="8" y="12" text-anchor="middle" font-size="10" font-family="sans-serif" font-weight="700" fill="#5b8dff">1</text>
                            </svg>
                        </span>
                        Midnight
                        <span class="block text-[10px] normal-case font-normal text-slate-500 mt-0.5">Dark gradient board</span>
                    </button>
                </div>
            </div>
            <div class="border-t border-slate-700 mt-4 pt-3">
                <div class="flex items-center justify-between mb-1">
                    <p class="text-xs text-slate-500 uppercase tracking-wide">Scroll Zoom Step</p>
                    <span id="setting-zoom-step-value" class="text-xs text-slate-400 font-mono">5%</span>
                </div>
                <input id="setting-zoom-step" type="range" min="5" max="40" step="5" value="5"
                    class="w-full accent-emerald-500">
                <div class="flex justify-between text-[10px] text-slate-600 mt-0.5">
                    <span>Fine</span>
                    <span>Coarse</span>
                </div>
            </div>
            <div class="border-t border-slate-700 mt-4 pt-3">
                <label id="setting-performance-label" class="flex items-center justify-between cursor-pointer select-none">
                    <span>
                        <span class="block text-sm text-slate-300">Performance Mode</span>
                        <span class="block text-xs text-slate-600 mt-0.5">Turns off animations and simplifies rendering when zoomed out, for smoother play on older or slower devices.</span>
                    </span>
                    {{-- Toggle switch — default off --}}
                    <div id="setting-performance-track"
                         class="relative w-10 h-5 rounded-full transition-colors duration-200 bg-slate-600 shrink-0 ml-3">
                        <div id="setting-performance-thumb"
                             class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform duration-200">
                        </div>
                    </div>
                </label>
            </div>
        </div>
    </div>

    {{-- ─── Color modal ────────────────────────────────────────────────────────── --}}
    <div id="color-modal"
         class="hidden fixed inset-0 z-40 flex items-center justify-center bg-black/50 backdrop-blur-sm">
        <div class="bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl w-full max-w-sm mx-4 p-6">
            <div class="flex items-center justify-between mb-5">
                <h2 class="text-xl font-bold text-white">Change Color</h2>
                <button id="btn-color-modal-close"
                    class="w-8 h-8 flex items-center justify-center rounded-full text-slate-400 hover:text-white hover:bg-slate-700 transition text-xl leading-none">
                    &times;
                </button>
            </div>
            <div id="color-modal-picker" class="flex flex-wrap gap-2 mb-5">
                {{-- Filled by JS --}}
            </div>
            <p id="color-modal-error" class="hidden text-sm text-red-400 mb-3"></p>
            <button id="btn-color-modal-save"
                class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 active:bg-emerald-700 text-white font-bold transition">
                Save Color
            </button>
        </div>
    </div>

    {{-- ─── Password modal ─────────────────────────────────────────────────────── --}}
    <div id="password-modal"
         class="hidden fixed inset-0 z-40 flex items-center justify-center bg-black/50 backdrop-blur-sm">
        <div class="bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl w-full max-w-sm mx-4 p-6">
            <div class="flex items-center justify-between mb-5">
                <h2 class="text-xl font-bold text-white">Change Password</h2>
                <button id="btn-password-modal-close"
                    class="w-8 h-8 flex items-center justify-center rounded-full text-slate-400 hover:text-white hover:bg-slate-700 transition text-xl leading-none">
                    &times;
                </button>
            </div>
            <div class="space-y-3 mb-5">
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">New password</label>
                    <input id="input-new-password" type="password" maxlength="72" autocomplete="new-password"
                        class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                    <p class="text-xs text-slate-600 mt-1">At least 5 characters. If you have an email on file, we'll send a confirmation.</p>
                </div>
            </div>
            <p id="password-modal-error" class="hidden text-sm text-red-400 mb-3"></p>
            <button id="btn-password-modal-save"
                class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 active:bg-emerald-700 text-white font-bold transition">
                Save Password
            </button>
        </div>
    </div>

    {{-- ─── Help modal ───────────────────────────────────────────────────────── --}}
    <div id="help-modal"
         class="hidden fixed inset-0 z-40 flex items-center justify-center bg-black/50 backdrop-blur-sm">
        <div class="bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl w-full max-w-lg mx-4 flex flex-col max-h-[90vh]">

            {{-- Header --}}
            <div class="flex items-center justify-between px-6 pt-6 pb-4 shrink-0">
                <div>
                    <h2 class="text-2xl font-bold text-white">How to Play</h2>
                </div>
                <button id="btn-help-close"
                    class="w-8 h-8 flex items-center justify-center rounded-full text-slate-400 hover:text-white hover:bg-slate-700 transition text-xl leading-none">
                    &times;
                </button>
            </div>

            {{-- Scrollable body --}}
            <div class="overflow-y-auto px-6 pb-6 space-y-5 text-sm">

                {{-- Goal --}}
                <div>
                    <p class="text-xs text-slate-500 uppercase tracking-wide mb-2">The Goal</p>
                    <p class="text-slate-300 leading-relaxed">
                        Clear the field of mines by <strong class="text-white">opening cells that don't contain mines</strong>
                        and <strong class="text-white">flagging cells that do</strong>.
                        Work together with other players to clear the entire shared board.
                    </p>
                </div>

                {{-- Numbers --}}
                <div>
                    <p class="text-xs text-slate-500 uppercase tracking-wide mb-2">Reading the Numbers</p>
                    <p class="text-slate-300 leading-relaxed mb-3">
                        Every number tells you how many mines are hidden in the <strong class="text-white">8 cells directly surrounding it</strong>.
                        A <strong class="text-white">1</strong> means exactly one of those 8 neighbours is a mine.
                        A <strong class="text-white">3</strong> means three of them are.
                    </p>
                    {{-- Visual example --}}
                    <div class="bg-slate-900 rounded-xl p-4 flex items-center justify-center gap-1 font-mono text-xs select-none">
                        @php
                            $grid = [
                                ['?','?','?'],
                                ['?','1','?'],
                                ['?','?','?'],
                            ];
                        @endphp
                        <div class="grid grid-cols-3 gap-0.5">
                            @foreach ($grid as $row)
                                @foreach ($row as $cell)
                                    @if ($cell === '?')
                                        <div class="w-8 h-8 flex items-center justify-center rounded bg-slate-700 text-slate-500 font-bold">·</div>
                                    @else
                                        <div class="w-8 h-8 flex items-center justify-center rounded bg-slate-600 text-blue-300 font-bold text-sm">{{ $cell }}</div>
                                    @endif
                                @endforeach
                            @endforeach
                        </div>
                        <div class="ml-4 text-slate-400 leading-relaxed text-xs max-w-[160px]">
                            This <span class="text-blue-300 font-bold">1</span> means exactly <strong class="text-white">one mine</strong> is somewhere in the 8 surrounding cells.
                        </div>
                    </div>
                    <p class="text-slate-400 leading-relaxed mt-3">
                        If you open a cell with <strong class="text-white">no mines nearby</strong>, it's blank and automatically opens all its neighbours too; this can reveal large areas at once.
                    </p>
                </div>

                {{-- Multiplayer rules --}}
                <div>
                    <p class="text-xs text-slate-500 uppercase tracking-wide mb-2">Multiplayer Rules</p>
                    <div class="bg-slate-900 rounded-xl overflow-hidden divide-y divide-slate-700/60">
                        <div class="flex items-start gap-3 px-4 py-2.5">
                            <span class="text-base w-6 text-center mt-0.5">💥</span>
                            <span class="text-slate-300">Hit a mine and you're on a <strong class="text-white">3-minute timeout</strong>. The board keeps going for everyone else.</span>
                        </div>
                        <div class="flex items-start gap-3 px-4 py-2.5">
                            <span class="text-base w-6 text-center mt-0.5">🚩</span>
                            <span class="text-slate-300">Flags are <strong class="text-white">visible to all players</strong>. Anyone can place or remove them, and each player has a flag limit.</span>
                        </div>
                        <div class="flex items-start gap-3 px-4 py-2.5">
                            <span class="text-base w-6 text-center mt-0.5">🎉</span>
                            <span class="text-slate-300">When the board is fully cleared, a <strong class="text-white">game admin</strong> will start a fresh round.</span>
                        </div>
                    </div>
                </div>

                {{-- Controls --}}
                <div>
                    <p class="text-xs text-slate-500 uppercase tracking-wide mb-2">Controls</p>
                    <div class="bg-slate-900 rounded-xl overflow-hidden divide-y divide-slate-700/60">
                        <div class="px-4 py-2.5">
                            <span class="text-slate-300"><strong class="text-white">Left-click</strong> — reveal a cell</span>
                        </div>
                        <div class="px-4 py-2.5">
                            <span class="text-slate-300"><strong class="text-white">Right-click</strong> — place / remove a flag</span>
                        </div>
                        <div class="px-4 py-2.5">
                            <span class="text-slate-300"><strong class="text-white">Left + Right click</strong> or <strong class="text-white">Middle click</strong> — chord a numbered cell (see below)</span>
                        </div>
                        <div class="px-4 py-2.5">
                            <span class="text-slate-300"><strong class="text-white">Click &amp; drag</strong> — pan the board</span>
                        </div>
                        <div class="px-4 py-2.5">
                            <span class="text-slate-300"><strong class="text-white">Scroll wheel</strong> — zoom in / out</span>
                        </div>
                        <div class="px-4 py-2.5">
                            <span class="text-slate-300">Touchscreen: <strong class="text-white">Tap</strong> reveal · <strong class="text-white">long-press</strong> flag · <strong class="text-white">pinch</strong> zoom</span>
                        </div>
                        <div class="px-4 py-2.5">
                            <span class="text-slate-300"><strong class="text-white">Click or drag</strong> the mini-map to pan. The white box is your view</span>
                        </div>
                    </div>
                </div>

                {{-- Chording --}}
                <div>
                    <p class="text-xs text-slate-500 uppercase tracking-wide mb-2">Chording</p>
                    <p class="text-slate-300 leading-relaxed mb-3">
                        Chording lets you quickly open all remaining neighbours of a numbered cell when
                        you've placed the <strong class="text-white">exact correct number of flags</strong> around it.
                    </p>
                    <div class="bg-slate-900 rounded-xl overflow-hidden divide-y divide-slate-700/60 mb-3">
                        <div class="flex items-start gap-3 px-4 py-2.5">
                            <span class="text-base w-6 text-center shrink-0 mt-0.5">1.</span>
                            <span class="text-slate-300">Place flags on all the mines around a number until the flag count matches it. The cell glows <strong class="text-white">teal</strong> when it's chord-ready.</span>
                        </div>
                        <div class="flex items-start gap-3 px-4 py-2.5">
                            <span class="text-base w-6 text-center shrink-0 mt-0.5">2.</span>
                            <span class="text-slate-300">Hold <strong class="text-white">left</strong> and click <strong class="text-white">right</strong> (or vice versa), or use <strong class="text-white">middle click</strong> on the number.</span>
                        </div>
                        <div class="flex items-start gap-3 px-4 py-2.5">
                            <span class="text-base w-6 text-center shrink-0 mt-0.5">3.</span>
                            <span class="text-slate-300">All unflagged neighbours open at once — cascading if any are blank.</span>
                        </div>
                    </div>
                    <div class="bg-red-950/60 border border-red-800 rounded-xl px-4 py-3 flex items-start gap-3">
                        <span class="text-base shrink-0 mt-0.5">⚠️</span>
                        <span class="text-red-300 text-xs leading-relaxed">
                            <strong class="text-red-200">Chording is dangerous.</strong>
                            If any of your flags are wrong, chording will open a mine and trigger your 3-minute timeout.
                            Always double-check your flags before chording.
                        </span>
                    </div>
                </div>

                {{-- Trusting other players' flags --}}
                <div>
                    <p class="text-xs text-slate-500 uppercase tracking-wide mb-2">Other Players' Flags</p>
                    <div class="bg-amber-950/60 border border-amber-800 rounded-xl px-4 py-3 flex items-start gap-3">
                        <span class="text-base shrink-0 mt-0.5">🚩</span>
                        <span class="text-amber-300 text-xs leading-relaxed">
                            Anyone can place a flag, and not every player is right. A flag placed on a cell that
                            <strong class="text-amber-200">isn't actually a mine will automatically fall off after 10 minutes</strong>,
                            but until then it counts toward that number's flag total; and can make a cell look chord-ready when it isn't.
                            An inexperienced player's bad flag can be your downfall: don't chord on a number just because the count matches;
                            make sure you'd trust every flag around it yourself.
                        </span>
                    </div>
                </div>

                {{-- Account --}}
                <div>
                    <p class="text-xs text-slate-500 uppercase tracking-wide mb-2">Your Account</p>
                    <div class="bg-slate-900 rounded-xl overflow-hidden divide-y divide-slate-700/60">
                        <div class="flex items-start gap-3 px-4 py-2.5">
                            <span class="text-base w-6 text-center mt-0.5">🔑</span>
                            <span class="text-slate-300">Your profile shows a <strong class="text-white">5-digit password</strong>. Save it to rejoin from another device or browser.</span>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    {{-- ─── About modal ──────────────────────────────────────────────────────── --}}
    <div id="about-modal"
         class="hidden fixed inset-0 z-40 flex items-center justify-center bg-black/50 backdrop-blur-sm">
        <div class="bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl w-full max-w-sm mx-4 p-6">
            <div class="flex items-center justify-between mb-5">
                <h2 class="text-xl font-bold text-white">About</h2>
                <button id="btn-about-modal-close"
                    class="w-8 h-8 flex items-center justify-center rounded-full text-slate-400 hover:text-white hover:bg-slate-700 transition text-xl leading-none">
                    &times;
                </button>
            </div>
            <p class="text-slate-300 text-sm leading-relaxed mb-5">
                Minesweep Online was made by <strong class="text-white">Rico</strong>.
            </p>
            <a href="https://github.com/drraccoony" target="_blank" rel="noopener noreferrer"
                class="flex items-center justify-center gap-2 w-full py-2.5 rounded-xl bg-slate-700 hover:bg-slate-600 text-white text-sm font-semibold transition mb-5">
                <i class="fa-brands fa-github"></i> github.com/drraccoony
            </a>
            <div class="border-t border-slate-700 pt-4">
                <p class="text-xs text-slate-500 uppercase tracking-wide mb-3">Tech Stack</p>
                <div class="space-y-2 text-sm text-slate-300">
                    <div class="flex items-center gap-2.5">
                        <i class="fa-brands fa-laravel text-red-400 w-4 text-center"></i>
                        <span><strong class="text-white">Laravel</strong> for the backend framework</span>
                    </div>
                    <div class="flex items-center gap-2.5">
                        <i class="fa-solid fa-database text-red-400 w-4 text-center"></i>
                        <span><strong class="text-white">PostgreSQL</strong> for the database</span>
                    </div>
                    <div class="flex items-center gap-2.5">
                        <i class="fa-solid fa-tower-broadcast text-red-400 w-4 text-center"></i>
                        <span><strong class="text-white">Reverb</strong> for real-time WebSockets</span>
                    </div>
                    <div class="flex items-center gap-2.5">
                        <i class="fa-solid fa-icons text-red-400 w-4 text-center"></i>
                        <span><strong class="text-white">Font Awesome</strong> for the icons</span>
                    </div>
                    <div class="flex items-center gap-2.5">
                        <i class="fa-solid fa-lightbulb text-red-400 w-4 text-center"></i>
                        <span>Inspiration from
                            <a href="https://m3o.io/" target="_blank" rel="noopener noreferrer"
                                class="text-white underline underline-offset-2 hover:text-emerald-400 transition">m3o.io</a>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ─── Onboarding modal ─────────────────────────────────────────────────── --}}
    <div id="onboarding"
         class="hidden fixed inset-0 z-40 flex items-center justify-center bg-black/30 backdrop-blur-xs">
        <div class="bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl w-full max-w-md mx-4 overflow-hidden">

            {{-- Header --}}
            <div class="px-6 pt-6 pb-4">
                <h2 class="text-2xl font-bold text-white mb-1">Join Minesweep Online</h2>
                <p class="text-slate-400 text-sm">Play together on a massive shared board</p>
            </div>

            {{-- Tabs --}}
            <div class="flex border-b border-slate-700 px-6">
                <button id="tab-new-btn"
                    class="onboarding-tab pb-3 px-1 mr-6 text-sm font-semibold border-b-2 border-emerald-400 text-emerald-400 transition">
                    New Player
                </button>
                <button id="tab-return-btn"
                    class="onboarding-tab pb-3 px-1 mr-6 text-sm font-semibold border-b-2 border-transparent text-slate-400 hover:text-slate-200 transition">
                    Returning Player
                </button>
                <button id="tab-support-btn"
                    class="onboarding-tab pb-3 px-1 text-sm font-semibold border-b-2 border-transparent text-slate-400 hover:text-slate-200 transition">
                    Support
                </button>
            </div>

            {{-- New player form --}}
            <div id="form-new" class="px-6 pt-5 pb-2 space-y-4">
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Username</label>
                    <input id="input-username" type="text" maxlength="30" placeholder="MineSnail51"
                        autocomplete="off" spellcheck="false"
                        class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                    <p class="text-xs text-slate-600 mt-1">2–30 characters · letters, numbers, spaces, _ and -</p>
                </div>
                <div>
                    <label class="block text-xs text-slate-400 mb-2 uppercase tracking-wide">Pick a color</label>
                    <div id="color-picker" class="flex flex-wrap gap-2">
                        {{-- Filled by JS --}}
                    </div>
                </div>
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Email <span class="normal-case text-slate-600">(optional — for password recovery)</span></label>
                    <input id="input-email" type="email" maxlength="254" placeholder="you@example.com"
                        autocomplete="email"
                        class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                </div>
                <div id="turnstile-widget" class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}"></div>
                <p id="join-error" class="text-red-400 text-sm hidden"></p>
                <button id="btn-join"
                    class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 active:bg-emerald-700 text-white font-bold transition">
                    Join Game
                </button>
            </div>

            {{-- Returning player form --}}
            <div id="form-return" class="hidden px-6 pb-2 pt-5 space-y-4">
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Username</label>
                    <input id="input-return-username" type="text" maxlength="30" placeholder="Your username"
                        autocomplete="off" spellcheck="false"
                        class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                </div>
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Password</label>
                    <input id="input-return-password" type="password" maxlength="72" placeholder="Your password"
                        autocomplete="current-password"
                        class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm font-mono focus:outline-none focus:border-emerald-400 transition">
                </div>
                <p id="rejoin-error" class="text-red-400 text-sm hidden"></p>
                <button id="btn-rejoin"
                    class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 active:bg-emerald-700 text-white font-bold transition">
                    Rejoin Game
                </button>
                {{-- Forgot password --}}
                <div class="pt-1">
                    <button id="btn-show-forgot" type="button"
                        class="text-xs text-slate-500 hover:text-slate-300 underline underline-offset-2 transition">
                        Forgot your password?
                    </button>
                </div>
                <div id="forgot-form" class="hidden space-y-3 pt-1 border-t border-slate-700">
                    <p class="text-xs text-slate-400">Enter the email address on your account and we'll send you a new code.</p>
                    <input id="input-forgot-email" type="email" maxlength="254" placeholder="you@example.com"
                        autocomplete="email"
                        class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                    <p id="forgot-error" class="text-red-400 text-xs hidden"></p>
                    <p id="forgot-success" class="text-emerald-400 text-xs hidden">Check your email — we've sent a new code!</p>
                    <button id="btn-send-forgot"
                        class="w-full py-2 rounded-xl bg-slate-600 hover:bg-slate-500 active:bg-slate-700 text-white text-sm font-semibold transition">
                        Send New Code
                    </button>
                </div>
            </div>

            {{-- Support panel --}}
            <div id="form-support" class="hidden px-6 pt-5 pb-2 space-y-4">
                <p class="text-sm text-slate-300">
                    Questions, bug reports, or just want to hang out with other players? Join our Telegram group chat.
                </p>
                <a href="https://t.me/minesweep_online" target="_blank" rel="noopener noreferrer"
                    class="flex items-center justify-center gap-2 w-full py-2.5 rounded-xl bg-sky-600 hover:bg-sky-500 active:bg-sky-700 text-white font-bold transition">
                    <i class="fa-brands fa-telegram"></i> Join us on Telegram
                </a>
            </div>

            {{-- Spectate link --}}
            <div class="px-6 pb-6 flex items-center justify-center gap-2 text-center">
                <button id="btn-spectate"
                    class="inline-flex items-center gap-1 text-xs text-slate-500 hover:text-slate-300 transition">
                    <i class="fa-solid fa-eye"></i> <span class="underline underline-offset-2">Just spectate</span>
                </button>
                <span class="text-xs text-slate-700">·</span>
                <a href="{{ route('privacy') }}"
                    class="text-xs text-slate-500 hover:text-slate-300 underline underline-offset-2 transition">
                    Privacy Policy
                </a>
            </div>

        </div>
    </div>
    {{-- ─── Mutations modal ──────────────────────────────────────────────── --}}
    <div id="mutations-modal"
         class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm">
        <div class="bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl w-full max-w-md mx-4">
            <div class="px-6 pt-6 pb-4">
                <h2 class="text-xl font-bold text-white mb-1">Special Rules Active</h2>
                <p class="text-slate-400 text-sm mb-5">This game has mutations that change the normal rules.</p>
                <div id="mutations-modal-list" class="space-y-4">
                    {{-- Populated by JS --}}
                </div>
            </div>
            <div class="px-6 pb-6 pt-2">
                <button id="btn-mutations-modal-close"
                    class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 active:bg-emerald-700 text-white font-bold transition">
                    Got it, let's play!
                </button>
            </div>
        </div>
    </div>

    {{-- ─── Players modal ──────────────────────────────────────────────────── --}}
    <div id="players-modal"
         class="hidden fixed inset-0 z-40 flex items-center justify-center bg-black/50 backdrop-blur-sm">
        <div class="bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl w-full max-w-md mx-4 flex flex-col max-h-[80vh]">

            {{-- Header --}}
            <div class="flex items-center justify-between px-6 pt-5 pb-3 shrink-0 border-b border-slate-700">
                <h2 class="text-xl font-bold text-white">Players</h2>
                <button id="btn-players-close"
                    class="w-8 h-8 flex items-center justify-center rounded-full text-slate-400 hover:text-white hover:bg-slate-700 transition text-xl leading-none">
                    &times;
                </button>
            </div>

            {{-- Scrollable body: leaderboard + active players --}}
            <div id="players-list" class="overflow-y-auto px-4 py-3 space-y-1">
                <p id="players-empty" class="text-slate-500 text-sm text-center py-6">No players right now.</p>
            </div>

        </div>
    </div>

</body>
</html>
