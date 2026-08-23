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
    </style>
</head>
<body class="overflow-hidden bg-slate-900 text-slate-100 select-none">

    <canvas id="signage-canvas" class="block fixed inset-0"></canvas>

    {{-- Top-5 leaderboard --}}
    <div class="fixed top-6 left-6 z-10 bg-slate-900/90 border border-slate-700 rounded-2xl p-4 shadow-2xl w-72">
        <h2 class="text-xs text-slate-500 uppercase tracking-wide mb-2 flex items-center gap-1.5">
            <i class="fa-solid fa-ranking-star text-emerald-400"></i> Leaderboard
        </h2>
        <ol id="signage-leaderboard" class="space-y-1.5"></ol>
        <p id="signage-status" class="text-xs text-slate-500 font-mono mt-1"></p>
    </div>

    {{-- Join QR code --}}
    <a href="{{ $joinUrl }}"
       class="fixed bottom-6 right-6 z-10 flex items-end gap-3 bg-slate-900/90 border border-slate-700 rounded-2xl p-4 shadow-2xl">
        <span class="text-right">
            <span class="block text-lg font-bold text-emerald-400 leading-tight">Join the board!</span>
            <span class="block text-xs text-slate-400 font-mono mt-0.5">{{ preg_replace('#^https?://#', '', rtrim($joinUrl, '/')) }}</span>
        </span>
        <span class="bg-white rounded-lg p-2 shrink-0 [&_svg]:block [&_svg]:w-full [&_svg]:h-full" style="width: 140px; height: 140px;">
            {!! $qrSvg !!}
        </span>
    </a>

</body>
</html>
