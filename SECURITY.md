# Security Policy

## Supported versions

Minesweep Online doesn't publish versioned releases. Security fixes go into the `main` branch and the official hosted game. If you self-host, keep up to date with `main`.

## Reporting a vulnerability

**Please don't report security vulnerabilities in public issues, pull requests or discussions.**

Report them privately through GitHub's [private vulnerability reporting](https://github.com/drraccoony/minesweepMMO/security/advisories/new). Please include:

- what the vulnerability is and what an attacker could do with it
- steps to reproduce it, or a proof of concept
- the affected code, URL or endpoint, if you know it

## What to expect

This is a project maintained by one person in their spare time, so please be patient.

- You'll get an acknowledgement within 7 days.
- Once the issue is confirmed, I'll work on a fix and keep you updated on progress.
- After the fix is deployed, the advisory will be published. You'll be credited unless you'd prefer to stay anonymous.

There's no bug bounty.

## Scope

In scope:

- the code in this repository
- the official hosted instance of the game

Out of scope:

- denial-of-service, load or stress testing against the hosted game
- spam, automated account creation, or bots that don't exploit a vulnerability
- social engineering of players or the maintainer
- instances self-hosted by other people (report those to whoever runs them)
- vulnerabilities in third-party dependencies like Laravel or Reverb, unless this project uses them in an insecure way (report those upstream)
- the Cloudflare Turnstile test keys in `.env.example`, which are public, always-pass keys meant only for local development

## Testing guidelines

When looking for vulnerabilities on the hosted game, please:

- use your own accounts, and don't access, change or delete other players' data
- avoid disrupting the game for other players
- stop and report as soon as you've confirmed a vulnerability, rather than exploiting it further

Good-faith research that follows these guidelines is welcome, and I won't pursue legal action over it.
