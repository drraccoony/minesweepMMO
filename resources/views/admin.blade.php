<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin — MinesweepOnline</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-900 text-slate-100 flex items-center justify-center p-4">

<div class="w-full max-w-md">
    <h1 class="text-2xl font-bold text-emerald-400 mb-1">MinesweepOnline</h1>
    <p class="text-slate-400 text-sm mb-6">Admin Panel</p>

    @if (!$authed)
        {{-- Login form --}}
        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl">
            <h2 class="text-lg font-semibold mb-4">Sign in</h2>

            @if ($errors->has('password'))
                <p class="text-red-400 text-sm mb-4">{{ $errors->first('password') }}</p>
            @endif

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
        {{-- Admin panel --}}
        @if (session('success'))
            <div class="mb-4 px-4 py-3 rounded-lg bg-emerald-900/60 border border-emerald-700 text-emerald-300 text-sm">
                {{ session('success') }}
            </div>
        @endif

        @if (session('reset_info'))
            <div class="mb-4 px-4 py-3 rounded-lg bg-amber-900/60 border border-amber-600 text-amber-200 text-sm">
                Password reset for <strong>{{ session('reset_info.username') }}</strong>.
                New password: <code class="font-mono tracking-widest text-amber-100 bg-amber-950/60 px-2 py-0.5 rounded">{{ session('reset_info.password') }}</code>
                — share this with the player, it won't be shown again.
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

                <button type="submit"
                        class="w-full py-2 rounded-lg bg-red-600 hover:bg-red-500 active:bg-red-700
                               font-semibold transition text-white">
                    Create New Game
                </button>
            </form>
        </div>

        {{-- Chording toggle --}}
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
        </div>

        {{-- Players list --}}
        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl mb-4">
            <h2 class="text-lg font-semibold mb-4">Players
                <span class="ml-2 text-sm font-normal text-slate-400">({{ $players->count() }} total)</span>
            </h2>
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
                                <th class="pb-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-700/60">
                            @foreach ($players as $player)
                                <tr class="group hover:bg-slate-700/30">
                                    <td class="py-2 pr-3">
                                        <span class="inline-block w-4 h-4 rounded-full border border-slate-600"
                                              style="background:{{ $player->color }}"></span>
                                    </td>
                                    <td class="py-2 pr-3 max-w-32">
                                        <div class="font-medium text-slate-100 truncate" title="{{ $player->username }}">{{ $player->username }}</div>
                                        <div class="text-xs text-slate-500 mt-0.5">joined {{ $player->created_at->diffForHumans() }}</div>
                                        @if ($player->last_active_at)
                                        <div class="text-xs text-slate-500/70">active {{ $player->last_active_at->diffForHumans() }}</div>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-3 text-right tabular-nums text-emerald-400 font-mono">{{ number_format($player->score) }}</td>
                                    <td class="py-2 pr-3 text-right tabular-nums text-slate-300">{{ $flagCounts[$player->id] ?? 0 }}</td>
                                    <td class="py-2">
                                        <form method="POST" action="{{ route('admin.reset-password') }}"
                                              onsubmit="return confirm('Reset password for {{ addslashes($player->username) }}?')">
                                            @csrf
                                            <input type="hidden" name="player_id" value="{{ $player->id }}">
                                            <button type="submit"
                                                    class="px-2 py-0.5 rounded text-xs bg-amber-700 hover:bg-amber-600
                                                           active:bg-amber-800 text-white font-semibold transition">
                                                Reset pw
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <form method="POST" action="{{ route('admin.logout') }}" class="text-center">
            @csrf
            <button type="submit" class="text-sm text-slate-500 hover:text-slate-300 transition">
                Sign out
            </button>
        </form>
    @endif
</div>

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
</script>

</body>
</html>
