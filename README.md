<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Running Reverb locally (via Sail)

This project uses [Laravel Reverb](https://laravel.com/docs/reverb) for real-time WebSocket broadcasting, run through [Laravel Sail](https://laravel.com/docs/sail).

### 1. Start Sail

```bash
./vendor/bin/sail up -d
```

Sail's `compose.yaml` already forwards the Reverb port to the host:

```yaml
ports:
    - '${REVERB_PORT:-8080}:8080'
```

### 2. Check your `.env`

The following should already be set for local development:

```env
BROADCAST_CONNECTION=reverb

REVERB_APP_ID=...
REVERB_APP_KEY=...
REVERB_APP_SECRET=...
REVERB_HOST=localhost
REVERB_PORT=8080
REVERB_SCHEME=http

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

`REVERB_HOST`/`REVERB_SCHEME`/`REVERB_PORT` are what your browser (frontend) uses to connect, so they should point at `localhost`, not the `laravel.test` container name. The `VITE_*` copies expose these values to the frontend build via Vite.

### 3. Start the Reverb server

In a separate terminal, run the Reverb server inside the Sail container:

```bash
./vendor/bin/sail artisan reverb:start
```

Add `--debug` while developing to see connection/message logs:

```bash
./vendor/bin/sail artisan reverb:start --debug
```

Note: the project's `composer dev` script (`php artisan serve` + queue + pail + `npm run dev`) does **not** start Reverb — it has to be run on its own as shown above.

### 4. Start the Vite dev server

```bash
./vendor/bin/sail npm run dev
```

### 5. Verify it's working

- Visit the app at `http://localhost` and open the browser console — you should see a successful WebSocket connection to `ws://localhost:8080`.
- Trigger a broadcast event from the app (or `php artisan tinker` + `event(new YourEvent(...))`) and confirm it's received client-side.

### Troubleshooting

- **Connection refused**: make sure `sail up` is running and port `8080` isn't already in use on the host (`REVERB_PORT` in `.env` can be changed if it conflicts).
- **CORS / origin errors**: check `allowed_origins` in `config/reverb.php` (defaults to `['*']`).
- **Nothing received client-side**: confirm `BROADCAST_CONNECTION=reverb` in `.env` and that the queue worker is running if your events implement `ShouldBroadcast` via a queued job.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
