<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $player->username }} — MinesweepOnline</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-900 text-slate-100">

<div class="max-w-2xl mx-auto px-4 py-8">

    {{-- Back link --}}
    <a href="{{ url('/') }}" class="inline-flex items-center gap-1.5 text-sm text-slate-400 hover:text-emerald-400 transition mb-6">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
        </svg>
        Back to game
    </a>

    {{-- Player header --}}
    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl mb-4">
        <div class="flex items-center gap-4">
            <span class="shrink-0 w-14 h-14 rounded-full border-4 border-slate-600 shadow-lg"
                  style="background: {{ $player->color }}"></span>
            <div class="min-w-0">
                <h1 class="text-2xl font-bold text-slate-100 truncate">{{ $player->username }}</h1>
                <p class="text-sm text-slate-400 mt-0.5">
                    Joined {{ $player->created_at->diffForHumans() }}
                    @if ($player->last_active_at)
                        &middot; Last active {{ $player->last_active_at->diffForHumans() }}
                    @endif
                </p>
            </div>
        </div>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-3 gap-3 mb-4">
        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-4 text-center shadow">
            <p class="text-xs text-slate-400 uppercase tracking-wide mb-1">Lifetime Score</p>
            <p class="text-2xl font-bold font-mono text-emerald-400">
                {{ number_format($player->lifetime_score + $player->score) }}
            </p>
        </div>
        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-4 text-center shadow">
            <p class="text-xs text-slate-400 uppercase tracking-wide mb-1">Current Game</p>
            <p class="text-2xl font-bold font-mono {{ $player->score >= 0 ? 'text-emerald-400' : 'text-red-400' }}">
                {{ number_format($player->score) }}
            </p>
        </div>
        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-4 text-center shadow">
            <p class="text-xs text-slate-400 uppercase tracking-wide mb-1">Cells Cleared</p>
            <p class="text-2xl font-bold font-mono text-slate-200">
                {{ number_format($player->cells_cleared) }}
            </p>
            <p class="text-xs text-slate-500 mt-0.5">this game</p>
        </div>
    </div>

    {{-- Career stats --}}
    <div class="grid grid-cols-2 gap-3 mb-4">
        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-4 shadow">
            <p class="text-xs text-slate-400 uppercase tracking-wide mb-2">Games Played</p>
            <p class="text-2xl font-bold font-mono text-slate-200">{{ number_format($gamesPlayed) }}</p>
        </div>
        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-4 shadow">
            <p class="text-xs text-slate-400 uppercase tracking-wide mb-2">Best Single-Game Score</p>
            @if ($bestScore !== null)
                <p class="text-2xl font-bold font-mono {{ $bestScore >= 0 ? 'text-emerald-400' : 'text-red-400' }}">
                    {{ number_format($bestScore) }}
                </p>
            @else
                <p class="text-2xl font-bold font-mono text-slate-500">—</p>
            @endif
        </div>
        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-4 shadow">
            <p class="text-xs text-slate-400 uppercase tracking-wide mb-2">Mines Hit</p>
            <p class="text-2xl font-bold font-mono text-red-400">{{ number_format($minesHit) }}</p>
        </div>
        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-4 shadow">
            <p class="text-xs text-slate-400 uppercase tracking-wide mb-2">Avg Cells / Game</p>
            <p class="text-2xl font-bold font-mono text-slate-200">{{ number_format($avgCells) }}</p>
        </div>
    </div>

    {{-- Achievements --}}
    @if ($achievements->isNotEmpty())
        @php
            $unlockedList = collect();
            $lockedVisible = collect();
            $lockedHiddenCount = 0;
            foreach ($achievements as $achievement) {
                $unlocked = $unlockedAchievements->get($achievement->key);
                if ($unlocked) {
                    $unlockedList->push([$achievement, $unlocked]);
                } elseif ($achievement->hidden) {
                    $lockedHiddenCount++;
                } else {
                    $lockedVisible->push($achievement);
                }
            }
        @endphp
    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl mb-4">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <h2 class="text-lg font-semibold">Achievements
                <span class="ml-2 text-sm font-normal text-slate-400">
                    ({{ $unlockedAchievements->count() }}/{{ $achievements->count() }})
                </span>
            </h2>
            @if ($lockedVisible->isNotEmpty() || $lockedHiddenCount > 0)
                <label class="flex items-center gap-2 cursor-pointer select-none text-xs text-slate-400">
                    <input type="checkbox" id="toggle-locked-achievements"
                        class="rounded border-slate-600 bg-slate-900 text-emerald-500 focus:ring-emerald-500">
                    Show locked achievements
                </label>
            @endif
        </div>
        <div class="space-y-2">
            @foreach ($unlockedList as [$achievement, $unlocked])
                <div class="bg-slate-900 border border-slate-700 rounded-xl p-3 flex items-start gap-3">
                    <span class="shrink-0 w-10 h-10 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center text-lg text-yellow-400">
                        @if ($achievement->icon)
                            @if ($achievement->iconIsUrl())
                                <img src="{{ $achievement->icon }}" alt="" class="w-6 h-6 object-contain">
                            @else
                                <i class="{{ $achievement->icon }}"></i>
                            @endif
                        @else
                            <i class="fa-solid fa-trophy"></i>
                        @endif
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                            <p class="text-sm font-medium text-slate-100">{{ $achievement->name }}</p>
                            <p class="text-[10px] text-emerald-400 shrink-0">
                                {{ \Illuminate\Support\Carbon::parse($unlocked->pivot->unlocked_at)->diffForHumans() }}
                            </p>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5">{{ $achievement->description }}</p>
                    </div>
                </div>
            @endforeach

            @if ($lockedVisible->isNotEmpty() || $lockedHiddenCount > 0)
                <div id="locked-achievements" class="hidden space-y-2">
                    @foreach ($lockedVisible as $achievement)
                        <div class="bg-slate-900 border border-slate-700 rounded-xl p-3 flex items-start gap-3">
                            <span class="shrink-0 w-10 h-10 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center text-lg text-slate-500 grayscale opacity-60">
                                @if ($achievement->icon)
                                    @if ($achievement->iconIsUrl())
                                        <img src="{{ $achievement->icon }}" alt="" class="w-6 h-6 object-contain grayscale opacity-60">
                                    @else
                                        <i class="{{ $achievement->icon }}"></i>
                                    @endif
                                @else
                                    <i class="fa-solid fa-trophy"></i>
                                @endif
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium text-slate-500">{{ $achievement->name }}</p>
                                <p class="text-xs text-slate-500 mt-0.5">{{ $achievement->description }}</p>
                                @if ($achievement->unlock_type === 'condition')
                                    <p class="text-[10px] text-slate-600 mt-1 font-mono">
                                        {{ number_format($achievement->currentValueFor($player)) }} / {{ number_format($achievement->condition_threshold) }}
                                    </p>
                                @endif
                            </div>
                        </div>
                    @endforeach

                    @if ($lockedHiddenCount > 0)
                        <div class="bg-slate-900/60 border border-dashed border-slate-700 rounded-xl p-3 flex items-center gap-3">
                            <span class="shrink-0 w-10 h-10 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center text-lg text-slate-500 grayscale opacity-60">
                                <i class="fa-solid fa-question"></i>
                            </span>
                            <p class="text-sm text-slate-500">
                                +{{ $lockedHiddenCount }} Hidden Achievement{{ $lockedHiddenCount === 1 ? '' : 's' }}
                            </p>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
    @endif

    {{-- Private game history --}}
    @if ($boardScores->isNotEmpty())
    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl">
        <h2 class="text-lg font-semibold mb-4">Private Game History
            <span class="ml-2 text-sm font-normal text-slate-400">({{ $boardScores->count() }})</span>
        </h2>
        <div class="overflow-x-auto">
            <table class="w-full min-w-max text-sm">
                <thead>
                    <tr class="text-left text-slate-400 border-b border-slate-700">
                        <th class="pb-2 pr-4">Board</th>
                        <th class="pb-2 pr-4 text-right">Score</th>
                        <th class="pb-2 pr-4 text-right">Cells</th>
                        <th class="pb-2 pr-4">Status</th>
                        <th class="pb-2">Played</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-700/60">
                    @foreach ($boardScores as $bs)
                    <tr class="hover:bg-slate-700/30">
                        <td class="py-2 pr-4">
                            @if ($bs->board)
                                <a href="{{ route('room.show', ['room' => $bs->board->slug]) }}"
                                   class="text-emerald-400 hover:text-emerald-300 transition font-mono text-xs">
                                    {{ $bs->board->width }}×{{ $bs->board->height }}
                                </a>
                                <span class="text-slate-500 text-xs ml-1">({{ number_format($bs->board->mine_count) }} mines)</span>
                            @else
                                <span class="text-slate-500 text-xs">Deleted board</span>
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
                        <td class="py-2 pr-4">
                            @if ($bs->board?->status === 'won')
                                <span class="px-1.5 py-0.5 rounded text-xs bg-emerald-900/60 text-emerald-300 border border-emerald-800">Won</span>
                            @elseif ($bs->board?->status === 'playing')
                                <span class="px-1.5 py-0.5 rounded text-xs bg-blue-900/60 text-blue-300 border border-blue-800">Active</span>
                            @else
                                <span class="px-1.5 py-0.5 rounded text-xs bg-slate-700 text-slate-400">—</span>
                            @endif
                        </td>
                        <td class="py-2 text-slate-400 text-xs whitespace-nowrap">
                            {{ $bs->updated_at->diffForHumans() }}
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

</div>

<script>
    document.getElementById('toggle-locked-achievements')?.addEventListener('change', (e) => {
        document.getElementById('locked-achievements')?.classList.toggle('hidden', !e.target.checked);
    });
</script>

</body>
</html>
