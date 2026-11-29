![Minesweep Online](.github/readme_banner.png)

# Minesweep Online

[![Tests](https://github.com/drraccoony/minesweepMMO/actions/workflows/tests.yml/badge.svg)](https://github.com/drraccoony/minesweepMMO/actions/workflows/tests.yml)
[![License: AGPL v3](https://img.shields.io/github/license/drraccoony/minesweepMMO)](LICENSE)
[![Telegram](https://img.shields.io/badge/Telegram-join%20chat-26A5E4?logo=telegram&logoColor=white)](https://t.me/minesweep_online)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white)
![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)

A massively multiplayer take on Minesweeper: everyone plays on one huge shared board in real time. Players can also create private rooms with their own boards.

Built with Laravel, PostgreSQL, and [Laravel Reverb](https://laravel.com/docs/reverb) for real-time WebSockets.

## Running locally with Docker

You only need [Docker](https://docs.docker.com/get-docker/) with Docker Compose. PHP, Composer and Node all run inside the container.

The `laravel.test` container runs the web server, the [Reverb](https://laravel.com/docs/reverb) WebSocket server and the queue worker. Postgres and [Mailpit](https://mailpit.axllent.org/) (catches outgoing email) run alongside it.

### 1. Configure

```bash
cp .env.example .env
```

In `.env`:

- Set `WWWUSER` and `WWWGROUP` to the output of `id -u` and `id -g`, so files the container creates are owned by you. The default of `1000` is right for most Linux users.
- Set `ADMIN_PASSWORD` if you want to use the admin panel at `/admin`.

The defaults use Cloudflare's always-pass Turnstile test keys, so signup works locally without a Cloudflare account.

### 2. Build and start the containers

```bash
docker compose up -d --build
```

The first build takes a few minutes.

### 3. Install dependencies and set up the app

```bash
docker compose exec -u sail laravel.test composer install
docker compose exec -u sail laravel.test php artisan key:generate
docker compose exec -u sail laravel.test php artisan migrate --seed
docker compose exec -u sail laravel.test npm install
docker compose exec -u sail laravel.test npm run build
```

Then restart the app container so the web server, Reverb and queue worker start with dependencies in place:

```bash
docker compose restart laravel.test
```

### 4. Play

| Service | URL |
| --- | --- |
| Game | http://localhost |
| Mailpit (password reset emails) | http://localhost:8025 |

Open the game in two browser windows to see multiplayer updates in real time.

### Day-to-day

- Start / stop: `docker compose up -d` / `docker compose stop`
- Logs: `docker compose logs -f laravel.test`
- Hot-reload frontend while editing JS/CSS: `docker compose exec -u sail laravel.test npm run dev`
- Run the tests: `docker compose exec -u sail laravel.test php artisan test`

[Laravel Sail](https://laravel.com/docs/sail) uses the same `compose.yaml`, so once `composer install` has run you can use `./vendor/bin/sail` as a shortcut (for example, `./vendor/bin/sail artisan migrate`).

The container definitions live in `docker/8.5/`. `supervisord.conf` there controls which processes run in the app container.

### Troubleshooting

- **Port already in use**: change `APP_PORT`, `REVERB_PORT`, `FORWARD_DB_PORT` or `FORWARD_MAILPIT_DASHBOARD_PORT` in `.env`, then `docker compose up -d`.
- **No live updates**: run `docker compose logs laravel.test` and check that Reverb started on port 8080. Don't also run `artisan reverb:start` by hand, because the container already runs it.
- **Permission errors in `storage/` or `vendor/`**: `WWWUSER`/`WWWGROUP` don't match your user. Fix them in `.env` and run `docker compose up -d --build`.

## Self-hosting with the Docker image

A ready-to-run image is published to `ghcr.io/drraccoony/minesweepmmo`. It runs the web server, Reverb (websockets) and the queue worker in one container. All it needs is PostgreSQL.

1. Download [`docker/production/compose.yaml`](docker/production/compose.yaml).
2. Replace every `CHANGE_ME`. Generate `APP_KEY` with `echo "base64:$(openssl rand -base64 32)"` and `REVERB_APP_SECRET` with `openssl rand -hex 32`. Use the same database password in both services.
3. Run `docker compose up -d` and open http://localhost:8000.

Migrations run automatically every time the container starts, so to update you just run `docker compose pull && docker compose up -d`.

Everything is served on port 80 inside the container, websockets included (on `/app`), so a reverse proxy only has to forward a single port. If the proxy terminates HTTPS, make it send `X-Forwarded-Proto` and set `APP_URL` to your public `https://` URL. Any variable from `.env.example` can be set in `environment:`, for example `MAIL_*` to send real email (by default email is only written to the logs).

To build the image yourself: `docker build -f docker/production/Dockerfile -t minesweepmmo .`

## Contributing

Contributions are welcome! See [CONTRIBUTING.md](CONTRIBUTING.md).

## License

Minesweep Online is free software, licensed under the [GNU Affero General Public License v3.0 or later](LICENSE). If you run a modified version of it as a public service, the AGPL requires you to make your modified source code available to its users.
