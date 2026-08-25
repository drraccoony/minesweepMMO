@extends('layouts.admin')

@section('title', 'Players')
@section('subtitle', 'Players')
@section('container-class', 'max-w-4xl')

@section('nav-right')
    <a href="{{ route('admin') }}" class="text-sm text-slate-400 hover:text-slate-200 transition">
        ← Admin Panel
    </a>
@endsection

@section('content')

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
                            <th class="pb-2 pr-3 w-full">Username</th>
                            <th class="pb-2 pr-3 w-48 text-right">Score</th>
                            <th class="pb-2 pr-3 w-16 text-right">Flags</th>
                            <th class="pb-2 pr-3 w-20 text-right">Rounds</th>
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
                                    <span class="relative overflow-hidden inline-block w-8 h-8 rounded-full border border-slate-600"
                                          style="background:{{ $player->color }}">
                                        @if ($player->gravatarUrl(64))
                                            <img src="{{ $player->gravatarUrl(64) }}" alt=""
                                                 class="absolute inset-0 w-full h-full object-cover"
                                                 onerror="this.remove()">
                                        @endif
                                    </span>
                                </td>
                                <td class="py-2 pr-3">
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
                                <td class="py-2 pr-3 w-48 text-right tabular-nums font-mono whitespace-nowrap">
                                    <div class="text-emerald-400">{{ number_format($player->score) }}</div>
                                    <div class="text-xs text-slate-500">{{ number_format($player->lifetime_score) }} lifetime</div>
                                </td>
                                <td class="py-2 pr-3 w-16 text-right tabular-nums text-slate-300">{{ $flagCounts[$player->id] ?? 0 }}</td>
                                <td class="py-2 pr-3 w-20 text-right tabular-nums text-slate-300">{{ number_format($player->games_played) }}</td>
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
                                            <form method="POST" action="{{ route('admin.delete-player') }}"
                                                  onsubmit="return confirm('Permanently delete {{ addslashes($player->username) }}? This cannot be undone.')">
                                                @csrf
                                                <input type="hidden" name="player_id" value="{{ $player->id }}">
                                                <button type="submit"
                                                        class="w-full text-left px-3 py-1.5 text-xs font-semibold text-red-400 hover:bg-red-900/40 transition">
                                                    Delete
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
                                        <p><span class="text-slate-500">Email:</span>
                                            <span class="font-mono text-slate-300">{{ $player->email ?? '—' }}</span></p>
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

@endsection

@push('scripts')
<script>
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
