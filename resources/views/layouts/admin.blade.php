<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Admin') — MinesweepOnline</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-900 text-slate-100 p-4">

<div class="w-full @yield('container-class', 'max-w-md') mx-auto">

    {{-- Header --}}
    <div class="flex items-center justify-between mb-1">
        <h1 class="text-2xl font-bold text-emerald-400">MinesweepOnline</h1>
        @yield('nav-right')
    </div>
    <p class="text-slate-400 text-sm mb-6">@yield('subtitle', 'Admin Panel')</p>

    {{-- Flash messages --}}
    @if (session('success'))
        <div class="mb-4 px-4 py-3 rounded-lg bg-emerald-900/60 border border-emerald-700 text-emerald-300 text-sm">
            {{ session('success') }}
        </div>
    @endif

    @if (session('reset_info'))
        <div class="mb-4 px-4 py-3 rounded-lg bg-amber-900/60 border border-amber-600 text-amber-200 text-sm">
            Password reset for <strong>{{ session('reset_info.username') }}</strong>.
            New password: <code class="font-mono tracking-widest text-amber-100 bg-amber-950/60 px-2 py-0.5 rounded">{{ session('reset_info.password') }}</code>
            — share this with the player, it won't be shown again.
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

    {{-- Page content --}}
    @yield('content')

    {{-- Footer --}}
    @if (session('admin_authed'))
        <div class="mt-6 flex items-center justify-between">
            @yield('footer-left')
            <form method="POST" action="{{ route('admin.logout') }}" class="ml-auto">
                @csrf
                <button type="submit" class="text-sm text-slate-500 hover:text-slate-300 transition">
                    Sign out
                </button>
            </form>
        </div>
    @endif

</div>

@stack('scripts')
</body>
</html>
