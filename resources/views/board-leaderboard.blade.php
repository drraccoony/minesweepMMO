<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leaderboard — {{ $board->width }}×{{ $board->height }} board — MinesweepOnline</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-900 text-slate-100">

<div class="max-w-2xl mx-auto px-4 py-8">

    {{-- Back link --}}
    <a href="{{ url()->previous('/') }}" class="inline-flex items-center gap-1.5 text-sm text-slate-400 hover:text-emerald-400 transition mb-6">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
        </svg>
        Back
    </a>

    {{-- Board header --}}
    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl mb-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-slate-100">
                    Leaderboard
                    <span class="text-slate-400 font-mono text-base font-normal ml-1">
                        {{ $board->width }}×{{ $board->height }}
                    </span>
                </h1>
                <p class="text-sm text-slate-400 mt-0.5">
                    {{ number_format($board->mine_count) }} mines
                    &middot; Started {{ $board->created_at->diffForHumans() }}
                </p>
            </div>
            @php
                $statusColor = match ($board->status) {
                    'new' => 'text-slate-400 bg-slate-700/50',
                    'playing' => 'text-emerald-400 bg-emerald-900/40',
                    'won' => 'text-amber-400 bg-amber-900/40',
                    default => 'text-slate-400 bg-slate-700/50',
                };
            @endphp
            <span class="px-2.5 py-1 rounded-lg text-xs font-medium {{ $statusColor }}">{{ $board->status }}</span>
        </div>

        @if (! empty($board->mutations))
            <div class="flex flex-wrap gap-1 mt-3">
                @foreach ($board->mutations as $m)
                    @php $mutDef = config("game.mutations.{$m}"); @endphp
                    <span class="text-xs border border-slate-600 bg-slate-700 text-slate-300 px-1.5 py-0.5 rounded-full">
                        {{ $mutDef['icon'] ?? '' }} {{ $mutDef['name'] ?? $m }}
                    </span>
                @endforeach
            </div>
        @endif

        <a href="{{ $previewUrl }}" target="_blank" rel="noopener noreferrer"
           class="inline-flex items-center gap-1.5 mt-4 px-3 py-1.5 rounded-lg text-xs font-semibold
                  bg-slate-700 hover:bg-slate-600 text-slate-200 transition">
            <i class="fa-solid fa-eye"></i> View board
        </a>
    </div>

    {{-- Scores --}}
    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl">
        <h2 class="text-lg font-semibold mb-4">Scores
            <span class="ml-2 text-sm font-normal text-slate-400">({{ $scores->count() }})</span>
        </h2>

        @if ($scores->isEmpty())
            <div class="text-center py-6">
                <i class="fa-solid fa-ranking-star text-2xl text-slate-600 mb-2"></i>
                <p class="text-sm text-slate-500">No scores recorded for this board yet.</p>
            </div>
        @else
            @if ($scores->contains(fn ($bs) => $bs->win_flag_bonus > 0))
                <p class="text-xs text-slate-400 mb-3">
                    <span class="text-amber-400 font-mono">+N</span> next to a score is the
                    win-flag bonus — already included in the total, it's just a breakdown of how many
                    mines that player correctly flagged when the game was won.
                </p>
            @endif
            <div class="overflow-x-auto">
                <table class="w-full min-w-max text-sm">
                    <thead>
                        <tr class="text-left text-slate-400 border-b border-slate-700">
                            <th class="pb-2 pr-4 w-10">#</th>
                            <th class="pb-2 pr-4">Player</th>
                            <th class="pb-2 pr-4 text-right">Score</th>
                            <th class="pb-2 pr-4 text-right">Cells</th>
                            {{-- <th class="pb-2 pr-4 text-right">Flags</th> --}}
                            <th class="pb-2 text-right">Mines hit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-700/60">
                        @foreach ($scores as $i => $bs)
                            <tr class="hover:bg-slate-700/30 {{ session('player_id') == $bs->player_id ? 'bg-emerald-900/10' : '' }}">
                                <td class="py-2 pr-4 text-slate-500 font-mono">
                                    @if ($i === 0) <i class="fa-solid fa-trophy text-yellow-400"></i>
                                    @else {{ $i + 1 }}
                                    @endif
                                </td>
                                <td class="py-2 pr-4">
                                    @if ($bs->player)
                                        <a href="{{ route('player.profile', ['username' => $bs->player->username]) }}"
                                           class="inline-flex items-center gap-2 text-slate-200 hover:text-emerald-400 transition min-w-0">
                                            <span class="shrink-0 w-3 h-3 rounded-full border border-slate-600"
                                                  style="background: {{ $bs->player->color }}"></span>
                                            <span class="truncate">{{ $bs->player->username }}</span>
                                        </a>
                                    @else
                                        <span class="text-slate-500">Deleted player</span>
                                    @endif
                                </td>
                                <td class="py-2 pr-4 text-right tabular-nums font-mono
                                           {{ $bs->score >= 0 ? 'text-emerald-400' : 'text-red-400' }}">
                                    {{ number_format($bs->score) }}
                                    @if ($bs->win_flag_bonus)
                                        <span class="text-xs text-amber-400 ml-0.5">+{{ number_format($bs->win_flag_bonus) }}</span>
                                    @endif
                                </td>
                                <td class="py-2 pr-4 text-right tabular-nums text-slate-300">
                                    {{ number_format($bs->cells_cleared) }}
                                </td>
                                {{-- <td class="py-2 pr-4 text-right tabular-nums text-slate-300">
                                    {{ number_format($bs->flags_placed) }}
                                </td> --}}
                                <td class="py-2 text-right tabular-nums {{ $bs->mines_hit > 0 ? 'text-red-400' : 'text-slate-300' }}">
                                    {{ number_format($bs->mines_hit) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

</div>

</body>
</html>
