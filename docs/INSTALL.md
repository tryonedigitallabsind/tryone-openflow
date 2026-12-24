# Install without Docker

Needs PHP 8.2 or newer (curl, mbstring, pdo_sqlite or pdo_mysql), Composer and Node 20+.

```bash
composer install
npm ci && npm run build
cp .env.example .env
php artisan key:generate
touch database/database.sqlite      # or set the MySQL values in .env
php artisan migrate
```

Run these three, each in its own terminal:

```bash
php artisan serve              # web, http://localhost:8000
php artisan queue:work --timeout=300   # runs workflows
php artisan schedule:work      # schedules, intervals, recovery, clean-up
```

Without the queue worker, runs stay "pending". Without the scheduler, timed workflows never start.

Keep `APP_KEY` safe and backed up: stored credentials and webhook secrets cannot be read without it.
