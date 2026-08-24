@extends('layouts.admin')

@section('title', 'Achievements')
@section('subtitle', 'Achievements')
@section('container-class', 'max-w-3xl')

@section('nav-right')
    <a href="{{ route('admin') }}" class="text-sm text-slate-400 hover:text-slate-200 transition">
        ← Admin Panel
    </a>
@endsection

@section('content')

    {{-- Create form --}}
    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl mb-4">
        <h2 class="text-lg font-semibold mb-1">New Achievement</h2>
        <p class="text-slate-400 text-sm mb-4">
            Unlock automatically once a player's stats cross a threshold, or manually via
            <code class="text-emerald-400 bg-slate-900 px-1 rounded">?badge=&lt;key&gt;</code>
            in the URL — e.g. a QR code or link handed out at an event.
        </p>

        <form method="POST" action="{{ route('admin.achievements.store') }}" class="space-y-3">
            @csrf
            <div class="grid sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Name</label>
                    <input type="text" name="name" maxlength="100" required
                        value="{{ old('name') }}"
                        placeholder="Attended FM2026 Minesweeper Panel"
                        class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                </div>
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">
                        Key <span class="normal-case text-slate-600">(lowercase, dashes/underscores)</span>
                    </label>
                    <input type="text" name="key" maxlength="50" required pattern="[a-z0-9_-]+"
                        value="{{ old('key') }}"
                        placeholder="fm2026-panel"
                        class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm font-mono focus:outline-none focus:border-emerald-400 transition">
                </div>
            </div>
            <div>
                <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Description</label>
                <textarea name="description" rows="2" maxlength="500" required
                    class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition"
                    placeholder="Scanned the QR code at the FM2026 convention panel.">{{ old('description') }}</textarea>
            </div>
            <div>
                <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">
                    Icon <span class="normal-case text-slate-600">(Font Awesome class, e.g. "fa-solid fa-microphone", or a public image URL)</span>
                </label>
                <input type="text" name="icon" maxlength="255"
                    value="{{ old('icon') }}"
                    placeholder="fa-solid fa-microphone"
                    class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm font-mono focus:outline-none focus:border-emerald-400 transition">
            </div>

            <div>
                <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Unlock method</label>
                <select name="unlock_type" class="unlock-type-select w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                    <option value="url_param" @selected(old('unlock_type', 'url_param') === 'url_param')>URL parameter (?badge=key)</option>
                    <option value="condition" @selected(old('unlock_type') === 'condition')>Automatic — player stat threshold</option>
                </select>
            </div>
            <div class="condition-fields grid sm:grid-cols-2 gap-3 {{ old('unlock_type') === 'condition' ? '' : 'hidden' }}">
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Stat</label>
                    <select name="condition_type" class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                        @foreach ($conditionTypes as $value => $label)
                            <option value="{{ $value }}" @selected(old('condition_type') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Threshold</label>
                    <input type="number" name="condition_threshold" min="1" step="1"
                        value="{{ old('condition_threshold') }}"
                        placeholder="10"
                        class="w-full bg-slate-900 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                </div>
            </div>

            <label class="flex items-center gap-2 cursor-pointer select-none">
                <input type="checkbox" name="hidden" value="1" @checked(old('hidden'))
                    class="rounded border-slate-600 bg-slate-900 text-emerald-500 focus:ring-emerald-500">
                <span class="text-sm text-slate-300">Hidden — name &amp; description stay secret until unlocked</span>
            </label>
            <button type="submit"
                class="px-4 py-1.5 rounded-lg text-sm font-semibold bg-emerald-700 hover:bg-emerald-600 text-white transition">
                Create Achievement
            </button>
        </form>
    </div>

    {{-- Existing achievements --}}
    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 shadow-xl">
        <h2 class="text-lg font-semibold mb-4">Achievements
            <span class="ml-2 text-sm font-normal text-slate-400">({{ $achievements->count() }})</span>
        </h2>

        @if ($achievements->isEmpty())
            <p class="text-slate-500 text-sm">No achievements yet.</p>
        @else
            <div class="space-y-3">
                @foreach ($achievements as $achievement)
                    <div class="bg-slate-900 border border-slate-700 rounded-xl p-4">
                        <div class="flex items-start gap-3">
                            <span class="shrink-0 w-10 h-10 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center text-lg text-yellow-400">
                                @if ($achievement->icon)
                                    @if ($achievement->iconIsUrl())
                                        <img src="{{ $achievement->icon }}" alt="" class="w-6 h-6 object-contain">
                                    @else
                                        <i class="{{ $achievement->icon }}"></i>
                                    @endif
                                @else
                                    <i class="fa-solid fa-trophy"></i>
                                @endif
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="font-medium text-slate-100">{{ $achievement->name }}</p>
                                    @if ($achievement->hidden)
                                        <span class="text-[10px] font-bold px-1.5 py-0.5 rounded-full bg-violet-900/60 text-violet-300 border border-violet-800">HIDDEN</span>
                                    @endif
                                    @if (! $achievement->active)
                                        <span class="text-[10px] font-bold px-1.5 py-0.5 rounded-full bg-slate-700 text-slate-400">INACTIVE</span>
                                    @endif
                                </div>
                                <p class="text-xs text-slate-400 mt-0.5">{{ $achievement->description }}</p>
                                <p class="text-xs text-slate-500 mt-1 font-mono">
                                    @if ($achievement->unlock_type === 'condition')
                                        {{ $conditionTypes[$achievement->condition_type] ?? $achievement->condition_type }} &ge; {{ number_format($achievement->condition_threshold) }}
                                    @else
                                        ?badge={{ $achievement->key }}
                                    @endif
                                    &middot; {{ number_format($achievement->players_count) }} unlocked
                                </p>
                            </div>
                            <button type="button"
                                class="btn-toggle-edit shrink-0 px-2 py-1 rounded text-xs bg-slate-700 hover:bg-slate-600 text-white font-semibold transition"
                                data-target="edit-achievement-{{ $achievement->id }}">
                                Edit
                            </button>
                        </div>

                        <div id="edit-achievement-{{ $achievement->id }}" class="hidden mt-4 pt-4 border-t border-slate-700">
                            <form method="POST" action="{{ route('admin.achievements.update', $achievement) }}" class="space-y-3">
                                @csrf
                                <div class="grid sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Name</label>
                                        <input type="text" name="name" maxlength="100" required value="{{ $achievement->name }}"
                                            class="w-full bg-slate-800 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                                    </div>
                                    <div>
                                        <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Key</label>
                                        <input type="text" name="key" maxlength="50" required pattern="[a-z0-9_-]+" value="{{ $achievement->key }}"
                                            class="w-full bg-slate-800 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm font-mono focus:outline-none focus:border-emerald-400 transition">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Description</label>
                                    <textarea name="description" rows="2" maxlength="500" required
                                        class="w-full bg-slate-800 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">{{ $achievement->description }}</textarea>
                                </div>
                                <div>
                                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Icon</label>
                                    <input type="text" name="icon" maxlength="255" value="{{ $achievement->icon }}"
                                        class="w-full bg-slate-800 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm font-mono focus:outline-none focus:border-emerald-400 transition">
                                </div>

                                <div>
                                    <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Unlock method</label>
                                    <select name="unlock_type" class="unlock-type-select w-full bg-slate-800 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                                        <option value="url_param" @selected($achievement->unlock_type === 'url_param')>URL parameter (?badge=key)</option>
                                        <option value="condition" @selected($achievement->unlock_type === 'condition')>Automatic — player stat threshold</option>
                                    </select>
                                </div>
                                <div class="condition-fields grid sm:grid-cols-2 gap-3 {{ $achievement->unlock_type === 'condition' ? '' : 'hidden' }}">
                                    <div>
                                        <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Stat</label>
                                        <select name="condition_type" class="w-full bg-slate-800 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                                            @foreach ($conditionTypes as $value => $label)
                                                <option value="{{ $value }}" @selected($achievement->condition_type === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs text-slate-400 mb-1 uppercase tracking-wide">Threshold</label>
                                        <input type="number" name="condition_threshold" min="1" step="1"
                                            value="{{ $achievement->condition_threshold }}"
                                            class="w-full bg-slate-800 border border-slate-600 rounded-lg px-3 py-2 text-white text-sm focus:outline-none focus:border-emerald-400 transition">
                                    </div>
                                </div>

                                <div class="flex flex-wrap gap-4">
                                    <label class="flex items-center gap-2 cursor-pointer select-none">
                                        <input type="checkbox" name="hidden" value="1" @checked($achievement->hidden)
                                            class="rounded border-slate-600 bg-slate-800 text-emerald-500 focus:ring-emerald-500">
                                        <span class="text-sm text-slate-300">Hidden until unlocked</span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer select-none">
                                        <input type="checkbox" name="active" value="1" @checked($achievement->active)
                                            class="rounded border-slate-600 bg-slate-800 text-emerald-500 focus:ring-emerald-500">
                                        <span class="text-sm text-slate-300">Active (can be unlocked)</span>
                                    </label>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <button type="submit"
                                        class="px-4 py-1.5 rounded-lg text-sm font-semibold bg-emerald-700 hover:bg-emerald-600 text-white transition">
                                        Save Changes
                                    </button>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('admin.achievements.delete', $achievement) }}"
                                  onsubmit="return confirm('Delete achievement &quot;{{ addslashes($achievement->name) }}&quot;? This removes it from all players who unlocked it.')"
                                  class="mt-2">
                                @csrf
                                <button type="submit"
                                    class="px-4 py-1.5 rounded-lg text-sm font-semibold bg-red-700 hover:bg-red-600 text-white transition">
                                    Delete Achievement
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

@endsection

@push('scripts')
<script>
    document.querySelectorAll('.btn-toggle-edit').forEach(btn => {
        btn.addEventListener('click', () => {
            const target = document.getElementById(btn.dataset.target);
            if (target) target.classList.toggle('hidden');
        });
    });

    document.querySelectorAll('.unlock-type-select').forEach(select => {
        const conditionFields = select.closest('form').querySelector('.condition-fields');
        if (!conditionFields) return;
        select.addEventListener('change', () => {
            conditionFields.classList.toggle('hidden', select.value !== 'condition');
        });
    });
</script>
@endpush
