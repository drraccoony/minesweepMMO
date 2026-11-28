# Contributing to Minesweep Online

Thanks for your interest in contributing! Bug reports, ideas and pull requests are all welcome.

## Reporting bugs and suggesting features

Open an [issue](https://github.com/drraccoony/minesweepMMO/issues). For bugs, include:

- what you did, what you expected, and what happened instead
- your browser and device (desktop or mobile)
- any errors from the browser console or `storage/logs/laravel.log`

For larger changes, open an issue to discuss the idea before you start writing code, so nobody's time is wasted on something that doesn't fit the game.

## Security issues

Please **don't** open a public issue for security vulnerabilities. See [SECURITY.md](SECURITY.md) for how to report them privately.

## Development setup

Follow [Running locally with Docker](README.md#running-locally-with-docker) in the README. You only need Docker.

The commands below use `docker compose exec -u sail laravel.test ...`. If you prefer, `./vendor/bin/sail ...` does the same thing with less typing.

## Making changes

1. Fork the repository and create a branch from `main`.
2. Make your change, following the conventions in the surrounding code.
3. Add or update tests for any behavior you change. Tests use PHPUnit and live in `tests/`. Most should be feature tests.
4. Run the tests:

   ```bash
   docker compose exec -u sail laravel.test php artisan test
   ```

5. Format PHP code with [Pint](https://laravel.com/docs/pint):

   ```bash
   docker compose exec -u sail laravel.test vendor/bin/pint --dirty
   ```

6. If you changed frontend code, check it builds:

   ```bash
   docker compose exec -u sail laravel.test npm run build
   ```

7. Open a pull request describing what you changed and why. Link the related issue if there is one, and include screenshots or a short clip for visual changes.

Keep pull requests focused on one change; several small PRs are easier to review than one large one.

## AI-assisted contributions

AI tools are welcome as productivity aids, but you are responsible for everything you submit. Read the [AI Contributions Policy](.github/AI_POLICY.md) before opening a pull request that involves AI-generated code or text.

## Things to keep in mind

- **Real-time performance matters.** Boards can be very large and have many players at once. Be careful with anything that runs on every reveal, flag or cursor move, on both the server (`GameController`, `GameBoard`) and the client (`resources/js/game/render.js`).
- **Database changes go in new migrations.** Don't edit existing migrations, since they've already run on live databases.
- **Don't add dependencies** (Composer or npm) without discussing it in an issue first.

## License

Minesweep Online is licensed under the [GNU Affero General Public License v3.0 or later](LICENSE). By submitting a contribution, you agree that it will be licensed under the same terms.
