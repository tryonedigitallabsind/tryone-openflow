import { defineConfig } from '@playwright/test';

const env = {
  APP_ENV: 'local', APP_DEBUG: 'false', APP_URL: 'http://127.0.0.1:8088',
  DB_CONNECTION: 'sqlite', DB_DATABASE: '/tmp/openflow-e2e.sqlite', QUEUE_CONNECTION: 'database',
  OPENFLOW_ALLOWED_PRIVATE_HOSTS: '127.0.0.1', PHP_CLI_SERVER_WORKERS: '4',
};

export default defineConfig({
  testDir: '.',
  timeout: 60_000,
  workers: 1,
  use: { baseURL: env.APP_URL, launchOptions: process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {}, viewport: { width: 1440, height: 900 } },
  webServer: [
    { command: 'cd .. && rm -f /tmp/openflow-e2e.sqlite && touch /tmp/openflow-e2e.sqlite && php artisan migrate --force && (php artisan queue:work --sleep=1 & exec php artisan serve --port=8088 --no-reload)', url: env.APP_URL + '/up', env: { ...process.env, ...env } },
    { command: 'node echo.js', url: 'http://127.0.0.1:8099/' },
  ],
});
