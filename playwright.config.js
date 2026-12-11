import { defineConfig, devices } from '@playwright/test';
import { E2E_BASE_URL, E2E_PORT, e2eEnv } from './tests/e2e/e2e-env.js';

export default defineConfig({
    testDir: 'tests/e2e',
    globalSetup: './tests/e2e/global-setup.js',
    fullyParallel: false,
    workers: 1,
    timeout: 60_000,
    reporter: 'list',
    use: {
        baseURL: E2E_BASE_URL,
        trace: 'retain-on-failure',
    },
    projects: [
        { name: 'mobile', use: { ...devices['Pixel 7'] } },
        { name: 'desktop', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } } },
    ],
    webServer: {
        // Chạy thẳng PHP built-in server để biến môi trường (CSDL tạm) không bị artisan serve lọc bỏ.
        // server.php của Laravel lấy thư mục hiện tại làm public, nên phải đứng trong public/.
        command: `php -S 127.0.0.1:${E2E_PORT} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        cwd: 'public',
        url: `${E2E_BASE_URL}/up`,
        env: e2eEnv,
        reuseExistingServer: false,
        stdout: 'ignore',
        stderr: 'pipe',
        timeout: 60_000,
    },
});
