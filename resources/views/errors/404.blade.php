<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Page Not Found | MinesweepOnline</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-900 text-slate-100 flex items-center justify-center p-4">

<div class="w-full max-w-md text-center">

    @php
        // A real (adjacency-consistent) 5x5 board state: one exploded mine,
        // two other revealed mines, and correct neighbor-count numbers.
        $cells = [
            ['type' => 'n', 'n' => 0], ['type' => 'n', 'n' => 0], ['type' => 'n', 'n' => 0], ['type' => 'n', 'n' => 1], ['type' => 'mine'],
            ['type' => 'n', 'n' => 0], ['type' => 'n', 'n' => 1], ['type' => 'n', 'n' => 1], ['type' => 'n', 'n' => 2], ['type' => 'n', 'n' => 1],
            ['type' => 'n', 'n' => 1], ['type' => 'n', 'n' => 2], ['type' => 'hit'],          ['type' => 'n', 'n' => 1], ['type' => 'n', 'n' => 0],
            ['type' => 'mine'],          ['type' => 'n', 'n' => 2], ['type' => 'n', 'n' => 2], ['type' => 'n', 'n' => 2], ['type' => 'n', 'n' => 1],
            ['type' => 'n', 'n' => 1], ['type' => 'n', 'n' => 1], ['type' => 'n', 'n' => 1], ['type' => 'mine'],          ['type' => 'n', 'n' => 1],
        ];

        $numberColors = [
            1 => 'text-sky-400',
            2 => 'text-emerald-400',
            3 => 'text-amber-400',
            4 => 'text-purple-400',
        ];
    @endphp

    <div class="inline-grid grid-cols-5 gap-1 mb-6">
        @foreach ($cells as $cell)
            @php
                $cellClasses = match ($cell['type']) {
                    'hit' => 'bg-red-900/60 border-red-700',
                    'mine' => 'bg-slate-700 border-slate-600',
                    default => 'bg-slate-800 border-slate-700',
                };
            @endphp
            <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-md flex items-center justify-center text-sm sm:text-base font-bold border {{ $cellClasses }} {{ $numberColors[$cell['n'] ?? 0] ?? '' }}">
                @if ($cell['type'] === 'hit')
                    💥
                @elseif ($cell['type'] === 'mine')
                    
                @elseif ($cell['n'] > 0)
                    {{ $cell['n'] }}
                @endif
            </div>
        @endforeach
    </div>

    <h1 class="text-3xl font-bold text-white mb-2">404... You hit a mine.</h1>
    <p class="text-slate-400 mb-8">
        This page doesn't exist. Maybe it got cleared, or maybe you should have flagged it first.
    </p>

    <a href="{{ url('/') }}"
       class="inline-flex items-center gap-2 px-5 py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-semibold transition">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
        </svg>
        Back to the board
    </a>

</div>

</body>
</html>
