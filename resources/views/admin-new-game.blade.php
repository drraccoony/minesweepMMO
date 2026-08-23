@extends('layouts.admin')

@section('title', 'New Game')
@section('subtitle', 'New Game')
@section('container-class', 'max-w-2xl')

@section('nav-right')
    <a href="{{ route('admin') }}" class="text-sm text-slate-400 hover:text-slate-200 transition">
        ← Admin Panel
    </a>
@endsection

@section('content')

    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl mb-4">
        <h2 class="text-lg font-semibold mb-4">Create New Game</h2>

        <form method="POST" action="{{ route('admin.new-game.store') }}">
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
</script>
@endpush
