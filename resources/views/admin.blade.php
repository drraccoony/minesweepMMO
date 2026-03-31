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
