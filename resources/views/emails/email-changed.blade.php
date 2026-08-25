<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your MinesweeperMMO Email Was Changed</title>
    <style>
        body { font-family: sans-serif; background: #0f172a; color: #e2e8f0; margin: 0; padding: 0; }
        .wrapper { max-width: 480px; margin: 40px auto; padding: 0 16px; }
        .card { background: #1e293b; border: 1px solid #334155; border-radius: 16px; padding: 36px; }
        h1 { color: #34d399; font-size: 1.4rem; margin: 0 0 8px; }
        p { color: #94a3b8; font-size: 0.95rem; line-height: 1.6; margin: 0 0 20px; }
        .notice { background: #0f172a; border: 1px solid #475569; border-radius: 10px; padding: 16px 20px; margin: 24px 0; }
        .notice p { margin: 0; color: #e2e8f0; }
        .footer { color: #475569; font-size: 0.8rem; margin-top: 24px; }
    </style>
</head>
<body>
    <div class="wrapper">
        <div class="card">
            <h1>💣 MinesweeperMMO</h1>
            <p>Hi <strong style="color:#e2e8f0">{{ $username }}</strong>, the email address on your account was just changed.</p>
            <div class="notice">
                <p>Changed at {{ now()->format('M j, Y \a\t g:i A T') }}@if($ip) from IP {{ $ip }}@endif.</p>
            </div>
            <p>If this was you, no action is needed.</p>
            <p class="footer">If you didn't make this change, use the "Forgot your password?" link on the Returning Player tab to regain access to your account.</p>
        </div>
    </div>
</body>
</html>
