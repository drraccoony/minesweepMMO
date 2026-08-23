@extends('layouts.admin')

@section('title', 'Reverb Status')
@section('subtitle', 'Reverb Status')
@section('container-class', 'max-w-3xl')

@section('nav-right')
    <a href="{{ route('admin') }}" class="text-sm text-slate-400 hover:text-slate-200 transition">
        ← Admin Panel
    </a>
@endsection

@section('content')

    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl mb-4">
        <div class="flex items-start justify-between gap-4 mb-4">
            <div>
                <h2 class="text-lg font-semibold">Connection</h2>
                <p class="text-slate-400 text-sm">
                    Queried live from Reverb's Pusher-compatible REST API — not a cached snapshot.
                </p>
            </div>
            <a href="{{ route('admin.reverb-status') }}"
               class="shrink-0 px-3 py-1.5 rounded-lg text-sm font-semibold bg-slate-700 hover:bg-slate-600 text-white transition">
                <i class="fa-solid fa-arrows-rotate"></i> Refresh
            </a>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-sm">
            <div class="bg-slate-900 rounded-xl p-3">
                <p class="text-xs text-slate-500 uppercase tracking-wide">Target</p>
                <p class="font-mono text-slate-200 mt-0.5 truncate">{{ $connection['scheme'] }}://{{ $connection['host'] }}:{{ $connection['port'] }}</p>
            </div>
            <div class="bg-slate-900 rounded-xl p-3">
                <p class="text-xs text-slate-500 uppercase tracking-wide">Status</p>
                <p class="mt-0.5 font-semibold {{ $error ? 'text-red-400' : 'text-emerald-400' }}">
                    <i class="fa-solid {{ $error ? 'fa-circle-xmark' : 'fa-circle-check' }}"></i>
                    {{ $error ? 'Unreachable' : 'Reachable' }}
                </p>
            </div>
            <div class="bg-slate-900 rounded-xl p-3">
                <p class="text-xs text-slate-500 uppercase tracking-wide">Subscriptions</p>
                <p class="font-mono text-slate-200 mt-0.5">{{ number_format($totalSubscriptions) }}</p>
            </div>
        </div>

        @if ($error)
            <div class="mt-4 px-4 py-3 rounded-lg bg-red-900/60 border border-red-700 text-red-300 text-sm font-mono break-all">
                {{ $error }}
            </div>
        @endif
    </div>

    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl">
        <h2 class="text-lg font-semibold mb-1">Channels</h2>
        <p class="text-slate-400 text-sm mb-4">
            Subscription counts per broadcast channel — <code class="text-slate-300">game</code> is the public
            board, <code class="text-slate-300">game.&lt;room&gt;</code> are private rooms.
        </p>

        @if (empty($channels))
            <p class="text-slate-500 text-sm">
                {{ $error ? 'No data — Reverb could not be reached.' : 'No occupied channels right now.' }}
            </p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-max text-sm">
                    <thead>
                        <tr class="text-left text-slate-400 border-b border-slate-700">
                            <th class="pb-2 pr-4">Channel</th>
                            <th class="pb-2 text-right">Subscriptions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-700/60">
                        @foreach ($channels as $channel)
                            <tr class="hover:bg-slate-700/30">
                                <td class="py-2.5 pr-4 font-mono text-slate-200">{{ $channel['name'] }}</td>
                                <td class="py-2.5 text-right tabular-nums text-emerald-400 font-mono">{{ number_format($channel['subscriptions']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

@endsection
