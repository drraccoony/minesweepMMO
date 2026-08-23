@extends('layouts.admin')

@section('title', 'Game Settings')
@section('subtitle', 'Game Settings')
@section('container-class', 'max-w-2xl')

@section('nav-right')
    <a href="{{ route('admin') }}" class="text-sm text-slate-400 hover:text-slate-200 transition">
        ← Admin Panel
    </a>
@endsection

@section('content')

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

        <div class="border-t border-slate-700 my-2"></div>

        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="font-medium text-slate-100">Private Rooms</p>
                <p class="text-xs text-slate-400 mt-0.5">
                    Allow players to create private game rooms with invite links.
                    When disabled, the button is hidden and the create endpoint is blocked.
                </p>
            </div>
            <form method="POST" action="{{ route('admin.toggle-private-rooms') }}" class="shrink-0">
                @csrf
                <button type="submit"
                        class="px-4 py-1.5 rounded-lg text-sm font-semibold transition
                               {{ $privateRoomsEnabled
                                   ? 'bg-emerald-700 hover:bg-emerald-600 text-white'
                                   : 'bg-slate-600 hover:bg-slate-500 text-slate-200' }}">
                    {{ $privateRoomsEnabled ? 'Enabled' : 'Disabled' }}
                </button>
            </form>
        </div>
    </div>

@endsection
