<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="description" content="Live digital-signage view of the MinesweepOnline public board.">
    <title>MinesweepOnline — Live Board</title>
    <meta name="theme-color" content="#0f172a">
    @vite(['resources/css/app.css', 'resources/js/signage.js'])
    <style>
        /* Kiosk display: no cursor, no accidental text selection or scroll. */
        html, body { cursor: none; }

        /* Bouncing "look here" arrow above the QR code — combines the X-centering
           translate with the Y bounce in one keyframe so a plain CSS animation
           (which fully owns the `transform` property) doesn't clobber the other. */
        @keyframes signage-qr-bounce {
            0%, 100% { transform: translate(-50%, 0); }
            50%      { transform: translate(-50%, 12px); }
        }
        .signage-qr-arrow {
            animation: signage-qr-bounce 1.4s ease-in-out infinite;
        }
    </style>
</head>
<body class="overflow-hidden bg-slate-900 text-slate-100 select-none">

    <canvas id="signage-canvas" class="block fixed inset-0"></canvas>

    {{-- ?followaction=<seconds> fade-to-black transition — sits above the board canvas
         (z-0) but beneath the UI cards below (z-10), which stay visible through it.
         Transition duration is set inline by JS from ?fadespeed=<seconds>. --}}
    <div id="signage-fade" class="fixed inset-0 z-0 bg-black opacity-0 pointer-events-none transition-opacity ease-in-out"></div>

    {{-- Top-5 leaderboard --}}
    <div class="fixed top-6 left-6 z-10 bg-slate-900/90 border border-slate-700 rounded-2xl p-4 shadow-2xl w-72">
        <h2 class="text-xs text-slate-500 uppercase tracking-wide mb-2 flex items-center gap-1.5">
            <i class="fa-solid fa-ranking-star text-emerald-400"></i> Leaderboard
        </h2>
        <ol id="signage-leaderboard" class="space-y-1.5"></ol>
        <p class="text-xs text-slate-400 mt-2 pt-2 border-t border-slate-700 flex items-center gap-1.5">
            <i class="fa-solid fa-users text-emerald-400"></i>
            <span id="signage-player-count">–</span> currently playing
        </p>
        <div class="mt-2.5">
            <div class="flex items-center justify-between text-xs text-slate-400 mb-1">
                <span>Board Completion</span>
                <span id="signage-completion-pct" class="font-mono">–</span>
            </div>
            <div class="w-full h-2 rounded-full bg-slate-700 overflow-hidden">
                <div id="signage-completion-bar" class="h-full bg-emerald-500 rounded-full transition-[width] duration-700 ease-out" style="width: 0%"></div>
            </div>
        </div>
        <p id="signage-status" class="text-xs text-slate-500 font-mono mt-1"></p>
    </div>

    {{-- Live pan position — handy for pointing someone at a spot on a big board --}}
    <div class="fixed top-6 right-6 z-10 bg-slate-900/90 border border-slate-700 rounded-2xl px-4 py-2.5 shadow-2xl">
        <p id="signage-position" class="text-xs text-slate-400 font-mono whitespace-nowrap"></p>
    </div>

    {{-- About blurb --}}
    <div class="fixed bottom-6 left-6 z-10 bg-slate-900/90 border border-slate-700 rounded-2xl p-4 shadow-2xl max-w-xs">
        <p class="text-sm text-slate-300 leading-relaxed">
            <span class="font-bold text-emerald-400">MinesweepOnline</span> is a furry-made Massively Multiplayer Minesweeper gameboard. Entirely free to play. Join on your phone or laptop!
        </p>
    </div>

    {{-- Join QR code --}}
    <a href="{{ $joinUrl }}"
       class="fixed bottom-6 right-6 z-10 flex items-end gap-3 bg-slate-900/90 border border-slate-700 rounded-2xl p-4 shadow-2xl">
        <span class="text-right">
            <span class="block text-lg font-bold text-emerald-400 leading-tight">Join the board!</span>
            <span class="block text-xs text-slate-400 font-mono mt-0.5">{{ preg_replace('#^https?://#', '', rtrim($joinUrl, '/')) }}</span>
        </span>
        <span class="relative bg-white rounded-lg p-2 shrink-0 [&_svg]:block [&_svg]:w-full [&_svg]:h-full" style="width: 140px; height: 140px;">
            {!! $qrSvg !!}
            <i class="fa-solid fa-arrow-down signage-qr-arrow absolute -top-9 left-1/2 text-3xl text-emerald-400 drop-shadow-lg" aria-hidden="true"></i>
        </span>
    </a>

</body>
</html>
