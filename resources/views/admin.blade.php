@extends('layouts.admin')

@section('title', 'Admin')
@section('container-class', 'max-w-4xl')

@section('footer-left')
    @if ($authed)
        <a href="{{ route('admin.private-games') }}"
           class="text-sm text-emerald-400 hover:text-emerald-300 transition">
            Manage Private Games →
        </a>
    @endif
@endsection

@section('content')

    @if (!$authed)
        {{-- Login form --}}
        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl">
            <h2 class="text-lg font-semibold mb-4">Sign in</h2>

            <form method="POST" action="{{ route('admin.login') }}">
                @csrf
                <label class="block text-sm text-slate-400 mb-1" for="password">Admin password</label>
                <input id="password" name="password" type="password" autocomplete="current-password"
                       class="w-full px-3 py-2 rounded-lg bg-slate-700 border border-slate-600 text-slate-100
                              focus:outline-none focus:ring-2 focus:ring-emerald-500 mb-4"
                       autofocus>
                <button type="submit"
                        class="w-full py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 active:bg-emerald-700
                               font-semibold transition text-white">
                    Sign in
                </button>
            </form>
        </div>

    @else
        {{-- Create New Game --}}
        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl mb-4">
            <h2 class="text-lg font-semibold mb-4">Create New Game</h2>

            <form method="POST" action="{{ route('admin.new-game') }}">
                @csrf

                <div class="grid grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-sm text-slate-400 mb-1" for="width">Width (cells)</label>
                        <input id="width" name="width" type="number" min="10" max="500"
                               value="{{ old('width', 200) }}"
                               class="w-full px-3 py-2 rounded-lg bg-slate-700 border border-slate-600 text-slate-100
                                      focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    </div>
                    <div>
                        <label class="block text-sm text-slate-400 mb-1" for="height">Height (cells)</label>
                        <input id="height" name="height" type="number" min="10" max="500"
                               value="{{ old('height', 100) }}"
                               class="w-full px-3 py-2 rounded-lg bg-slate-700 border border-slate-600 text-slate-100
                                      focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    </div>
                </div>

                <div class="mb-1">
                    <label class="block text-sm text-slate-400 mb-1" for="mine_pct">
                        Mine density — <span id="pct-display">{{ old('mine_pct', 18) }}%</span>
                    </label>
                    <input id="mine_pct" name="mine_pct" type="range" min="1" max="90" step="0.5"
                           value="{{ old('mine_pct', 18) }}"
                           class="w-full accent-emerald-500 mb-1"
                           oninput="document.getElementById('pct-display').textContent = this.value + '%'">
                    <div class="flex justify-between text-xs text-slate-500">
                        <span>1% (easy)</span>
                        <span>90% (extreme)</span>
                    </div>
                </div>

                <p id="mine-count-preview" class="text-xs text-slate-500 mt-2 mb-4"></p>

                {{-- Mutations --}}
                <div class="mb-5">
                    <p class="text-sm text-slate-400 mb-2">Mutations <span class="text-slate-600">(optional modifiers)</span></p>
                    <div class="grid grid-cols-1 gap-2">
                        @foreach(config('game.mutations') as $key => $opt)
                        <label class="relative flex items-start gap-3 cursor-pointer group rounded-xl border border-slate-700 bg-slate-900/50 px-3 py-2.5 transition
                                      hover:border-slate-500 hover:bg-slate-700/40
                                      has-[:checked]:border-emerald-600/70 has-[:checked]:bg-emerald-950/40">
                            <input type="checkbox" name="mutations[]" value="{{ $key }}"
                                   {{ in_array($key, old('mutations', [])) ? 'checked' : '' }}
                                   class="peer sr-only">
                            {{-- Custom checkbox --}}
                            <span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded border border-slate-600
                                         bg-slate-800 transition
                                         peer-checked:border-emerald-500 peer-checked:bg-emerald-500
                                         group-hover:border-slate-400">
                                <svg class="h-2.5 w-2.5 text-white opacity-0 peer-checked:opacity-100 transition" viewBox="0 0 10 8" fill="none">
                                    <path d="M1 4l3 3 5-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </span>
                            <span class="min-w-0">
                                <span class="block text-sm font-medium text-slate-200 group-hover:text-white transition">{{ $opt['icon'] }} {{ $opt['name'] }}</span>
                                <span class="block text-xs text-slate-500 mt-0.5">{{ $opt['desc'] }}</span>
                            </span>
                        </label>
                        @endforeach
                    </div>
                </div>

                <button type="submit"
                        class="w-full py-2 rounded-lg bg-red-600 hover:bg-red-500 active:bg-red-700
                               font-semibold transition text-white">
                    Create New Game
                </button>
            </form>

            {{-- Active mutations indicator --}}
            @if(!empty($activeMutations))
            <div class="mt-4 pt-3 border-t border-slate-700">
                <p class="text-xs text-slate-400 mb-1.5">Active mutations on current game:</p>
                <div class="flex flex-wrap gap-1.5">
                    @foreach($activeMutations as $m)
                    @php $mutDef = config("game.mutations.{$m}"); @endphp
                    <span class="text-xs border border-slate-600 bg-slate-700 text-slate-300 px-2 py-0.5 rounded-full">
                        {{ $mutDef['icon'] ?? '' }} {{ $mutDef['name'] ?? $m }}
                    </span>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        {{-- Game Settings --}}
        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl mb-4">
            <h2 class="text-lg font-semibold mb-1">Game Settings</h2>
            <p class="text-slate-400 text-sm mb-4">Live toggles that take effect immediately for all players.</p>

            <div class="flex items-center justify-between gap-4">
                <div>
                    <p class="font-medium text-slate-100">Chording</p>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Allow players to chord — left+right click (or middle click) a revealed
                        number to open all unflagged neighbours when the correct number of flags
                        is placed. Dangerous if flags are misplaced.
                    </p>
                </div>
                <form method="POST" action="{{ route('admin.toggle-chording') }}" class="shrink-0">
                    @csrf
                    <button type="submit"
                            class="px-4 py-1.5 rounded-lg text-sm font-semibold transition
                                   {{ $chordingEnabled
                                       ? 'bg-emerald-700 hover:bg-emerald-600 text-white'
                                       : 'bg-slate-600 hover:bg-slate-500 text-slate-200' }}">
                        {{ $chordingEnabled ? 'Enabled' : 'Disabled' }}
                    </button>
                </form>
            </div>

            <div class="border-t border-slate-700 my-2"></div>

            <div class="flex items-center justify-between gap-4">
                <div>
                    <p class="font-medium text-slate-100">Private Rooms</p>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Allow players to create private game rooms with invite links.
                        When disabled, the button is hidden and the create endpoint is blocked.
                    </p>
                </div>
                <form method="POST" action="{{ route('admin.toggle-private-rooms') }}" class="shrink-0">
                    @csrf
                    <button type="submit"
                            class="px-4 py-1.5 rounded-lg text-sm font-semibold transition
                                   {{ $privateRoomsEnabled
                                       ? 'bg-emerald-700 hover:bg-emerald-600 text-white'
                                       : 'bg-slate-600 hover:bg-slate-500 text-slate-200' }}">
                        {{ $privateRoomsEnabled ? 'Enabled' : 'Disabled' }}
                    </button>
                </form>
            </div>
        </div>

        {{-- Announcement --}}
        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl mb-4">
            <h2 class="text-lg font-semibold mb-1">Announcement</h2>
            <p class="text-slate-400 text-sm mb-4">
                Shows a dismissable bar above the controls tip, with a countdown to a date/time you set.
                Useful for convention hosting — e.g. "Tournament starts in...".
            </p>

            @php
                $annTarget = $announcement
                    ? \Illuminate\Support\Carbon::parse($announcement['target_at'])->setTimezone($announcement['timezone'])
                    : null;
            @endphp

            @if ($announcement)
                <div class="bg-slate-900 border border-slate-700 rounded-xl p-4 mb-4">
                    <p class="text-xs text-slate-500 uppercase tracking-wide mb-1">Currently active</p>
                    <p class="text-slate-100 font-semibold mb-1">{{ $announcement['title'] }}</p>
                    <div class="md-content text-slate-300 text-sm mb-2">{!! \Illuminate\Support\Str::markdown($announcement['body']) !!}</div>
                    <p class="text-xs text-slate-400">
                        Target: <span class="font-mono text-emerald-400">{{ $annTarget->format('M j, Y g:i A') }}</span>
                        ({{ $announcement['timezone'] }})
                        @if ($announcement['lock_board'] ?? false)
                            <span class="ml-2 text-amber-400"><i class="fa-solid fa-lock"></i> Board locked until then</span>
                        @endif
                    </p>
                </div>
                <form method="POST" action="{{ route('admin.announcement.clear') }}" class="mb-5">
                    @csrf
                    <button type="submit"
                        class="px-4 py-1.5 rounded-lg text-sm font-semibold bg-red-700 hover:bg-red-600 text-white transition">
                        Clear Announcement
                    </button>
                </form>
            @endif

            <form method="POST" action="{{ route('admin.announcement.update') }}" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Title</label>
                    <input type="text" name="title" maxlength="100" required
                        value="{{ old('title', $announcement['title'] ?? '') }}"
                        placeholder="Meet us at PAX West!"
                        class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                </div>
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">
                        Body <span class="normal-case text-slate-600">(Markdown supported)</span>
                    </label>
                    <textarea name="body" rows="4" maxlength="2000" required
                        class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm font-mono focus:outline-none focus:border-emerald-400 transition"
                        placeholder="Come say hi at **booth #123**! Tournament starts soon &mdash; [details here](https://example.com).">{{ old('body', $announcement['body'] ?? '') }}</textarea>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Date</label>
                        <input type="date" name="target_date" required
                            value="{{ old('target_date', $annTarget?->format('Y-m-d') ?? '') }}"
                            class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                    </div>
                    <div>
                        <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Time</label>
                        <input type="time" name="target_time" required
                            value="{{ old('target_time', $annTarget?->format('H:i') ?? '') }}"
                            class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                    </div>
                </div>
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Timezone</label>
                    <select name="timezone" required
                        class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                        @foreach ($timezones as $tz)
                            <option value="{{ $tz }}" @selected(old('timezone', $announcement['timezone'] ?? 'UTC') === $tz)>{{ $tz }}</option>
                        @endforeach
                    </select>
                </div>
                <label class="flex items-center gap-2 cursor-pointer select-none">
                    <input type="checkbox" name="lock_board" value="1"
                        @checked(old('lock_board', $announcement['lock_board'] ?? false))
                        class="rounded border-slate-600 bg-slate-900 text-emerald-500 focus:ring-emerald-500">
                    <span class="text-sm text-slate-300">Lock the gameboard until this time</span>
                </label>
                <button type="submit"
                    class="px-4 py-1.5 rounded-lg text-sm font-semibold bg-emerald-700 hover:bg-emerald-600 text-white transition">
                    Save Announcement
                </button>
            </form>
        </div>

        {{-- Players list --}}
        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl mb-4">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <h2 class="text-lg font-semibold">Players
                    <span id="player-count" class="ml-2 text-sm font-normal text-slate-400">({{ $players->count() }} total)</span>
                </h2>
                @if ($players->isNotEmpty())
                <div class="flex flex-wrap gap-2">
                    <select id="filter-active"
                            class="px-2 py-1 rounded-lg bg-slate-700 border border-slate-600 text-sm text-slate-200
                                   focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        <option value="">All players</option>
                        <option value="3600">Active: last hour</option>
                        <option value="86400">Active: last 24 h</option>
                        <option value="604800">Active: last 7 days</option>
                        <option value="2592000">Active: last 30 days</option>
                        <option value="never">Never active</option>
                    </select>
                    <select id="sort-by"
                            class="px-2 py-1 rounded-lg bg-slate-700 border border-slate-600 text-sm text-slate-200
                                   focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        <option value="joined">Sort: Joined</option>
                        <option value="score">Sort: Score</option>
                        <option value="lifetime_score">Sort: Lifetime Score</option>
                        <option value="rounds">Sort: Rounds</option>
                        <option value="active">Sort: Last Active</option>
                    </select>
                </div>
                @endif
            </div>
            @if ($players->isEmpty())
                <p class="text-slate-500 text-sm">No players yet.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-max text-sm">
                        <thead>
                            <tr class="text-left text-slate-400 border-b border-slate-700">
                                <th class="pb-2 pr-3"></th>
                                <th class="pb-2 pr-3 w-32">Username</th>
                                <th class="pb-2 pr-3 text-right">Score</th>
                                <th class="pb-2 pr-3 text-right">Flags</th>
                                <th class="pb-2 pr-3 text-right">Rounds</th>
                                <th class="pb-2 w-px whitespace-nowrap"></th>
                            </tr>
                        </thead>
                        <tbody id="player-tbody" class="divide-y divide-slate-700/60">
                            @foreach ($players as $player)
                                <tr class="group hover:bg-slate-700/30 player-row"
                                    data-joined="{{ $player->created_at->timestamp }}"
                                    data-score="{{ $player->score }}"
                                    data-lifetime-score="{{ $player->lifetime_score }}"
                                    data-rounds="{{ $player->games_played }}"
                                    data-last-active="{{ $player->last_active_at ? $player->last_active_at->timestamp : '' }}"
                                    data-info-row="player-info-{{ $player->id }}">
                                    <td class="py-2 pr-3">
                                        <span class="inline-block w-4 h-4 rounded-full border border-slate-600"
                                              style="background:{{ $player->color }}"></span>
                                    </td>
                                    <td class="py-2 pr-3 max-w-32">
                                        <div class="flex items-center gap-1.5">
                                            <a href="{{ route('player.profile', ['username' => $player->username]) }}"
                                               class="font-medium text-slate-100 hover:text-emerald-400 transition truncate block"
                                               title="{{ $player->username }}">{{ $player->username }}</a>
                                            @if ($player->is_developer)
                                            <span title="Developer"
                                                  class="shrink-0 text-[10px] font-bold px-1.5 py-0.5 rounded-full"
                                                  style="background: {{ $player->color }}; color: {{ \App\Models\Player::textColorFor($player->color) }};">
                                                DEV
                                            </span>
                                            @endif
                                            @if ($player->is_banned)
                                            <span title="Banned"
                                                  class="shrink-0 text-[10px] font-bold px-1.5 py-0.5 rounded-full bg-red-700 text-white">
                                                BANNED
                                            </span>
                                            @endif
                                        </div>
                                        <div class="text-xs text-slate-500 mt-0.5">joined {{ $player->created_at->diffForHumans() }}</div>
                                        @if ($player->last_active_at)
                                        <div class="text-xs text-slate-500/70">active {{ $player->last_active_at->diffForHumans() }}</div>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-3 text-right tabular-nums font-mono">
                                        <div class="text-emerald-400">{{ number_format($player->score) }}</div>
                                        <div class="text-xs text-slate-500">{{ number_format($player->lifetime_score) }} lifetime</div>
                                    </td>
                                    <td class="py-2 pr-3 text-right tabular-nums text-slate-300">{{ $flagCounts[$player->id] ?? 0 }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums text-slate-300">{{ number_format($player->games_played) }}</td>
                                    <td class="py-2 w-px whitespace-nowrap">
                                        <div class="flex items-center gap-1.5 justify-end">
                                            <button type="button"
                                                    class="btn-toggle-info px-2 py-0.5 rounded text-xs bg-slate-600 hover:bg-slate-500
                                                           active:bg-slate-700 text-white font-semibold transition"
                                                    data-target="player-info-{{ $player->id }}">
                                                Info
                                            </button>
                                            <button type="button"
                                                    class="btn-manage-toggle px-2 py-0.5 rounded text-xs bg-slate-600 hover:bg-slate-500
                                                           active:bg-slate-700 text-white font-semibold transition inline-flex items-center gap-1"
                                                    data-menu="player-menu-{{ $player->id }}">
                                                Manage
                                                <svg class="w-3 h-3" viewBox="0 0 20 20" fill="currentColor">
                                                    <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.24 4.5a.75.75 0 01-1.08 0l-4.24-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                                                </svg>
                                            </button>
                                            <div id="player-menu-{{ $player->id }}"
                                                 class="player-manage-menu hidden fixed z-30 w-44 rounded-lg border border-slate-600 bg-slate-800 shadow-xl py-1">
                                                <form method="POST" action="{{ route('admin.toggle-developer') }}">
                                                    @csrf
                                                    <input type="hidden" name="player_id" value="{{ $player->id }}">
                                                    <button type="submit"
                                                            class="w-full text-left px-3 py-1.5 text-xs text-slate-200 hover:bg-slate-700 transition">
                                                        {{ $player->is_developer ? 'Unmark Dev' : 'Mark Dev' }}
                                                    </button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.reset-password') }}"
                                                      onsubmit="return confirm('Reset password for {{ addslashes($player->username) }}?')">
                                                    @csrf
                                                    <input type="hidden" name="player_id" value="{{ $player->id }}">
                                                    <button type="submit"
                                                            class="w-full text-left px-3 py-1.5 text-xs text-slate-200 hover:bg-slate-700 transition">
                                                        Reset Password
                                                    </button>
                                                </form>
                                                <div class="my-1 border-t border-slate-700"></div>
                                                <form method="POST" action="{{ route('admin.toggle-ban') }}"
                                                      onsubmit="return {{ $player->is_banned ? 'true' : "confirm('Ban ".addslashes($player->username)."? They will be unable to join or play.')" }}">
                                                    @csrf
                                                    <input type="hidden" name="player_id" value="{{ $player->id }}">
                                                    <button type="submit"
                                                            class="w-full text-left px-3 py-1.5 text-xs font-semibold transition
                                                                   {{ $player->is_banned
                                                                       ? 'text-slate-200 hover:bg-slate-700'
                                                                       : 'text-red-400 hover:bg-red-900/40' }}">
                                                        {{ $player->is_banned ? 'Unban' : 'Ban' }}
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <tr id="player-info-{{ $player->id }}" class="hidden player-info-row">
                                    <td></td>
                                    <td colspan="5" class="pb-2 pr-3">
                                        <div class="bg-slate-900 rounded-lg px-3 py-2 text-xs text-slate-400 space-y-1">
                                            <p><span class="text-slate-500">Last known IP:</span>
                                                <span class="font-mono text-slate-300">{{ $player->last_ip ?? '—' }}</span></p>
                                            <p class="break-all"><span class="text-slate-500">User agent:</span>
                                                <span class="text-slate-300">{{ $player->user_agent ?? '—' }}</span></p>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p id="player-empty" class="hidden text-slate-500 text-sm mt-3">No players match the current filter.</p>
                </div>
            @endif
        </div>

    @endif

@endsection

@push('scripts')
<script>
    (function () {
        const w   = document.getElementById('width');
        const h   = document.getElementById('height');
        const pct = document.getElementById('mine_pct');
        const out = document.getElementById('mine-count-preview');
        if (!w || !out) return;

        function update() {
            const mines = Math.max(1, Math.round(+w.value * +h.value * +pct.value / 100));
            out.textContent = `≈ ${mines.toLocaleString()} mines on a ${w.value}×${h.value} board`;
        }

        [w, h, pct].forEach(el => el.addEventListener('input', update));
        update();
    })();

    (function () {
        const tbody      = document.getElementById('player-tbody');
        const filterSel  = document.getElementById('filter-active');
        const sortSel    = document.getElementById('sort-by');
        const countEl    = document.getElementById('player-count');
        const emptyEl    = document.getElementById('player-empty');
        if (!tbody || !filterSel || !sortSel) return;

        const total = tbody.querySelectorAll('tr.player-row').length;

        function applyFilterSort() {
            const filterVal = filterSel.value;
            const sortVal   = sortSel.value;
            const now       = Math.floor(Date.now() / 1000);

            let rows = Array.from(tbody.querySelectorAll('tr.player-row'));

            // Filter (also collapse/hide the paired info row so it can't be left dangling)
            rows.forEach(row => {
                const lastActive = row.dataset.lastActive;
                let visible = true;
                if (filterVal === 'never') {
                    visible = lastActive === '';
                } else if (filterVal !== '') {
                    const cutoff = now - parseInt(filterVal, 10);
                    visible = lastActive !== '' && parseInt(lastActive, 10) >= cutoff;
                }
                row.classList.toggle('hidden', !visible);

                const infoRow = document.getElementById(row.dataset.infoRow);
                if (infoRow && !visible) infoRow.classList.add('hidden');
            });

            // Sort visible rows
            const visible = rows.filter(r => !r.classList.contains('hidden'));
            visible.sort((a, b) => {
                if (sortVal === 'score') {
                    return parseInt(b.dataset.score, 10) - parseInt(a.dataset.score, 10);
                }
                if (sortVal === 'lifetime_score') {
                    return parseInt(b.dataset.lifetimeScore, 10) - parseInt(a.dataset.lifetimeScore, 10);
                }
                if (sortVal === 'rounds') {
                    return parseInt(b.dataset.rounds, 10) - parseInt(a.dataset.rounds, 10);
                }
                if (sortVal === 'active') {
                    const ta = parseInt(a.dataset.lastActive, 10) || 0;
                    const tb = parseInt(b.dataset.lastActive, 10) || 0;
                    return tb - ta;
                }
                // joined (default): newest first
                return parseInt(b.dataset.joined, 10) - parseInt(a.dataset.joined, 10);
            });
            visible.forEach(row => {
                tbody.appendChild(row);
                const infoRow = document.getElementById(row.dataset.infoRow);
                if (infoRow) tbody.appendChild(infoRow);
            });

            // Update count and empty state
            const visibleCount = visible.length;
            countEl.textContent = visibleCount === total
                ? `(${total} total)`
                : `(${visibleCount} of ${total})`;
            emptyEl.classList.toggle('hidden', visibleCount > 0);
        }

        filterSel.addEventListener('change', applyFilterSort);
        sortSel.addEventListener('change', applyFilterSort);
    })();

    (function () {
        document.querySelectorAll('.btn-toggle-info').forEach(btn => {
            btn.addEventListener('click', () => {
                const target = document.getElementById(btn.dataset.target);
                if (target) target.classList.toggle('hidden');
            });
        });
    })();

    (function () {
        let openMenu = null;

        function closeMenu() {
            if (openMenu) {
                openMenu.classList.add('hidden');
                openMenu = null;
            }
        }

        document.querySelectorAll('.btn-manage-toggle').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const menu = document.getElementById(btn.dataset.menu);
                if (!menu) return;
                if (menu === openMenu) {
                    closeMenu();
                    return;
                }
                closeMenu();
                const rect = btn.getBoundingClientRect();
                menu.style.top   = `${rect.bottom + 4}px`;
                menu.style.right = `${window.innerWidth - rect.right}px`;
                menu.classList.remove('hidden');
                openMenu = menu;
            });
        });

        document.addEventListener('click', closeMenu);
        window.addEventListener('scroll', closeMenu, true);
        window.addEventListener('resize', closeMenu);
    })();
</script>
@endpush
