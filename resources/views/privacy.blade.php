<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Privacy Policy | MinesweeperMMO</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-900 text-slate-100">

<div class="max-w-2xl mx-auto px-4 py-8">

    {{-- Back link --}}
    <a href="{{ url('/') }}" class="inline-flex items-center gap-1.5 text-sm text-slate-400 hover:text-emerald-400 transition mb-6">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
        </svg>
        Back to game
    </a>

    <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 sm:p-8 shadow-xl mb-8">
        <h1 class="text-2xl font-bold text-white mb-1">Privacy Policy</h1>
        <p class="text-sm text-slate-500 mb-6">Last updated {{ now()->format('F j, Y') }}</p>

        <div class="space-y-6 text-sm text-slate-300 leading-relaxed">

            <p>
                This page explains what information MinesweeperMMO ("we", "the game") collects when you play,
                and how it's used. We keep this to the minimum needed to run a shared multiplayer game.
            </p>

            <section>
                <h2 class="text-base font-semibold text-white mb-2">Information you provide</h2>
                <ul class="list-disc list-inside space-y-1">
                    <li><strong class="text-slate-200">Username:</strong> public, shown to other players and on your profile page.</li>
                    <li><strong class="text-slate-200">Password:</strong> either auto-generated at signup or one you set yourself; stored only as a one-way hash, never in plain text.</li>
                    <li><strong class="text-slate-200">Email address (optional):</strong> only used to recover your password and to notify you if your password is changed. It is never shown to other players or used for marketing.</li>
                    <li><strong class="text-slate-200">Color choice:</strong> public, used to identify your cursor and flags on the board.</li>
                </ul>
            </section>

            <section>
                <h2 class="text-base font-semibold text-white mb-2">Information collected automatically</h2>
                <ul class="list-disc list-inside space-y-1">
                    <li><strong class="text-slate-200">IP address and user agent:</strong> logged against your account for basic abuse/ban enforcement, and visible to admins in the admin panel.</li>
                    <li><strong class="text-slate-200">Gameplay activity:</strong> score, cells cleared, mines hit, flags placed, and similar stats needed to run the game and leaderboards.</li>
                    <li><strong class="text-slate-200">Cursor position:</strong> broadcast live to other players in the same game so you can see each other move; not retained beyond your current session.</li>
                </ul>
            </section>

            <section>
                <h2 class="text-base font-semibold text-white mb-2">Cookies &amp; local storage</h2>
                <p>
                    We use a session cookie to keep you logged in while you play. Your username, color, and
                    password are also cached in your browser's local storage so you can be automatically
                    signed back in. This data stays on your device and isn't sent anywhere except back to us
                    when you play.
                </p>
            </section>

            <section>
                <h2 class="text-base font-semibold text-white mb-2">Third parties</h2>
                <ul class="list-disc list-inside space-y-1">
                    <li><strong class="text-slate-200">Cloudflare Turnstile:</strong> verifies you're not a bot when creating an account. Cloudflare processes your IP address for this purpose; see <a href="https://www.cloudflare.com/privacypolicy/" target="_blank" rel="noopener noreferrer" class="text-emerald-400 hover:underline">Cloudflare's privacy policy</a>.</li>
                    <li><strong class="text-slate-200">Mailgun:</strong> delivers password-related emails on our behalf, if you provided an email address.</li>
                </ul>
                <p class="mt-2">We don't sell your data, and we don't use third-party advertising or tracking.</p>
            </section>

            <section>
                <h2 class="text-base font-semibold text-white mb-2">Your choices</h2>
                <p>
                    You can change your password or color at any time from your profile menu. To request
                    deletion of your account and its data, reach out via our
                    <a href="https://t.me/minesweep_online" target="_blank" rel="noopener noreferrer" class="text-emerald-400 hover:underline">Telegram group</a>.
                </p>
            </section>

            <section>
                <h2 class="text-base font-semibold text-white mb-2">Children's privacy</h2>
                <p>
                    MinesweeperMMO is not directed at children under 13, and we don't knowingly collect
                    information from them.
                </p>
            </section>

            <section>
                <h2 class="text-base font-semibold text-white mb-2">Changes to this policy</h2>
                <p>
                    If this policy changes, we'll update the date at the top of this page.
                </p>
            </section>

        </div>
    </div>

</div>
</body>
</html>
