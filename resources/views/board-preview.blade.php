<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="description" content="A read-only preview of a past MinesweepOnline board.">
    <title>Board Preview — MinesweepOnline</title>
    <meta name="theme-color" content="#0f172a">
    <meta property="og:title" content="MinesweepOnline — Board Preview">
    <meta property="og:description" content="{{ $board->width }}×{{ $board->height }} board, {{ number_format($board->mine_count) }} mines.">
    <meta property="og:type" content="website">
    @vite(['resources/css/app.css', 'resources/js/board-preview.js'])
</head>
<body class="overflow-hidden bg-slate-900 text-slate-100 select-none">

    <canvas id="preview-canvas" class="block touch-none fixed inset-0"></canvas>

    {{-- Header bar --}}
    <div class="fixed top-0 inset-x-0 z-10 bg-slate-900/90 backdrop-blur-xs border-b border-slate-700">
        <div class="px-4 py-2.5 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-sm">
            <span class="font-bold text-emerald-400 shrink-0">MinesweepOnline</span>
            <span class="text-slate-500 shrink-0">·</span>
            <span class="text-slate-300 font-mono shrink-0">
                {{ $board->width }}×{{ $board->height }}
                <span class="text-slate-500">— {{ number_format($board->mine_count) }} mines</span>
            </span>
            @php
                // The shared public board (no slug) keeps a stale 'playing'/'new'
                // status forever once superseded — only is_current flips. Private
                // rooms get a real 'ended' status instead, so leave those alone.
                $isSupersededPublicBoard = is_null($board->slug) && ! $board->is_current && $board->status !== 'won';
                $displayStatus = $isSupersededPublicBoard ? 'past' : $board->status;
                $statusColor = match($displayStatus) {
                    'new'     => 'text-slate-400 bg-slate-700/50',
                    'playing' => 'text-emerald-400 bg-emerald-900/40',
                    'won'     => 'text-amber-400 bg-amber-900/40',
                    default   => 'text-slate-400 bg-slate-700/50',
                };
            @endphp
            <span class="px-2 py-0.5 rounded text-xs font-medium shrink-0 {{ $statusColor }}">{{ $displayStatus }}</span>
            @if (!empty($mutations))
                <div class="flex flex-wrap gap-1">
                    @foreach ($mutations as $m)
                        @php $mutDef = config("game.mutations.{$m}"); @endphp
                        <span class="text-xs border border-slate-600 bg-slate-700 text-slate-300 px-1.5 py-0.5 rounded-full">
                            {{ $mutDef['icon'] ?? '' }} {{ $mutDef['name'] ?? $m }}
                        </span>
                    @endforeach
                </div>
            @endif
            @if ($topScore && $topScore->score > 0)
                <span class="text-slate-400 text-xs shrink-0 ml-auto">
                    Top score: <span class="text-emerald-400 font-mono">{{ number_format($topScore->score) }}</span>
                    @if ($topScore->player)
                        <span class="text-slate-500">({{ $topScore->player->username }})</span>
                    @endif
                </span>
            @endif
        </div>
        <p class="px-4 pb-2 text-xs text-slate-500">
            <i class="fa-solid fa-eye"></i> Read-only preview of a past board — drag to pan, scroll or pinch to zoom.
        </p>
    </div>

    {{-- Zoom controls --}}
    <div class="fixed bottom-4 right-4 z-10 flex flex-col gap-1.5">
        <button id="btn-zoom-in" type="button"
                class="w-9 h-9 rounded-lg bg-slate-800/90 border border-slate-700 text-slate-200 hover:bg-slate-700 transition font-bold">+</button>
        <button id="btn-zoom-out" type="button"
                class="w-9 h-9 rounded-lg bg-slate-800/90 border border-slate-700 text-slate-200 hover:bg-slate-700 transition font-bold">−</button>
        <button id="btn-zoom-reset" type="button" title="Fit to screen"
                class="w-9 h-9 rounded-lg bg-slate-800/90 border border-slate-700 text-slate-200 hover:bg-slate-700 transition">
            <i class="fa-solid fa-compress"></i>
        </button>
    </div>

    <script>window.BOARD_STATE = @json($boardState);</script>
</body>
</html>
