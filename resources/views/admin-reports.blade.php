@extends('layouts.admin')

@section('title', 'Reports')
@section('subtitle', 'Reports')
@section('container-class', 'max-w-4xl')

@section('nav-right')
    <a href="{{ route('admin') }}" class="text-sm text-slate-400 hover:text-slate-200 transition">
        ← Admin Panel
    </a>
@endsection

@section('content')

    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl">
        <h2 class="text-lg font-semibold mb-4">Reports
            <span class="ml-2 text-sm font-normal text-slate-400">({{ $reports->count() }})</span>
        </h2>

        @if ($reports->isEmpty())
            <p class="text-slate-500 text-sm">No reports have been submitted.</p>
        @else
            <div class="space-y-3">
                @foreach ($reports as $report)
                    <div class="bg-slate-900 border border-slate-700 rounded-xl p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2 mb-1">
                                    @if ($report->reportedPlayer)
                                        <a href="{{ route('player.profile', ['username' => $report->reportedPlayer->username]) }}"
                                           class="font-semibold text-slate-100 hover:text-emerald-400 transition">
                                            {{ $report->reportedPlayer->username }}
                                        </a>
                                        @if ($report->reportedPlayer->is_banned)
                                            <span class="text-[10px] font-bold px-1.5 py-0.5 rounded-full bg-red-700 text-white">BANNED</span>
                                        @endif
                                    @else
                                        <span class="font-semibold text-slate-500">(player deleted)</span>
                                    @endif

                                    @if ($report->status === 'pending')
                                        <span class="text-[10px] font-bold px-1.5 py-0.5 rounded-full bg-amber-900/60 text-amber-300 border border-amber-800">PENDING</span>
                                    @elseif ($report->status === 'banned')
                                        <span class="text-[10px] font-bold px-1.5 py-0.5 rounded-full bg-red-900/60 text-red-300 border border-red-800">BANNED</span>
                                    @else
                                        <span class="text-[10px] font-bold px-1.5 py-0.5 rounded-full bg-slate-700 text-slate-400">DISMISSED</span>
                                    @endif
                                </div>
                                <p class="text-sm text-slate-300 whitespace-pre-line">{{ $report->reason }}</p>
                                <p class="text-xs text-slate-500 mt-1.5">
                                    Reported by
                                    @if ($report->reporterPlayer)
                                        <a href="{{ route('player.profile', ['username' => $report->reporterPlayer->username]) }}"
                                           class="text-slate-400 hover:text-emerald-400 transition">{{ $report->reporterPlayer->username }}</a>
                                    @else
                                        <span class="text-slate-400">an anonymous visitor</span>
                                    @endif
                                    @if ($report->reporter_ip)
                                        <span class="font-mono">({{ $report->reporter_ip }})</span>
                                    @endif
                                    &middot; {{ $report->created_at->diffForHumans() }}
                                </p>
                            </div>

                            @if ($report->status === 'pending' && $report->reportedPlayer)
                                <div class="flex items-center gap-2 shrink-0">
                                    <form method="POST" action="{{ route('admin.reports.dismiss', $report) }}">
                                        @csrf
                                        <button type="submit"
                                            class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-700 hover:bg-slate-600 text-white transition">
                                            Dismiss
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.reports.ban', $report) }}"
                                          onsubmit="return confirm('Ban {{ addslashes($report->reportedPlayer->username) }}? They will be unable to join or play, and any other pending reports against them will be resolved too.')">
                                        @csrf
                                        <button type="submit"
                                            class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-red-700 hover:bg-red-600 text-white transition">
                                            Ban Player
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

@endsection
