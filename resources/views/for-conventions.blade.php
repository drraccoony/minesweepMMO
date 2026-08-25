<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Minesweep Online | Bring it to your con</title>
    <meta name="description" content="Minesweep Online is a massively multiplayer take on the classic. We'll bring a private instance and a custom con-exclusive badge to your convention, meetup, or fandom gathering.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Chakra+Petch:wght@500;600;700&family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
      :root {
        --bg: #eef1f8;
        --bg-deep: #e3e8f4;
        --surface: #ffffff;
        --surface-hi: #f5f7fd;
        --line: #d7deee;
        --text: #10182f;
        --text-dim: #545f81;
        --accent: #cf3a30;
        --accent-ink: #ffffff;
        --accent-soft: #fbe1de;
        --num-1: #1d4ed8;
        --num-2: #158a4a;
        --num-3: #cf3a30;
        --num-4: #5b3aa8;
        --cell-hidden: #c6cfe4;
        --cell-hidden-edge: #eef2fb;
        --shadow: 0 20px 50px -25px rgba(16, 24, 47, 0.35);
      }

      @media (prefers-color-scheme: dark) {
        :root:not([data-theme="light"]) {
          --bg: #0f172a;
          --bg-deep: #0a0f1f;
          --surface: #172038;
          --surface-hi: #1f2a4a;
          --line: #2c3a5e;
          --text: #eef1fb;
          --text-dim: #97a3c4;
          --accent: #ff5b50;
          --accent-ink: #1a0605;
          --accent-soft: #3a1714;
          --num-1: #5b8dff;
          --num-2: #34c37c;
          --num-3: #ff6b60;
          --num-4: #a98cff;
          --cell-hidden: #29365a;
          --cell-hidden-edge: #34426c;
          --shadow: 0 20px 60px -20px rgba(0, 0, 0, 0.6);
        }
      }

      :root[data-theme="dark"] {
        --bg: #0f172a;
        --bg-deep: #0a0f1f;
        --surface: #172038;
        --surface-hi: #1f2a4a;
        --line: #2c3a5e;
        --text: #eef1fb;
        --text-dim: #97a3c4;
        --accent: #ff5b50;
        --accent-ink: #1a0605;
        --accent-soft: #3a1714;
        --num-1: #5b8dff;
        --num-2: #34c37c;
        --num-3: #ff6b60;
        --num-4: #a98cff;
        --cell-hidden: #29365a;
        --cell-hidden-edge: #34426c;
        --shadow: 0 20px 60px -20px rgba(0, 0, 0, 0.6);
      }

      * { box-sizing: border-box; }

      body {
        margin: 0;
        background: var(--bg);
        color: var(--text);
        font-family: "IBM Plex Sans", ui-sans-serif, system-ui, sans-serif;
        font-size: 16px;
        line-height: 1.6;
        -webkit-font-smoothing: antialiased;
      }

      h1, h2, h3 {
        font-family: "Chakra Petch", "IBM Plex Sans", sans-serif;
        font-weight: 700;
        line-height: 1.12;
        text-wrap: balance;
        margin: 0;
        color: var(--text);
      }

      p { margin: 0; }

      a { color: inherit; }

      .mono {
        font-family: "IBM Plex Mono", ui-monospace, monospace;
        font-variant-numeric: tabular-nums;
      }

      .eyebrow {
        font-family: "IBM Plex Mono", monospace;
        font-size: 0.72rem;
        letter-spacing: 0.16em;
        text-transform: uppercase;
        color: var(--accent);
        font-weight: 500;
      }

      .wrap {
        max-width: 1080px;
        margin: 0 auto;
        padding: 0 clamp(1.25rem, 4vw, 2.5rem);
      }

      /* ---------- top bar ---------- */

      header.top {
        padding: 1.5rem 0;
        border-bottom: 1px solid var(--line);
      }
      header.top .wrap {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
      }
      .brand {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        font-family: "Chakra Petch", sans-serif;
        font-weight: 700;
        font-size: 1.05rem;
        letter-spacing: 0.01em;
      }
      .brand .flagmark { width: 22px; height: 22px; flex: none; }
      .brand small {
        display: block;
        font-family: "IBM Plex Mono", monospace;
        font-weight: 400;
        font-size: 0.65rem;
        letter-spacing: 0.1em;
        color: var(--text-dim);
        text-transform: uppercase;
      }
      header.top .cta-link {
        font-family: "IBM Plex Mono", monospace;
        font-size: 0.8rem;
        font-weight: 500;
        color: var(--text-dim);
        text-decoration: none;
        border: 1px solid var(--line);
        padding: 0.5rem 0.9rem;
        border-radius: 6px;
        white-space: nowrap;
      }
      header.top .cta-link:hover { border-color: var(--accent); color: var(--accent); }

      /* ---------- hero ---------- */

      .hero {
        padding: clamp(3rem, 7vw, 5.5rem) 0 clamp(2.5rem, 6vw, 4rem);
        background:
          radial-gradient(ellipse 900px 500px at 15% -10%, var(--accent-soft), transparent 60%),
          var(--bg);
      }
      .hero .wrap {
        display: grid;
        grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr);
        gap: clamp(2rem, 5vw, 3.5rem);
        align-items: center;
      }
      @media (max-width: 860px) {
        .hero .wrap { grid-template-columns: 1fr; }
      }
      .hero h1 {
        font-size: clamp(2.1rem, 4.4vw, 3.15rem);
        margin: 0.6rem 0 1.1rem;
      }
      .hero h1 em {
        font-style: normal;
        color: var(--accent);
      }
      .hero p.lede {
        color: var(--text-dim);
        font-size: 1.08rem;
        max-width: 46ch;
      }
      .hero-ctas {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
        margin-top: 1.75rem;
      }

      .btn {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        font-family: "IBM Plex Sans", sans-serif;
        font-weight: 600;
        font-size: 0.92rem;
        padding: 0.8rem 1.35rem;
        border-radius: 8px;
        text-decoration: none;
        border: 1px solid transparent;
        transition: transform 0.15s ease, box-shadow 0.15s ease;
      }
      .btn-primary { background: var(--accent); color: var(--accent-ink); }
      .btn-primary:hover { transform: translateY(-1px); box-shadow: 0 10px 24px -12px var(--accent); }
      .btn-ghost { background: transparent; color: var(--text); border-color: var(--line); }
      .btn-ghost:hover { border-color: var(--accent); color: var(--accent); }

      /* ---------- hero board ---------- */

      .board-stage {
        position: relative;
        display: flex;
        justify-content: center;
      }
      .board-frame {
        background: var(--surface);
        border: 1px solid var(--line);
        border-radius: 14px;
        padding: 1.1rem;
        box-shadow: var(--shadow);
        position: relative;
      }
      .board-frame .hud {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 0.85rem;
        font-family: "IBM Plex Mono", monospace;
        font-size: 0.72rem;
        color: var(--text-dim);
      }
      .board-frame .hud .dot {
        width: 6px; height: 6px; border-radius: 50%;
        background: var(--num-2);
        display: inline-block;
        margin-right: 0.4rem;
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--num-2) 22%, transparent);
      }
      .board {
        display: grid;
        grid-template-columns: repeat(9, 30px);
        grid-template-rows: repeat(7, 30px);
        gap: 2px;
      }
      .cell {
        display: flex;
        align-items: center;
        justify-content: center;
        font-family: "IBM Plex Mono", monospace;
        font-weight: 600;
        font-size: 0.85rem;
        border-radius: 3px;
        animation: reveal 0.4s ease backwards;
      }
      .cell.hidden {
        background: linear-gradient(155deg, var(--cell-hidden-edge), var(--cell-hidden));
      }
      .cell.open { background: var(--surface-hi); color: var(--text-dim); }
      .cell.n1 { color: var(--num-1); }
      .cell.n2 { color: var(--num-2); }
      .cell.n3 { color: var(--num-3); }
      .cell.n4 { color: var(--num-4); }
      .cell.flag { background: linear-gradient(155deg, var(--cell-hidden-edge), var(--cell-hidden)); }
      .cell.flag svg { width: 14px; height: 14px; }

      @keyframes reveal {
        from { opacity: 0; transform: scale(0.55); }
        to { opacity: 1; transform: scale(1); }
      }
      @media (prefers-reduced-motion: reduce) {
        .cell { animation: none; }
      }

      .cursor-tag {
        position: absolute;
        display: flex;
        align-items: center;
        gap: 0.3rem;
        font-family: "IBM Plex Mono", monospace;
        font-size: 0.62rem;
        font-weight: 500;
        padding: 0.15rem 0.45rem 0.15rem 0.3rem;
        border-radius: 5px 5px 5px 1px;
        color: #fff;
        white-space: nowrap;
        animation: drift 5.5s ease-in-out infinite;
        pointer-events: none;
      }
      .cursor-tag svg { width: 10px; height: 10px; }
      .cursor-tag.c1 { top: -10px; right: 18%; background: var(--num-1); animation-delay: 0s; }
      .cursor-tag.c2 { bottom: 22%; left: -14px; background: var(--num-2); animation-delay: 1.4s; }
      .cursor-tag.c3 { bottom: -12px; right: 28%; background: var(--accent); animation-delay: 2.7s; }
      @keyframes drift {
        0%, 100% { transform: translate(0, 0); }
        50% { transform: translate(6px, -5px); }
      }
      @media (prefers-reduced-motion: reduce) {
        .cursor-tag { animation: none; }
      }

      /* ---------- generic section ---------- */

      section { padding: clamp(3rem, 6vw, 4.5rem) 0; }
      .section-head {
        max-width: 60ch;
        margin-bottom: clamp(2rem, 4vw, 2.75rem);
      }
      .section-head h2 {
        font-size: clamp(1.5rem, 2.6vw, 2rem);
        margin-top: 0.5rem;
      }
      .section-head p { color: var(--text-dim); margin-top: 0.6rem; font-size: 1rem; }

      .divider { border: none; border-top: 1px solid var(--line); margin: 0; }

      /* ---------- why-it-works strip ---------- */

      .fit-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 1.25rem;
      }
      @media (max-width: 780px) { .fit-grid { grid-template-columns: 1fr; } }
      .fit-card {
        background: var(--surface);
        border: 1px solid var(--line);
        border-radius: 12px;
        padding: 1.5rem;
      }
      .fit-card svg { width: 22px; height: 22px; color: var(--accent); margin-bottom: 0.9rem; }
      .fit-card h3 { font-size: 1.02rem; margin-bottom: 0.5rem; }
      .fit-card p { color: var(--text-dim); font-size: 0.92rem; }

      /* ---------- demo video ---------- */

      .video-band {
        width: 100%;
        height: clamp(220px, 34vw, 460px);
        overflow: hidden;
        background: var(--bg-deep);
        border-top: 1px solid var(--line);
        border-bottom: 1px solid var(--line);
        line-height: 0;
      }
      .video-band video {
        display: block;
        width: 100%;
        height: 100%;
        object-fit: cover;
      }

      /* ---------- features ---------- */

      .feature-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 1px;
        background: var(--line);
        border: 1px solid var(--line);
        border-radius: 12px;
        overflow: hidden;
      }
      @media (max-width: 900px) { .feature-grid { grid-template-columns: repeat(2, 1fr); } }
      @media (max-width: 520px) { .feature-grid { grid-template-columns: 1fr; } }
      .feature {
        background: var(--surface);
        padding: 1.5rem 1.4rem;
      }
      .feature svg { width: 20px; height: 20px; color: var(--accent); }
      .feature h3 {
        font-family: "IBM Plex Sans", sans-serif;
        font-weight: 600;
        font-size: 0.95rem;
        margin: 0.85rem 0 0.4rem;
      }
      .feature p { color: var(--text-dim); font-size: 0.87rem; }

      /* ---------- cta band ---------- */

      .cta-band {
        background: linear-gradient(155deg, var(--bg-deep), var(--surface));
        border-top: 1px solid var(--line);
        border-bottom: 1px solid var(--line);
      }
      .cta-band .wrap {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 1.75rem;
      }
      .cta-band h2 { font-size: clamp(1.4rem, 2.4vw, 1.9rem); max-width: 22ch; }
      .cta-band .cta-actions { display: flex; flex-wrap: wrap; gap: 0.75rem; }

      /* ---------- footer ---------- */

      footer { padding: 2.25rem 0 3rem; }
      footer .wrap {
        display: flex;
        flex-wrap: wrap;
        gap: 1rem;
        justify-content: space-between;
        align-items: center;
        color: var(--text-dim);
        font-size: 0.82rem;
      }
      footer a { color: var(--text-dim); text-decoration: underline; text-underline-offset: 2px; }
      footer a:hover { color: var(--accent); }

      :focus-visible {
        outline: 2px solid var(--accent);
        outline-offset: 2px;
      }
    </style>
</head>
<body>

<header class="top">
  <div class="wrap">
    <div class="brand">
      <svg class="flagmark" viewBox="0 0 24 24" fill="none" stroke="currentColor" style="color:var(--accent)">
        <path d="M6 21V4" stroke-width="2" stroke-linecap="round"/>
        <path d="M6 4h11l-3 3.2L17 10H6" stroke-width="2" stroke-linejoin="round" fill="var(--accent)"/>
      </svg>
      <span>MINESWEEP ONLINE<small>Con Edition</small></span>
    </div>
    <a class="cta-link" href="mailto:drraccoony@gmail.com">drraccoony@gmail.com</a>
  </div>
</header>

<main>
  <section class="hero">
    <div class="wrap">
      <div>
        <span class="eyebrow">For cons, meetups &amp; fandom gatherings</span>
        <h1>Turn your con into <em>one shared minefield.</em></h1>
        <p class="lede">Minesweep Online is a massively multiplayer take on the classic, with hundreds of congoers clearing a single board together, live. We'll stand up a private instance for your con, running on a screen wherever your people already gather, with a badge nobody outside your event can unlock.</p>
        <div class="hero-ctas">
          <a class="btn btn-primary" href="mailto:drraccoony@gmail.com?subject=Minesweep%20Online%20for%20our%20con">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16v12H4z"/><path d="m4 7 8 6 8-6"/></svg>
            Email us about your con
          </a>
          <a class="btn btn-ghost" href="https://t.me/minesweep_online" target="_blank" rel="noopener noreferrer">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 3 3 10.5l6.5 2.3L18 6l-7 9 5.5 6L21 3Z"/></svg>
            Mention it in the group chat
          </a>
        </div>
      </div>

      <div class="board-stage">
        <div class="board-frame">
          <div class="hud">
            <span><span class="dot"></span>128 sweeping now</span>
            <span class="mono">62% cleared</span>
          </div>
          <div class="board" aria-hidden="true">
            <!-- row 1 -->
            <div class="cell hidden" style="animation-delay:.02s"></div>
            <div class="cell open n1" style="animation-delay:.04s">1</div>
            <div class="cell open" style="animation-delay:.06s"></div>
            <div class="cell open n1" style="animation-delay:.08s">1</div>
            <div class="cell hidden" style="animation-delay:.10s"></div>
            <div class="cell open n2" style="animation-delay:.12s">2</div>
            <div class="cell open n1" style="animation-delay:.14s">1</div>
            <div class="cell open" style="animation-delay:.16s"></div>
            <div class="cell hidden" style="animation-delay:.18s"></div>
            <!-- row 2 -->
            <div class="cell open n2" style="animation-delay:.03s">2</div>
            <div class="cell open n3" style="animation-delay:.05s">3</div>
            <div class="cell flag" style="animation-delay:.07s"><svg viewBox="0 0 24 24" fill="none" stroke="var(--accent)" stroke-width="2.4"><path d="M6 21V4"/><path d="M6 4h11l-3 3.2L17 10H6" fill="var(--accent)"/></svg></div>
            <div class="cell open n1" style="animation-delay:.09s">1</div>
            <div class="cell open" style="animation-delay:.11s"></div>
            <div class="cell open n1" style="animation-delay:.13s">1</div>
            <div class="cell hidden" style="animation-delay:.15s"></div>
            <div class="cell open n2" style="animation-delay:.17s">2</div>
            <div class="cell open n1" style="animation-delay:.19s">1</div>
            <!-- row 3 -->
            <div class="cell hidden" style="animation-delay:.05s"></div>
            <div class="cell open n4" style="animation-delay:.07s">4</div>
            <div class="cell open n2" style="animation-delay:.09s">2</div>
            <div class="cell open" style="animation-delay:.11s"></div>
            <div class="cell open n1" style="animation-delay:.13s">1</div>
            <div class="cell flag" style="animation-delay:.15s"><svg viewBox="0 0 24 24" fill="none" stroke="var(--accent)" stroke-width="2.4"><path d="M6 21V4"/><path d="M6 4h11l-3 3.2L17 10H6" fill="var(--accent)"/></svg></div>
            <div class="cell open n1" style="animation-delay:.17s">1</div>
            <div class="cell open" style="animation-delay:.19s"></div>
            <div class="cell hidden" style="animation-delay:.21s"></div>
            <!-- row 4 -->
            <div class="cell open n1" style="animation-delay:.06s">1</div>
            <div class="cell open" style="animation-delay:.08s"></div>
            <div class="cell open" style="animation-delay:.10s"></div>
            <div class="cell open n1" style="animation-delay:.12s">1</div>
            <div class="cell open n2" style="animation-delay:.14s">2</div>
            <div class="cell open n2" style="animation-delay:.16s">2</div>
            <div class="cell open n1" style="animation-delay:.18s">1</div>
            <div class="cell hidden" style="animation-delay:.20s"></div>
            <div class="cell open n1" style="animation-delay:.22s">1</div>
            <!-- row 5 -->
            <div class="cell hidden" style="animation-delay:.08s"></div>
            <div class="cell hidden" style="animation-delay:.10s"></div>
            <div class="cell open n1" style="animation-delay:.12s">1</div>
            <div class="cell open" style="animation-delay:.14s"></div>
            <div class="cell open" style="animation-delay:.16s"></div>
            <div class="cell open n1" style="animation-delay:.18s">1</div>
            <div class="cell flag" style="animation-delay:.20s"><svg viewBox="0 0 24 24" fill="none" stroke="var(--accent)" stroke-width="2.4"><path d="M6 21V4"/><path d="M6 4h11l-3 3.2L17 10H6" fill="var(--accent)"/></svg></div>
            <div class="cell open n3" style="animation-delay:.22s">3</div>
            <div class="cell hidden" style="animation-delay:.24s"></div>
            <!-- row 6 -->
            <div class="cell open n2" style="animation-delay:.09s">2</div>
            <div class="cell open n1" style="animation-delay:.11s">1</div>
            <div class="cell open" style="animation-delay:.13s"></div>
            <div class="cell open n1" style="animation-delay:.15s">1</div>
            <div class="cell hidden" style="animation-delay:.17s"></div>
            <div class="cell open n1" style="animation-delay:.19s">1</div>
            <div class="cell open n2" style="animation-delay:.21s">2</div>
            <div class="cell open n1" style="animation-delay:.23s">1</div>
            <div class="cell hidden" style="animation-delay:.25s"></div>
            <!-- row 7 -->
            <div class="cell hidden" style="animation-delay:.11s"></div>
            <div class="cell hidden" style="animation-delay:.13s"></div>
            <div class="cell open n1" style="animation-delay:.15s">1</div>
            <div class="cell open" style="animation-delay:.17s"></div>
            <div class="cell open" style="animation-delay:.19s"></div>
            <div class="cell open" style="animation-delay:.21s"></div>
            <div class="cell open n1" style="animation-delay:.23s">1</div>
            <div class="cell hidden" style="animation-delay:.25s"></div>
            <div class="cell hidden" style="animation-delay:.27s"></div>
          </div>

          <div class="cursor-tag c1"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M5 3l14 8-6 1.5L11 20 5 3z"/></svg>jax_sweeps</div>
          <div class="cursor-tag c2"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M5 3l14 8-6 1.5L11 20 5 3z"/></svg>maren_r</div>
          <div class="cursor-tag c3"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M5 3l14 8-6 1.5L11 20 5 3z"/></svg>nyitah</div>
        </div>
      </div>
    </div>
  </section>

  <div class="video-band">
    <video autoplay muted loop playsinline preload="auto" aria-label="Live gameplay footage of players sweeping the shared Minesweep Online board">
      <source src="{{ asset('assets/hero_players_demo.webm') }}" type="video/webm">
    </video>
  </div>

  <section>
    <div class="wrap">
      <div class="section-head">
        <span class="eyebrow">Why it works at a con</span>
        <h2>Built for a hallway crowd, not a lobby TV.</h2>
        <p>Most "fun activities" at cons are single-player or need staff running them. This one is built to have a crowd in it at once, and to look like it from across the hall.</p>
      </div>
      <div class="fit-grid">
        <div class="fit-card">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="14" rx="2"/><path d="M8 21h8M12 18v3"/><circle cx="7.5" cy="9" r="1"/></svg>
          <h3>No install, no line</h3>
          <p>It's an installable web app with no app store and no account wall. Scan the QR code on the screen and you're placing flags in seconds between panels.</p>
        </div>
        <div class="fit-card">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
          <h3>Built for the big screen</h3>
          <p>A dedicated signage view shows the live board, player count, and completion percentage, the exact thing worth putting on a TV in the con suite or by registration.</p>
        </div>
        <div class="fit-card">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M13 2 4 14h6l-1 8 9-12h-6l1-8Z"/></svg>
          <h3>Runs on whatever you've got</h3>
          <p>Performance mode simplifies rendering and drops animation, so the board stays smooth on a con suite TV, a borrowed laptop, or whatever's plugged in.</p>
        </div>
      </div>
    </div>
  </section>

  <hr class="divider" />

  <section>
    <div class="wrap">
      <div class="section-head">
        <span class="eyebrow">What's in the box</span>
        <h2>Everything the public game does, scoped to your con.</h2>
      </div>
      <div class="feature-grid">
        <div class="feature">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 9h18M3 15h18M9 3v18M15 3v18" /></svg>
          <h3>One shared board</h3>
          <p>Every click, flag, and chord updates instantly for everyone watching: one board, played together.</p>
        </div>
        <div class="feature">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 3l14 8-6 1.5L11 20 5 3z"/></svg>
          <h3>Live cursors</h3>
          <p>Every player's cursor moves across the board in its own color, so a crowd on the big screen actually looks like a crowd.</p>
        </div>
        <div class="feature">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 21h8M12 17v4M6 3h12v4a6 6 0 0 1-12 0V3Z"/><path d="M6 5H3v1a4 4 0 0 0 4 4M18 5h3v1a4 4 0 0 1-4 4"/></svg>
          <h3>Scoring &amp; win bonuses</h3>
          <p>A running leaderboard rewards speed and flag accuracy, giving congoers a reason to keep coming back between panels.</p>
        </div>
        <div class="feature">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2 2 7l10 5 10-5-10-5Z"/><path d="M2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
          <h3>Achievements</h3>
          <p>A built-in achievement system gives congoers something to chase for the whole weekend.</p>
        </div>
        <div class="feature">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/><circle cx="17" cy="8" r="1.5"/></svg>
          <h3>Signage view</h3>
          <p>A purpose-built big-screen mode: live player count, board completion, and a join QR code, no phone required just to watch.</p>
        </div>
        <div class="feature">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"/><circle cx="12" cy="12" r="3"/></svg>
          <h3>Follow mode</h3>
          <p>The signage screen can fade-track whoever's leading the board, so there's always a face to point a camera at.</p>
        </div>
        <div class="feature">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2 3 6v6c0 5 3.8 8.7 9 10 5.2-1.3 9-5 9-10V6l-9-4Z"/></svg>
          <h3>Private instance</h3>
          <p>Your con gets its own board, isolated from the public game, so your congoers aren't competing with strangers online.</p>
        </div>
        <div class="feature">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4h16v12H8l-4 4V4Z"/></svg>
          <h3>Moderated &amp; hands-off</h3>
          <p>Filtered usernames, admin announcements, board locking, and a reporting system mean it runs itself once it's live.</p>
        </div>
      </div>
    </div>
  </section>

  <section class="cta-band">
    <div class="wrap">
      <h2>Bring Minesweep Online to your con.</h2>
      <div class="cta-actions">
        <a class="btn btn-primary" href="mailto:drraccoony@gmail.com?subject=Minesweep%20Online%20for%20our%20con">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16v12H4z"/><path d="m4 7 8 6 8-6"/></svg>
          drraccoony@gmail.com
        </a>
        <a class="btn btn-ghost" href="https://t.me/minesweep_online" target="_blank" rel="noopener noreferrer">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 3 3 10.5l6.5 2.3L18 6l-7 9 5.5 6L21 3Z"/></svg>
          Telegram group chat
        </a>
      </div>
    </div>
  </section>

  <footer>
    <div class="wrap">
      <span>Minesweep Online, a community-run multiplayer minesweeper happy to team up with cons, meetups, and fandom gatherings.</span>
      <span><a href="https://t.me/minesweep_online" target="_blank" rel="noopener noreferrer">t.me/minesweep_online</a></span>
    </div>
  </footer>
</main>
</body>
</html>
