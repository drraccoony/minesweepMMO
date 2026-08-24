@extends('layouts.admin')

@section('title', 'Admin')
@section('container-class', 'max-w-3xl')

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
        @php
            $board = $summary['board'];
        @endphp

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <a href="{{ route('admin.new-game') }}"
               class="group bg-slate-800 border border-slate-700 rounded-2xl p-5 shadow-xl transition
                      hover:border-red-600/60 hover:bg-slate-800/80">
                <div class="flex items-center gap-2 mb-1">
                    <i class="fa-solid fa-bomb text-red-400"></i>
                    <h2 class="text-base font-semibold text-slate-100 group-hover:text-white transition">New Game</h2>
                </div>
                <p class="text-sm text-slate-400">Start a fresh board with a chosen size, mine density, and mutations.</p>
                <p class="text-xs text-slate-500 mt-2 font-mono">
                    Current: {{ $board->width }}×{{ $board->height }} · {{ number_format($board->mine_count) }} mines
                </p>
            </a>

            <a href="{{ route('admin.settings') }}"
               class="group bg-slate-800 border border-slate-700 rounded-2xl p-5 shadow-xl transition
                      hover:border-emerald-600/60 hover:bg-slate-800/80">
                <div class="flex items-center gap-2 mb-1">
                    <i class="fa-solid fa-sliders text-emerald-400"></i>
                    <h2 class="text-base font-semibold text-slate-100 group-hover:text-white transition">Game Settings</h2>
                </div>
                <p class="text-sm text-slate-400">Live toggles for chording and private rooms.</p>
            </a>

            <a href="{{ route('admin.announcement') }}"
               class="group bg-slate-800 border border-slate-700 rounded-2xl p-5 shadow-xl transition
                      hover:border-amber-600/60 hover:bg-slate-800/80">
                <div class="flex items-center gap-2 mb-1">
                    <i class="fa-solid fa-bullhorn text-amber-400"></i>
                    <h2 class="text-base font-semibold text-slate-100 group-hover:text-white transition">Announcements</h2>
                </div>
                <p class="text-sm text-slate-400">Post a dismissable countdown banner for events or tournaments.</p>
                <p class="text-xs text-slate-500 mt-2">
                    {{ $summary['announcement_active'] ? '● Currently active' : 'No active announcement' }}
                </p>
            </a>

            <a href="{{ route('admin.achievements') }}"
               class="group bg-slate-800 border border-slate-700 rounded-2xl p-5 shadow-xl transition
                      hover:border-yellow-600/60 hover:bg-slate-800/80">
                <div class="flex items-center gap-2 mb-1">
                    <i class="fa-solid fa-trophy text-yellow-400"></i>
                    <h2 class="text-base font-semibold text-slate-100 group-hover:text-white transition">Achievements</h2>
                </div>
                <p class="text-sm text-slate-400">Manage badges and their URL-triggered unlock conditions.</p>
                <p class="text-xs text-slate-500 mt-2 font-mono">{{ number_format($summary['achievements_count']) }} total</p>
            </a>

            <a href="{{ route('admin.reports') }}"
               class="group bg-slate-800 border border-slate-700 rounded-2xl p-5 shadow-xl transition
                      hover:border-red-600/60 hover:bg-slate-800/80">
                <div class="flex items-center gap-2 mb-1">
                    <i class="fa-solid fa-flag text-red-400"></i>
                    <h2 class="text-base font-semibold text-slate-100 group-hover:text-white transition">Reports</h2>
                </div>
                <p class="text-sm text-slate-400">Review player reports — dismiss or ban.</p>
                <p class="text-xs text-slate-500 mt-2 font-mono">
                    @if ($summary['pending_reports_count'] > 0)
                        <span class="text-red-400">● {{ number_format($summary['pending_reports_count']) }} pending</span>
                    @else
                        No pending reports
                    @endif
                </p>
            </a>

            <a href="{{ route('admin.players') }}"
               class="group bg-slate-800 border border-slate-700 rounded-2xl p-5 shadow-xl transition
                      hover:border-sky-600/60 hover:bg-slate-800/80">
                <div class="flex items-center gap-2 mb-1">
                    <i class="fa-solid fa-users text-sky-400"></i>
                    <h2 class="text-base font-semibold text-slate-100 group-hover:text-white transition">Players</h2>
                </div>
                <p class="text-sm text-slate-400">View, sort, and manage registered players.</p>
                <p class="text-xs text-slate-500 mt-2 font-mono">{{ number_format($summary['players_count']) }} total</p>
            </a>

            <a href="{{ route('admin.previous-games') }}"
               class="group bg-slate-800 border border-slate-700 rounded-2xl p-5 shadow-xl transition
                      hover:border-violet-600/60 hover:bg-slate-800/80">
                <div class="flex items-center gap-2 mb-1">
                    <i class="fa-solid fa-clock-rotate-left text-violet-400"></i>
                    <h2 class="text-base font-semibold text-slate-100 group-hover:text-white transition">Previous Games</h2>
                </div>
                <p class="text-sm text-slate-400">Browse past public boards and their top scores.</p>
                <p class="text-xs text-slate-500 mt-2 font-mono">{{ number_format($summary['previous_games_count']) }} archived</p>
            </a>

            <a href="{{ route('admin.private-games') }}"
               class="group bg-slate-800 border border-slate-700 rounded-2xl p-5 shadow-xl transition
                      hover:border-teal-600/60 hover:bg-slate-800/80">
                <div class="flex items-center gap-2 mb-1">
                    <i class="fa-solid fa-lock text-teal-400"></i>
                    <h2 class="text-base font-semibold text-slate-100 group-hover:text-white transition">Private Games</h2>
                </div>
                <p class="text-sm text-slate-400">Manage player-created private rooms.</p>
                <p class="text-xs text-slate-500 mt-2 font-mono">{{ number_format($summary['private_rooms_count']) }} rooms</p>
            </a>

            <a href="{{ route('signage') }}" target="_blank"
               class="group bg-slate-800 border border-slate-700 rounded-2xl p-5 shadow-xl transition
                      hover:border-fuchsia-600/60 hover:bg-slate-800/80">
                <div class="flex items-center gap-2 mb-1">
                    <i class="fa-solid fa-tv text-fuchsia-400"></i>
                    <h2 class="text-base font-semibold text-slate-100 group-hover:text-white transition">Digital Signage</h2>
                </div>
                <p class="text-sm text-slate-400">Full-screen live board with a join QR code, for kiosk displays.</p>
                <p class="text-xs text-slate-500 mt-2">No login required — safe to load on any screen.</p>
            </a>

            <a href="{{ route('admin.reverb-status') }}"
               class="group bg-slate-800 border border-slate-700 rounded-2xl p-5 shadow-xl transition
                      hover:border-cyan-600/60 hover:bg-slate-800/80">
                <div class="flex items-center gap-2 mb-1">
                    <i class="fa-solid fa-tower-broadcast text-cyan-400"></i>
                    <h2 class="text-base font-semibold text-slate-100 group-hover:text-white transition">Reverb Status</h2>
                </div>
                <p class="text-sm text-slate-400">Live WebSocket channel and subscription counts.</p>
            </a>
        </div>
    @endif

@endsection
