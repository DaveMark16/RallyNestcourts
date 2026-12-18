import { defineConfig } from 'playwright/test';

const PORT = 8123;
export default defineConfig({
  testDir: 'e2e',
  fullyParallel: false,
  workers: 1,
  use: { baseURL: `http://127.0.0.1:${PORT}`, trace: 'off' },
  projects: [
    { name: 'setup', testMatch: /staff\.setup\.mjs/ },
    { name: 'flow', testMatch: /.*\.spec\.mjs/, dependencies: ['setup'] },
  ],
  webServer: {
    command: `php artisan serve --host=127.0.0.1 --port=${PORT}`,
    url: `http://127.0.0.1:${PORT}/`,
    reuseExistingServer: true,
    env: {
      APP_ENV: 'local', DB_CONNECTION: 'sqlite', DB_DATABASE: `${process.cwd()}/database/e2e.sqlite`,
      PAYMENTS_SIMULATED: 'true', XENDIT_SECRET_KEY: '', XENDIT_CALLBACK_TOKEN: 'e2e-callback-token',
      SESSION_DRIVER: 'file', CACHE_STORE: 'file',
    },
  },
});
