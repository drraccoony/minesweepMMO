<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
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

    {{-- Flash messages --}}
    @if (session('success'))
        <div class="mb-4 px-4 py-3 rounded-lg bg-emerald-900/60 border border-emerald-700 text-emerald-300 text-sm">
            {{ session('success') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="mb-4 px-4 py-3 rounded-lg bg-red-900/60 border border-red-700 text-red-300 text-sm">
            <ul class="list-disc list-inside space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Player header --}}
    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl mb-4">
        <div class="flex items-start justify-between gap-4">
            <div class="flex items-center gap-4 min-w-0">
                <span class="relative overflow-hidden shrink-0 w-14 h-14 rounded-full border-4 border-slate-600 shadow-lg"
                      style="background: {{ $player->color }}">
                    @if ($player->gravatarUrl(112) && ($player->show_gravatar_avatar || session('player_id') == $player->id))
                        <img id="gravatar-avatar-img" src="{{ $player->gravatarUrl(112) }}" alt=""
                             class="absolute inset-0 w-full h-full object-cover {{ $player->show_gravatar_avatar ? '' : 'hidden' }}"
                             onerror="this.remove()">
                    @endif
                </span>
                <div class="min-w-0">
                    @if (session('player_id') == $player->id)
                        <div id="username-display" class="flex items-center gap-2">
                            <h1 class="text-2xl font-bold text-slate-100 truncate">{{ $player->username }}</h1>
                            <button type="button" id="btn-edit-username"
                                class="shrink-0 text-slate-500 hover:text-emerald-400 transition"
                                title="Change username">
                                <i class="fa-solid fa-pen text-sm"></i>
                            </button>
                        </div>
                        <div id="username-edit-form" class="hidden items-center gap-2 mt-0.5">
                            <input id="username-input" type="text" minlength="2" maxlength="30"
                                   value="{{ $player->username }}"
                                   class="bg-slate-900 border border-slate-600 rounded-lg px-2 py-1 text-white text-sm w-40
                                          focus:outline-none focus:border-emerald-500">
                            <button type="button" id="btn-save-username"
                                class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-700 hover:bg-emerald-600 text-white transition">
                                Save
                            </button>
                            <button type="button" id="btn-cancel-username"
                                class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-700 hover:bg-slate-600 text-white transition">
                                Cancel
                            </button>
                        </div>
                        <p id="username-error" class="hidden text-xs text-red-400 mt-1"></p>
                    @else
                        <h1 class="text-2xl font-bold text-slate-100 truncate">{{ $player->username }}</h1>
                    @endif
                    <p class="text-sm text-slate-400 mt-0.5">
                        Joined {{ $player->created_at->diffForHumans() }}
                        @if ($player->last_active_at)
                            &middot; Last active {{ $player->last_active_at->diffForHumans() }}
                        @endif
                    </p>
                    @if (session('player_id') == $player->id)
                        <p class="text-xs text-slate-500 mt-1">
                            <i class="fa-solid fa-circle-info"></i>
                            Want a custom avatar? Set one up with
                            <a href="https://gravatar.com" target="_blank" rel="noopener noreferrer"
                               class="text-emerald-400 hover:text-emerald-300 underline">Gravatar</a>
                            using the email on your account. It'll show up here automatically.
                        </p>
                        <div id="email-display" class="flex items-center gap-2 mt-2">
                            <span class="text-xs text-slate-400">
                                <i class="fa-solid fa-envelope"></i>
                                <span id="email-text">{{ $player->email ?? 'No email set' }}</span>
                            </span>
                            <button type="button" id="btn-edit-email"
                                class="shrink-0 text-slate-500 hover:text-emerald-400 transition"
                                title="Change email">
                                <i class="fa-solid fa-pen text-sm"></i>
                            </button>
                        </div>
                        <div id="email-edit-form" class="hidden items-center gap-2 mt-2">
                            <input id="email-input" type="email" maxlength="254" placeholder="you@example.com"
                                   value="{{ $player->email }}"
                                   class="bg-slate-900 border border-slate-600 rounded-lg px-2 py-1 text-white text-sm w-52
                                          focus:outline-none focus:border-emerald-500">
                            <button type="button" id="btn-save-email"
                                class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-700 hover:bg-emerald-600 text-white transition">
                                Save
                            </button>
                            <button type="button" id="btn-cancel-email"
                                class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-700 hover:bg-slate-600 text-white transition">
                                Cancel
                            </button>
                        </div>
                        <p id="email-error" class="hidden text-xs text-red-400 mt-1"></p>
                        <div class="flex items-center gap-4 mt-2">
                            <label class="flex items-center gap-1.5 text-xs text-slate-400 cursor-pointer">
                                <input type="checkbox" id="toggle-gravatar-avatar"
                                       {{ $player->show_gravatar_avatar ? 'checked' : '' }}
                                       class="accent-emerald-500 w-3.5 h-3.5">
                                Show Gravatar avatar
                            </label>
                            <label class="flex items-center gap-1.5 text-xs text-slate-400 cursor-pointer">
                                <input type="checkbox" id="toggle-gravatar-bio"
                                       {{ $player->show_gravatar_bio ? 'checked' : '' }}
                                       class="accent-emerald-500 w-3.5 h-3.5">
                                Show Gravatar bio
                            </label>
                        </div>
                    @endif
                </div>
            </div>
            @if (session('player_id') != $player->id)
                <button type="button" id="btn-open-report"
                    class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold
                           bg-slate-700 hover:bg-red-900/60 text-slate-300 hover:text-red-300 border border-slate-600 hover:border-red-800 transition">
                    <i class="fa-solid fa-flag"></i> Report
                </button>
            @endif
        </div>

        @if ($gravatarBio && ($player->show_gravatar_bio || session('player_id') == $player->id))
            <p id="gravatar-bio-text" class="text-sm text-slate-300 leading-relaxed mt-4 pt-4 border-t border-slate-700 {{ $player->show_gravatar_bio ? '' : 'hidden' }}">
                {{ $gravatarBio }}
            </p>
        @endif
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

            @if ($unlockedList->isEmpty())
                <div class="text-center py-6">
                    <i class="fa-solid fa-trophy text-2xl text-slate-600 mb-2"></i>
                    <p class="text-sm text-slate-500">
                        @if (session('player_id') == $player->id)
                            No achievements unlocked yet. Keep playing to earn some!
                        @else
                            {{ $player->username }} hasn't unlocked any achievements yet.
                        @endif
                    </p>
                </div>
            @endif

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

    {{-- Main game history (public board) --}}
    @if ($publicGameScores->isNotEmpty())
    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl mb-4">
        <h2 class="text-lg font-semibold mb-4">Main Game History
            <span class="ml-2 text-sm font-normal text-slate-400">({{ $publicGameScores->count() }})</span>
        </h2>
        <div class="overflow-x-auto">
            <table class="w-full min-w-max text-sm">
                <thead>
                    <tr class="text-left text-slate-400 border-b border-slate-700">
                        <th class="pb-2 pr-4">Board</th>
                        <th class="pb-2 pr-4">Pos</th>
                        <th class="pb-2 pr-4 text-right">Score</th>
                        <th class="pb-2 pr-4 text-right">Cells</th>
                        <th class="pb-2 pr-4">Status</th>
                        <th class="pb-2">Played</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-700/60">
                    @foreach ($publicGameScores as $bs)
                    <tr class="hover:bg-slate-700/30">
                        <td class="py-2 pr-4">
                            @if ($bs->board)
                                <a href="{{ route('board.leaderboard', ['board' => $bs->board->id]) }}"
                                   class="text-emerald-400 hover:text-emerald-300 transition font-mono text-xs">
                                    {{ $bs->board->width }}×{{ $bs->board->height }}
                                </a>
                                <span class="text-slate-500 text-xs ml-1">({{ number_format($bs->board->mine_count) }} mines)</span>
                            @else
                                <span class="text-slate-500 text-xs">Deleted board</span>
                            @endif
                        </td>
                        <td class="py-2 pr-4 text-slate-400 font-mono">
                            {{ $bs->rank ? '#'.$bs->rank : '—' }}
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
                            @elseif ($bs->board)
                                {{-- Every row here is a superseded board, so it's never still "Active" --}}
                                <span class="px-1.5 py-0.5 rounded text-xs bg-slate-700 text-slate-400">Past</span>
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

    {{-- Private game history --}}
    @if ($privateGameScores->isNotEmpty())
    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl">
        <h2 class="text-lg font-semibold">Private Game History
            <span class="ml-2 text-sm font-normal text-slate-400">({{ $privateGameScores->count() }})</span>
        </h2>
        @if (session('player_id') == $player->id)
        <p class="text-xs text-slate-500 mt-1">
            <i class="fa-solid fa-circle-info"></i>
            You can click to view private games here, but other players cannot. If you want to share a private game, you can give them the link to the board.
        </p>
        @endif
        <div class="overflow-x-auto pt-4">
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
                    @foreach ($privateGameScores as $bs)
                    <tr class="hover:bg-slate-700/30">
                        <td class="py-2 pr-4">
                            @if ($bs->board)
                                @if (session('player_id') == $player->id)
                                    <a href="{{ route('room.show', ['room' => $bs->board->slug]) }}"
                                       class="text-emerald-400 hover:text-emerald-300 transition font-mono text-xs">
                                        {{ $bs->board->width }}×{{ $bs->board->height }}
                                    </a>
                                @else
                                    <span class="text-slate-400 font-mono text-xs">
                                        {{ $bs->board->width }}×{{ $bs->board->height }}
                                    </span>
                                @endif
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

@if (session('player_id') != $player->id)
    {{-- Report modal --}}
    <div id="report-modal"
         class="{{ $errors->any() ? '' : 'hidden' }} fixed inset-0 z-40 flex items-center justify-center bg-black/70 px-4">
        <div class="bg-slate-800 border border-slate-700 rounded-2xl shadow-2xl w-full max-w-sm p-6">
            <div class="flex items-center justify-between mb-1">
                <h2 class="text-lg font-semibold text-slate-100">
                    <i class="fa-solid fa-flag text-red-400 mr-1.5"></i> Report {{ $player->username }}
                </h2>
                <button type="button" id="btn-close-report" aria-label="Close"
                    class="text-slate-400 hover:text-white transition text-xl leading-none">&times;</button>
            </div>
            <p class="text-slate-400 text-sm mb-4">
                Tell us what happened. Our admins will review this report.
            </p>
            <form method="POST" action="{{ route('player.report', $player->username) }}">
                @csrf
                <textarea name="reason" rows="4" minlength="5" maxlength="500" required
                    placeholder="e.g. Offensive username, griefing, cheating, suspected bot..."
                    class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm
                           focus:outline-none focus:border-red-400 transition">{{ old('reason') }}</textarea>
                <div class="flex items-center justify-end gap-2 mt-4">
                    <button type="button" id="btn-cancel-report"
                        class="px-4 py-1.5 rounded-lg text-sm font-semibold bg-slate-700 hover:bg-slate-600 text-white transition">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-4 py-1.5 rounded-lg text-sm font-semibold bg-red-700 hover:bg-red-600 text-white transition">
                        Submit Report
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

<script>
    document.getElementById('toggle-locked-achievements')?.addEventListener('change', (e) => {
        document.getElementById('locked-achievements')?.classList.toggle('hidden', !e.target.checked);
    });

    (function () {
        const modal = document.getElementById('report-modal');
        if (!modal) return;
        const open  = () => modal.classList.remove('hidden');
        const close = () => modal.classList.add('hidden');
        document.getElementById('btn-open-report')?.addEventListener('click', open);
        document.getElementById('btn-close-report')?.addEventListener('click', close);
        document.getElementById('btn-cancel-report')?.addEventListener('click', close);
        modal.addEventListener('click', (e) => { if (e.target === modal) close(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
    })();

    (function () {
        const displayEl  = document.getElementById('username-display');
        const formEl     = document.getElementById('username-edit-form');
        const editBtn    = document.getElementById('btn-edit-username');
        const saveBtn    = document.getElementById('btn-save-username');
        const cancelBtn  = document.getElementById('btn-cancel-username');
        const input      = document.getElementById('username-input');
        const errorEl    = document.getElementById('username-error');
        if (!editBtn || !formEl || !input) return;

        const showError = (msg) => {
            errorEl.textContent = msg;
            errorEl.classList.remove('hidden');
        };
        const hideError = () => errorEl.classList.add('hidden');

        const open = () => {
            hideError();
            input.value = displayEl.querySelector('h1').textContent;
            displayEl.classList.add('hidden');
            formEl.classList.remove('hidden');
            formEl.classList.add('flex');
            input.focus();
            input.select();
        };
        const close = () => {
            formEl.classList.add('hidden');
            formEl.classList.remove('flex');
            displayEl.classList.remove('hidden');
        };

        editBtn.addEventListener('click', open);
        cancelBtn.addEventListener('click', close);
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') close();
            if (e.key === 'Enter') saveBtn.click();
        });

        saveBtn.addEventListener('click', async () => {
            const username = input.value.trim();
            const current  = displayEl.querySelector('h1').textContent;
            if (!username || username === current) { close(); return; }

            hideError();
            saveBtn.disabled = true;
            saveBtn.textContent = 'Saving…';

            const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
            let data;
            try {
                const res = await fetch('/player/username', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ username }),
                });
                data = await res.json();
            } catch {
                data = { ok: false, reason: 'network_error' };
            }

            saveBtn.disabled = false;
            saveBtn.textContent = 'Save';

            if (!data.ok) {
                const messages = {
                    username_taken: 'That username is already taken.',
                    rate_limited: 'You can only change your username occasionally — try again later.',
                    no_session: 'Your session expired — please refresh the page.',
                };
                showError(messages[data.reason] ?? 'Could not update username — please try again.');
                return;
            }

            // Keep the cached rejoin credentials (used by the game page) in sync.
            try {
                const raw = localStorage.getItem('minesweeper_player');
                if (raw) {
                    const saved = JSON.parse(raw);
                    saved.username = data.username;
                    localStorage.setItem('minesweeper_player', JSON.stringify(saved));
                }
            } catch { /* ignore malformed/inaccessible localStorage */ }

            displayEl.querySelector('h1').textContent = data.username;
            document.title = `${data.username} — MinesweepOnline`;
            close();
        });
    })();

    (function () {
        const displayEl  = document.getElementById('email-display');
        const formEl     = document.getElementById('email-edit-form');
        const editBtn    = document.getElementById('btn-edit-email');
        const saveBtn    = document.getElementById('btn-save-email');
        const cancelBtn  = document.getElementById('btn-cancel-email');
        const input      = document.getElementById('email-input');
        const errorEl    = document.getElementById('email-error');
        if (!editBtn || !formEl || !input) return;

        const showError = (msg) => {
            errorEl.textContent = msg;
            errorEl.classList.remove('hidden');
        };
        const hideError = () => errorEl.classList.add('hidden');

        const open = () => {
            hideError();
            displayEl.classList.add('hidden');
            formEl.classList.remove('hidden');
            formEl.classList.add('flex');
            input.focus();
            input.select();
        };
        const close = () => {
            formEl.classList.add('hidden');
            formEl.classList.remove('flex');
            displayEl.classList.remove('hidden');
        };

        editBtn.addEventListener('click', open);
        cancelBtn.addEventListener('click', close);
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') close();
            if (e.key === 'Enter') saveBtn.click();
        });

        saveBtn.addEventListener('click', async () => {
            const email   = input.value.trim();
            const current = input.dataset.current ?? '';
            if (email === current) { close(); return; }

            hideError();
            saveBtn.disabled = true;
            saveBtn.textContent = 'Saving…';

            const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
            let data;
            try {
                const res = await fetch('/player/email', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ email }),
                });
                data = await res.json();
            } catch {
                data = { ok: false, reason: 'network_error' };
            }

            saveBtn.disabled = false;
            saveBtn.textContent = 'Save';

            if (!data.ok) {
                const messages = {
                    email_taken: 'That email is already in use by another account.',
                    rate_limited: 'You can only change your email occasionally — try again later.',
                    no_session: 'Your session expired — please refresh the page.',
                };
                showError(messages[data.reason] ?? 'Could not update email — please try again.');
                return;
            }

            input.dataset.current = data.email ?? '';
            document.getElementById('email-text').textContent = data.email ?? 'No email set';
            close();
        });

        input.dataset.current = input.value.trim();
    })();

    (function () {
        const avatarToggle = document.getElementById('toggle-gravatar-avatar');
        const bioToggle     = document.getElementById('toggle-gravatar-bio');
        const avatarImg     = document.getElementById('gravatar-avatar-img');
        const bioText       = document.getElementById('gravatar-bio-text');
        if (!avatarToggle || !bioToggle) return;

        const sync = async (checkbox) => {
            const previous = !checkbox.checked;
            checkbox.disabled = true;

            const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
            let data;
            try {
                const res = await fetch('/player/gravatar-visibility', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        show_avatar: avatarToggle.checked,
                        show_bio: bioToggle.checked,
                    }),
                });
                data = await res.json();
            } catch {
                data = { ok: false };
            }

            checkbox.disabled = false;

            if (!data.ok) {
                checkbox.checked = previous;
                return;
            }

            avatarImg?.classList.toggle('hidden', !data.show_avatar);
            bioText?.classList.toggle('hidden', !data.show_bio);
        };

        avatarToggle.addEventListener('change', () => sync(avatarToggle));
        bioToggle.addEventListener('change', () => sync(bioToggle));
    })();
</script>

</body>
</html>
