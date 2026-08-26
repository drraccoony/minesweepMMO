@extends('layouts.admin')

@section('title', 'New Game')
@section('subtitle', 'New Game')
@section('container-class', 'max-w-5xl')

@section('nav-right')
    <a href="{{ route('admin') }}" class="text-sm text-slate-400 hover:text-slate-200 transition">
        ← Admin Panel
    </a>
@endsection

@section('content')

    <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_320px] gap-4 items-start mb-4">

    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl">
        <h2 class="text-lg font-semibold mb-4">Create New Game</h2>

        <form method="POST" action="{{ route('admin.new-game.store') }}">
            @csrf

            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-sm text-slate-400 mb-1" for="width">Width (cells)</label>
                    <input id="width" name="width" type="number" min="10" max="1200"
                           value="{{ old('width', 200) }}"
                           class="w-full px-3 py-2 rounded-lg bg-slate-700 border border-slate-600 text-slate-100
                                  focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>
                <div>
                    <label class="block text-sm text-slate-400 mb-1" for="height">Height (cells)</label>
                    <input id="height" name="height" type="number" min="10" max="1200"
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

        {{-- Force complete current board --}}
        <div class="mt-4 pt-3 border-t border-slate-700">
            <p class="text-xs text-slate-400 mb-1.5">
                Current board:
                <span class="font-mono text-slate-300">{{ $currentBoard->width }}×{{ $currentBoard->height }}</span>
                <span class="text-slate-600">&mdash; {{ $currentBoard->status }}</span>
            </p>
            @if ($currentBoard->status === 'won')
                <p class="text-xs text-slate-500">Already won — create a new game to start another.</p>
            @else
                <form method="POST" action="{{ route('admin.new-game.force-complete') }}"
                      onsubmit="return confirm('Force complete the current {{ $currentBoard->width }}×{{ $currentBoard->height }} board? This marks it as won and awards the win-flag bonus to everyone with a valid flag on a mine, exactly like a natural win.')">
                    @csrf
                    <button type="submit"
                            class="w-full py-2 rounded-lg bg-amber-700 hover:bg-amber-600 active:bg-amber-800
                                   font-semibold transition text-white text-sm">
                        Force Complete Current Board
                    </button>
                </form>
            @endif
        </div>
    </div>

    {{-- Board preview --}}
    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-4 shadow-xl lg:sticky lg:top-4">
        <h3 class="text-sm font-semibold text-slate-300 mb-3">Board Preview</h3>
        <div class="flex items-center justify-center bg-slate-900 rounded-xl p-3" style="min-height: 260px;">
            <canvas id="board-preview-canvas"></canvas>
        </div>
        <p id="board-preview-dims" class="text-xs text-slate-400 mt-3 text-center font-mono"></p>
        <p class="text-xs text-slate-600 mt-1 text-center">
            Illustrative only &mdash; downsampled for large boards, actual mine placement is randomized.
        </p>
    </div>

    </div>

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

    // ── Board preview canvas ────────────────────────────────────────────────
    (function () {
        const w      = document.getElementById('width');
        const h      = document.getElementById('height');
        const pct    = document.getElementById('mine_pct');
        const canvas = document.getElementById('board-preview-canvas');
        const dims   = document.getElementById('board-preview-dims');
        if (!w || !h || !pct || !canvas) return;

        const ctx = canvas.getContext('2d');

        const MAX_BOX      = 300;  // preview box width/height budget in px
        const MAX_PREVIEW_CELLS = 4000; // downsample cap so cells stay visible
        const UNREVEALED    = '#334155';
        const UNREVEALED_ALT = '#3d4c63';
        const UNREV_BORDER  = '#475569';
        const MINE          = '#ef4444';

        function draw() {
            const boardW = Math.max(1, +w.value || 1);
            const boardH = Math.max(1, +h.value || 1);
            const minePct = Math.max(0, +pct.value || 0);

            // Downsample the grid so individual cells stay visible for large boards.
            let cols = boardW, rows = boardH;
            if (cols * rows > MAX_PREVIEW_CELLS) {
                const scale = Math.sqrt(MAX_PREVIEW_CELLS / (cols * rows));
                cols = Math.max(4, Math.round(cols * scale));
                rows = Math.max(4, Math.round(rows * scale));
            }

            const cellPx = Math.max(1, Math.floor(Math.min(MAX_BOX / cols, MAX_BOX / rows)));
            canvas.width  = cols * cellPx;
            canvas.height = rows * cellPx;

            for (let y = 0; y < rows; y++) {
                for (let x = 0; x < cols; x++) {
                    const sx = x * cellPx;
                    const sy = y * cellPx;
                    ctx.fillStyle = ((x + y) % 2 === 0) ? UNREVEALED : UNREVEALED_ALT;
                    ctx.fillRect(sx, sy, cellPx, cellPx);
                    if (cellPx > 2) {
                        ctx.strokeStyle = UNREV_BORDER;
                        ctx.lineWidth = 1;
                        ctx.strokeRect(sx + 0.5, sy + 0.5, cellPx - 1, cellPx - 1);
                    }
                    if (Math.random() * 100 < minePct) {
                        ctx.fillStyle = MINE;
                        const pad = Math.max(1, cellPx * 0.28);
                        ctx.beginPath();
                        ctx.arc(sx + cellPx / 2, sy + cellPx / 2, Math.max(0.5, cellPx / 2 - pad), 0, Math.PI * 2);
                        ctx.fill();
                    }
                }
            }

            const mineCount = Math.max(1, Math.round(boardW * boardH * minePct / 100));
            dims.textContent = `${boardW}×${boardH} · ${mineCount.toLocaleString()} mines`;
        }

        [w, h, pct].forEach(el => el.addEventListener('input', draw));
        draw();
    })();
</script>
@endpush
