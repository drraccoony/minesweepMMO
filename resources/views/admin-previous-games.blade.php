@extends('layouts.admin')

@section('title', 'Previous Games')
@section('subtitle', 'Previous Games')
@section('container-class', 'max-w-4xl')

@section('nav-right')
    <a href="{{ route('admin') }}" class="text-sm text-slate-400 hover:text-slate-200 transition">
        ← Admin Panel
    </a>
@endsection

@section('content')

    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl">
        @if ($games->isEmpty())
            <p class="text-slate-500 text-sm">No previous games yet — past public boards will show up here once a new game is started.</p>
        @else
            <p class="text-slate-400 text-sm mb-4">{{ $games->count() }} previous game{{ $games->count() === 1 ? '' : 's' }}</p>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[820px] table-fixed text-sm">
                    <thead>
                        <tr class="text-left text-slate-400 border-b border-slate-700">
                            <th class="pb-2 pr-4 w-[15%]">Board</th>
                            <th class="pb-2 pr-4 w-[9%] text-center">Status</th>
                            <th class="pb-2 pr-4 w-[24%]">Mutations</th>
                            <th class="pb-2 pr-4 w-[8%] text-right">Players</th>
                            <th class="pb-2 pr-4 w-[14%] text-right">Top score</th>
                            <th class="pb-2 pr-4 w-[10%]">Started</th>
                            <th class="pb-2 w-[20%]">Preview</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-700/60">
                        @foreach ($games as $game)
                            <tr class="group hover:bg-slate-700/30">
                                <td class="py-3 pr-4 text-slate-400 tabular-nums">
                                    {{ $game->width }}×{{ $game->height }}
                                    <span class="text-slate-600 text-xs ml-1">{{ number_format($game->mine_count) }} mines</span>
                                </td>
                                <td class="py-3 pr-4 text-center">
                                    @php
                                        $statusColor = match($game->status) {
                                            'new'     => 'text-slate-400 bg-slate-700/50',
                                            'playing' => 'text-emerald-400 bg-emerald-900/40',
                                            'won'     => 'text-amber-400 bg-amber-900/40',
                                            default   => 'text-slate-400 bg-slate-700/50',
                                        };
                                    @endphp
                                    <span class="px-2 py-0.5 rounded text-xs font-medium {{ $statusColor }}">
                                        {{ $game->status }}
                                    </span>
                                </td>
                                <td class="py-3 pr-4">
                                    @if (empty($game->mutations))
                                        <span class="text-slate-600">—</span>
                                    @else
                                        <div class="flex flex-wrap gap-1 min-w-0">
                                            @foreach ($game->mutations as $m)
                                                @php $mutDef = config("game.mutations.{$m}"); @endphp
                                                <span class="text-xs border border-slate-600 bg-slate-700 text-slate-300 px-1.5 py-0.5 rounded-full">
                                                    {{ $mutDef['icon'] ?? '' }} {{ $mutDef['name'] ?? $m }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td class="py-3 pr-4 text-right tabular-nums text-slate-300">
                                    {{ $game->player_count }}
                                </td>
                                <td class="py-3 pr-4 text-right tabular-nums text-emerald-400 font-mono">
                                    @if ($game->top_score > 0)
                                        {{ number_format($game->top_score) }}
                                        @if ($game->top_player)
                                            <span class="block text-xs text-slate-500 font-sans">{{ $game->top_player->username }}</span>
                                        @endif
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="py-3 pr-4 text-slate-500 text-xs whitespace-nowrap">
                                    {{ $game->created_at->diffForHumans() }}
                                </td>
                                <td class="py-3">
                                    @if ($game->preview_url)
                                        <div class="flex items-center gap-1.5">
                                            <a href="{{ $game->preview_url }}" target="_blank"
                                               class="text-xs text-emerald-400 hover:text-emerald-300 transition">
                                                <i class="fa-solid fa-arrow-up-right-from-square"></i> Open
                                            </a>
                                            <button type="button"
                                                    class="btn-copy-preview px-2 py-0.5 rounded text-xs bg-slate-600 hover:bg-slate-500
                                                           active:bg-slate-700 text-white font-semibold transition"
                                                    data-url="{{ $game->preview_url }}">
                                                Copy link
                                            </button>
                                        </div>
                                    @else
                                        <form method="POST" action="{{ route('admin.previous-games.preview', ['game' => $game->id]) }}">
                                            @csrf
                                            <button type="submit"
                                                    class="px-2 py-0.5 rounded text-xs bg-slate-600 hover:bg-slate-500
                                                           active:bg-slate-700 text-white font-semibold transition">
                                                Create link
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

@endsection

@push('scripts')
<script>
    document.querySelectorAll('.btn-copy-preview').forEach(btn => {
        btn.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(btn.dataset.url);
                const original = btn.textContent;
                btn.textContent = 'Copied!';
                setTimeout(() => { btn.textContent = original; }, 1500);
            } catch {
                prompt('Copy this link:', btn.dataset.url);
            }
        });
    });
</script>
@endpush
