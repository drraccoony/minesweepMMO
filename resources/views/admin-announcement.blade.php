@extends('layouts.admin')

@section('title', 'Announcements')
@section('subtitle', 'Announcements')
@section('container-class', 'max-w-2xl')

@section('nav-right')
    <a href="{{ route('admin') }}" class="text-sm text-slate-400 hover:text-slate-200 transition">
        ← Admin Panel
    </a>
@endsection

@section('content')

    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl mb-4">
        <h2 class="text-lg font-semibold mb-1">Announcement</h2>
        <p class="text-slate-400 text-sm mb-4">
            Shows a dismissable bar above the controls tip, with a countdown to a date/time you set.
            Useful for convention hosting — e.g. "Tournament starts in...".
        </p>

        @php
            $annTarget = $announcement
                ? \Illuminate\Support\Carbon::parse($announcement['target_at'])->setTimezone($announcement['timezone'])
                : null;
        @endphp

        @if ($announcement)
            <div class="bg-slate-900 border border-slate-700 rounded-xl p-4 mb-4">
                <p class="text-xs text-slate-500 uppercase tracking-wide mb-1">Currently active</p>
                <p class="text-slate-100 font-semibold mb-1">{{ $announcement['title'] }}</p>
                <div class="md-content text-slate-300 text-sm mb-2">{!! \Illuminate\Support\Str::markdown($announcement['body']) !!}</div>
                <p class="text-xs text-slate-400">
                    Target: <span class="font-mono text-emerald-400">{{ $annTarget->format('M j, Y g:i A') }}</span>
                    ({{ $announcement['timezone'] }})
                    @if ($announcement['lock_board'] ?? false)
                        <span class="ml-2 text-amber-400"><i class="fa-solid fa-lock"></i> Board locked until then</span>
                    @endif
                </p>
            </div>
            <form method="POST" action="{{ route('admin.announcement.clear') }}" class="mb-5">
                @csrf
                <button type="submit"
                    class="px-4 py-1.5 rounded-lg text-sm font-semibold bg-red-700 hover:bg-red-600 text-white transition">
                    Clear Announcement
                </button>
            </form>
        @endif

        <form method="POST" action="{{ route('admin.announcement.update') }}" class="space-y-3">
            @csrf
            <div>
                <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Title</label>
                <input type="text" name="title" maxlength="100" required
                    value="{{ old('title', $announcement['title'] ?? '') }}"
                    placeholder="Meet us at PAX West!"
                    class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
            </div>
            <div>
                <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">
                    Body <span class="normal-case text-slate-600">(Markdown supported)</span>
                </label>
                <textarea name="body" rows="4" maxlength="2000" required
                    class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm font-mono focus:outline-none focus:border-emerald-400 transition"
                    placeholder="Come say hi at **booth #123**! Tournament starts soon &mdash; [details here](https://example.com).">{{ old('body', $announcement['body'] ?? '') }}</textarea>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Date</label>
                    <input type="date" name="target_date" required
                        value="{{ old('target_date', $annTarget?->format('Y-m-d') ?? '') }}"
                        class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                </div>
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Time</label>
                    <input type="time" name="target_time" required
                        value="{{ old('target_time', $annTarget?->format('H:i') ?? '') }}"
                        class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                </div>
            </div>
            <div>
                <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Timezone</label>
                <select name="timezone" required
                    class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                    @foreach ($timezones as $tz)
                        <option value="{{ $tz }}" @selected(old('timezone', $announcement['timezone'] ?? 'UTC') === $tz)>{{ $tz }}</option>
                    @endforeach
                </select>
            </div>
            <label class="flex items-center gap-2 cursor-pointer select-none">
                <input type="checkbox" name="lock_board" value="1"
                    @checked(old('lock_board', $announcement['lock_board'] ?? false))
                    class="rounded border-slate-600 bg-slate-900 text-emerald-500 focus:ring-emerald-500">
                <span class="text-sm text-slate-300">Lock the gameboard until this time</span>
            </label>
            <button type="submit"
                class="px-4 py-1.5 rounded-lg text-sm font-semibold bg-emerald-700 hover:bg-emerald-600 text-white transition">
                Save Announcement
            </button>
        </form>
    </div>

@endsection
