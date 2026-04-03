<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your MinesweeperMMO Password</title>
    <style>
        body { font-family: sans-serif; background: #0f172a; color: #e2e8f0; margin: 0; padding: 0; }
        .wrapper { max-width: 480px; margin: 40px auto; padding: 0 16px; }
        .card { background: #1e293b; border: 1px solid #334155; border-radius: 16px; padding: 36px; }
        h1 { color: #34d399; font-size: 1.4rem; margin: 0 0 8px; }
        p { color: #94a3b8; font-size: 0.95rem; line-height: 1.6; margin: 0 0 20px; }
        .code { font-family: monospace; font-size: 2.5rem; font-weight: bold; letter-spacing: 0.3em;
                color: #f8fafc; background: #0f172a; border: 1px solid #475569;
                border-radius: 10px; padding: 16px 24px; text-align: center; margin: 24px 0; }
        .footer { color: #475569; font-size: 0.8rem; margin-top: 24px; }
    </style>
</head>
<body>
    <div class="wrapper">
        <div class="card">
            <h1>💣 MinesweeperMMO</h1>
            <p>Hi <strong style="color:#e2e8f0">{{ $username }}</strong>, here is your new 5-digit password:</p>
            <div class="code">{{ $password }}</div>
            <p>Use this code on the <strong style="color:#e2e8f0">Returning Player</strong> tab to log back in. Keep it somewhere safe!</p>
            <p class="footer">If you didn't request this, someone may have entered your email address by mistake. You can ignore this message.</p>
        </div>
    </div>
</body>
</html>
