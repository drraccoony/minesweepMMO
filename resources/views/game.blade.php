<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>MinesweeperMMO</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="overflow-hidden bg-slate-900 text-slate-100 select-none">

    {{-- Game canvas --}}
    <canvas id="game-canvas" class="block touch-none"></canvas>

    {{-- HUD --}}
    <div id="hud" class="fixed top-0 inset-x-0 flex items-center gap-4 px-4 py-2 bg-slate-900/80 backdrop-blur border-b border-slate-700 text-sm font-mono z-10">
        <span class="font-bold text-base text-emerald-400">💣 MinesweeperMMO</span>
        <span id="hud-status"  class="text-slate-300">Loading…</span>
        <span id="hud-cells"   class="text-slate-400 hidden sm:inline"></span>
        <span id="hud-flags"   class="text-slate-400 hidden sm:inline"></span>
        <div class="ml-auto flex gap-2">
            <button id="hud-reset"
                class="px-3 py-1 rounded bg-red-700 hover:bg-red-600 active:bg-red-800 text-white font-semibold transition">
                New Game
            </button>
        </div>
    </div>

    {{-- Tip bar --}}
    <div class="fixed bottom-0 inset-x-0 flex justify-center pb-2 pointer-events-none z-10">
        <span class="text-xs text-slate-500 bg-slate-900/60 px-3 py-1 rounded-full">
            Left-click: reveal &nbsp;·&nbsp; Right-click: flag &nbsp;·&nbsp; Drag: pan &nbsp;·&nbsp; Scroll: zoom
        </span>
    </div>

    {{-- Game-over / Win overlay --}}
    <div id="overlay"
         class="hidden fixed inset-0 flex items-center justify-center bg-black/60 backdrop-blur-sm z-20">
        <div class="bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl p-10 text-center max-w-sm w-full mx-4">
            <h1 id="overlay-title" class="text-4xl font-bold mb-3"></h1>
            <p  id="overlay-sub"   class="text-slate-300 mb-6"></p>
            <button id="overlay-reset"
                class="px-6 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 active:bg-emerald-700 text-white font-bold text-lg transition">
                New Game
            </button>
        </div>
    </div>

    {{-- Timeout overlay (only visible to the timed-out player) --}}
    <div id="timeout-overlay"
         class="hidden fixed inset-0 flex items-center justify-center z-20 pointer-events-none">
        <div class="bg-red-950 border-2 border-red-500 rounded-2xl shadow-2xl p-10 text-center max-w-sm w-full mx-4">
            <div class="text-5xl mb-3">💥</div>
            <h1 class="text-2xl font-bold text-red-300 mb-1">You hit a mine!</h1>
            <p class="text-slate-400 text-sm mb-4">Timeout — the board keeps going for everyone else.</p>
            <p id="timeout-countdown" class="text-6xl font-mono font-bold text-red-400 tabular-nums"></p>
            <p class="text-slate-500 text-xs mt-3">You can play again when the timer reaches 0:00</p>
        </div>
    </div>

</body>
</html>
