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
