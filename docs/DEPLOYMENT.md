# Deployment

1. Point the web server at `public/` only. Never expose the project root.
2. Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` to your address, and `SESSION_SECURE_COOKIE=true` behind HTTPS. Set `TRUSTED_PROXIES` if a proxy terminates TLS.
3. Keep the worker alive with systemd or Supervisor: `php artisan queue:work --sleep=1 --tries=3 --timeout=300`. Set `DB_QUEUE_RETRY_AFTER=360`. Restart it after every update (`php artisan queue:restart`).
4. Scheduler: one cron line, `* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1`.
5. Set `OPENFLOW_ALLOW_REGISTRATION=false` once your accounts exist.
6. Back up the database, `storage/app/openflow` and `APP_KEY` together.

Shared hosting without a long-running process can call `php artisan queue:work --stop-when-empty` from cron every minute; runs then start up to a minute late.
