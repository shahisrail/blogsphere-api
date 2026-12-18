#!/bin/sh
set -eu

# Coolify mounts uploads here; newly created volumes may be owned by root.
mkdir -p /app/storage/app/public /app/storage/framework/cache/data /app/storage/framework/sessions /app/storage/framework/views /app/storage/logs /app/bootstrap/cache
chown -R www-data:www-data /app/storage /app/bootstrap/cache

if [ -z "${APP_KEY:-}" ]; then
    echo 'APP_KEY must be supplied by Coolify.' >&2
    exit 1
fi
if [ "${DB_CONNECTION:-}" != 'mysql' ]; then
    echo 'Set DB_CONNECTION=mysql and provide MySQL credentials in Coolify.' >&2
    exit 1
fi

attempt=0
until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: "3306"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); } catch (Throwable $e) { exit(1); }'; do
    attempt=$((attempt + 1))
    if [ "$attempt" -ge 30 ]; then
        echo 'MySQL was not reachable after 60 seconds.' >&2
        exit 1
    fi
    sleep 2
done

php artisan storage:link
php artisan migrate --force
php artisan optimize

# Laravel's schedule:work executes the existing every-minute publishing task.
php artisan schedule:work &
exec "$@"
