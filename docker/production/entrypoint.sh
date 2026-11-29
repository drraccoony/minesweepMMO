#!/bin/sh
set -e

cd /var/www/html

# A mounted volume may hide the directories created at build time.
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

# Only run setup when starting the full stack, not for one-off commands
# like `docker run <image> php artisan ...`.
if [ "$1" = "supervisord" ]; then
    if [ -z "$APP_KEY" ]; then
        echo "APP_KEY is not set. Generate one with:" >&2
        echo "  echo \"base64:$(openssl rand -base64 32)\"" >&2
        exit 1
    fi

    if [ -z "$REVERB_APP_SECRET" ]; then
        echo "REVERB_APP_SECRET is not set. Use any long random string, e.g. the output of: openssl rand -hex 32" >&2
        exit 1
    fi

    php artisan config:clear > /dev/null

    attempts=0
    until php artisan migrate --force --no-interaction; do
        attempts=$((attempts + 1))
        if [ "$attempts" -ge 30 ]; then
            echo "Database still unreachable after 30 attempts, giving up." >&2
            exit 1
        fi
        echo "Waiting for the database ($attempts/30)..."
        sleep 2
    done

    php artisan db:seed --class=AchievementSeeder --force --no-interaction
    php artisan optimize
    chown -R www-data:www-data storage bootstrap/cache
fi

exec "$@"
