# BlogSphere API

Laravel 12, Sanctum, and SQLite backend for the BlogSphere internship project. Frontend repository: [blogsphere](https://github.com/shahisrail/blogsphere).

## macOS setup

Install PHP 8.4, Composer, and the required PHP extensions. Use PHP 8.4 explicitly; newer PHP 8.6 currently causes dependency compatibility errors in this project.

```bash
brew install php@8.4 composer
export PATH="/opt/homebrew/opt/php@8.4/bin:$PATH"
php -v
composer install
cp .env.example .env
mkdir -p database
[ -f database/database.sqlite ] || touch database/database.sqlite
php artisan key:generate
php artisan migrate
php artisan storage:link
php artisan serve --host=127.0.0.1 --port=8000
```

Use `php artisan db:seed` only for a new demo database. Never run `migrate:fresh` on a database containing records. SQLite databases, backups, `.env`, uploaded media, and `vendor` are excluded from Git.

For scheduled posts, run `php artisan schedule:work` in another terminal. A writer's scheduled story waits for admin approval before publishing at its scheduled time.

## API documentation and tests

Open `http://127.0.0.1:8000/docs/` for the self-hosted Swagger UI. Log in, copy the Sanctum token, and use **Authorize** to test member or admin endpoints. Swagger write operations change the active database, so use a disposable account for Try it out.

```bash
php artisan test
```

Tests use an isolated SQLite database. `SwaggerContractTest` verifies that the OpenAPI document covers every API route and checks guest/member/admin access. The source for the generated document is `docs/generate_openapi.py`; its synchronized Swagger assets are in `public/docs`.

## Platform additions

Published stories have related and popular API lists (`GET /api/posts/{post}/related` and `GET /api/posts/popular`). Stories can also be read by their stable slug at `GET /api/posts/by-slug/{slug}`; numeric ID URLs remain available. Large story lists support optional `page` and `per_page` query parameters (maximum 50 per page). Without `page`, the original array response remains unchanged for older clients.

Administrator changes are recorded in `admin_audit_logs` with the actor, action, details, and time. The admin activity endpoint now reads this audit trail. Apply migrations with `php artisan migrate` after backing up an existing SQLite database. The Swagger document covers the current 54 API operations; run `npm run docs:sync` from the sibling frontend repository when API routes change.

## Coolify Docker deployment (MySQL)

Select **Dockerfile** as the build pack, with Dockerfile path `Dockerfile`, build context `.`, and container port **80**. Do not use Railpack install, build, or start commands. The image uses PHP 8.4 and Apache; Composer and production dependencies are installed while building. No Node.js build is needed for this API.

Set these Coolify environment variables before deployment (replace values with your own):

```dotenv
APP_NAME=BlogSphere
APP_ENV=production
APP_DEBUG=false
APP_URL=https://blogsphere-api.devshahisrail.com
APP_KEY=base64:YOUR_STABLE_GENERATED_KEY
DB_CONNECTION=mysql
DB_HOST=YOUR_COOLIFY_MYSQL_HOST
DB_PORT=3306
DB_DATABASE=YOUR_DATABASE
DB_USERNAME=YOUR_USER
DB_PASSWORD=YOUR_PASSWORD
CORS_ALLOWED_ORIGINS=https://blogsphere.devshahisrail.com
TRUSTED_PROXIES=*
FILESYSTEM_DISK=public
LOG_CHANNEL=stderr
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
```

Generate `APP_KEY` once with `php artisan key:generate --show` in a trusted environment. Keep it in Coolify, not Git, and do not regenerate it on redeploy. Point `DB_HOST` at Coolify's internal MySQL hostname; do not use `localhost` unless MySQL runs in the same container. MySQL 8.4 is supported through `pdo_mysql`.

Add a **persistent storage** mount in Coolify: container path `/app/storage/app/public` (use a named volume or stable host directory). This keeps cover, editor, profile, and branding uploads across redeploys. The container creates `/app/public/storage` as a symlink to this path. Keep the database on its own persistent MySQL service. Never run `migrate:fresh` on the production database.

The entrypoint runs `php artisan migrate --force` on startup, then starts Apache and Laravel's `schedule:work` for scheduled posts. Migrations are additive; back up MySQL before a deployment that changes the schema. Health check: `GET /up` on port 80. Coolify should route the HTTPS domain to this HTTP port through its proxy.

The frontend must be built with `VITE_API_URL=https://blogsphere-api.devshahisrail.com/api`. After setting CORS or domain variables, redeploy the backend so Laravel's configuration cache refreshes.
