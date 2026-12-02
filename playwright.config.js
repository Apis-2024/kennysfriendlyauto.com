import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: './tests/E2E',
    globalSetup: './tests/E2E/global-setup.js',
    globalTeardown: './tests/E2E/global-teardown.js',
    timeout: 45_000,
    expect: { timeout: 5_000 },
    fullyParallel: false,
    retries: 0,
    reporter: [['list'], ['html', { outputFolder: 'artifacts/v6/playwright-report', open: 'never' }]],
    use: {
        baseURL: 'http://127.0.0.1:8001',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'off',
        ...devices['Desktop Chrome'],
    },
    webServer: {
        command: 'APP_ENV=testing APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= CACHE_STORE=array SESSION_DRIVER=file QUEUE_CONNECTION=sync DB_CONNECTION=sqlite DB_DATABASE=database/database.sqlite CATALOG_PREVIEW_ENABLED=true CATALOG_PREVIEW_TOKEN=v6-preview-token-for-local-visual-qa-only php artisan serve --host=127.0.0.1 --port=8001',
        url: 'http://127.0.0.1:8001',
        reuseExistingServer: true,
        timeout: 30_000,
    },
});
