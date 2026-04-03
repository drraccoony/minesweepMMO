@extends('layouts.admin')

@section('title', 'Private Games')
@section('subtitle', 'Private Games')
@section('container-class', 'max-w-4xl')

@section('nav-right')
    <a href="{{ route('admin') }}" class="text-sm text-slate-400 hover:text-slate-200 transition">
        ← Admin Panel
    </a>
@endsection

@section('content')

    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl">
        @if ($rooms->isEmpty())
            <p class="text-slate-500 text-sm">No private rooms have been created yet.</p>
        @else
            <p class="text-slate-400 text-sm mb-4">{{ $rooms->count() }} room{{ $rooms->count() === 1 ? '' : 's' }} total</p>
            <div class="overflow-x-auto">
                <table class="w-full min-w-max text-sm">
                    <thead>
                        <tr class="text-left text-slate-400 border-b border-slate-700">
                            <th class="pb-2 pr-4">Room</th>
                            <th class="pb-2 pr-4">Owner</th>
                            <th class="pb-2 pr-4">Board</th>
                            <th class="pb-2 pr-4 text-center">Status</th>
                            <th class="pb-2 pr-4 text-right">Players</th>
                            <th class="pb-2 pr-4 text-right">Top score</th>
                            <th class="pb-2 pr-4">Created</th>
                            <th class="pb-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-700/60">
                        @foreach ($rooms as $room)
                            <tr class="group hover:bg-slate-700/30">
                                <td class="py-3 pr-4">
                                    <a href="{{ $room->url }}" target="_blank"
                                       class="font-mono text-emerald-400 hover:text-emerald-300 transition text-xs">
                                        {{ $room->slug }}
                                    </a>
                                </td>
                                <td class="py-3 pr-4 text-slate-300">
                                    @if ($room->owner)
                                        <span class="flex items-center gap-1.5">
                                            <span class="inline-block w-3 h-3 rounded-full border border-slate-600 shrink-0"
                                                  style="background:{{ $room->owner->color }}"></span>
                                            {{ $room->owner->username }}
                                        </span>
                                    @else
                                        <span class="text-slate-600">—</span>
                                    @endif
                                </td>
                                <td class="py-3 pr-4 text-slate-400 tabular-nums">
                                    {{ $room->width }}×{{ $room->height }}
                                    <span class="text-slate-600 text-xs ml-1">{{ number_format($room->mine_count) }} mines</span>
                                </td>
                                <td class="py-3 pr-4 text-center">
                                    @php
                                        $statusColor = match($room->status) {
                                            'new'     => 'text-slate-400 bg-slate-700/50',
                                            'playing' => 'text-emerald-400 bg-emerald-900/40',
                                            'won'     => 'text-amber-400 bg-amber-900/40',
                                            default   => 'text-slate-400 bg-slate-700/50',
                                        };
                                    @endphp
                                    <span class="px-2 py-0.5 rounded text-xs font-medium {{ $statusColor }}">
                                        {{ $room->status }}
                                    </span>
                                </td>
                                <td class="py-3 pr-4 text-right tabular-nums text-slate-300">
                                    {{ $room->player_count }}
                                </td>
                                <td class="py-3 pr-4 text-right tabular-nums text-emerald-400 font-mono">
                                    {{ $room->player_count > 0 ? number_format($room->top_score) : '—' }}
                                </td>
                                <td class="py-3 pr-4 text-slate-500 text-xs whitespace-nowrap">
                                    {{ $room->created_at->diffForHumans() }}
                                </td>
                                <td class="py-3">
                                    <form method="POST"
                                          action="{{ route('admin.delete-room', ['room' => $room->slug]) }}"
                                          onsubmit="return confirm('Delete room {{ $room->slug }}? This cannot be undone.')">
                                        @csrf
                                        <button type="submit"
                                                class="px-2 py-0.5 rounded text-xs bg-red-800 hover:bg-red-700
                                                       active:bg-red-900 text-white font-semibold transition">
                                            Delete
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

@endsection
