import os from 'node:os';
import path from 'node:path';

// E2E luôn chạy trên CSDL SQLite tạm, session cookie, cache bộ nhớ: không đụng MySQL/Redis/storage thật.
export const E2E_PORT = 8123;
export const E2E_BASE_URL = `http://127.0.0.1:${E2E_PORT}`;
export const E2E_DB_FILE = path.join(os.tmpdir(), 'thiepmoitht-e2e.sqlite');

export const e2eEnv = {
    ...process.env,
    APP_URL: E2E_BASE_URL,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: E2E_DB_FILE,
    SESSION_DRIVER: 'cookie',
    CACHE_STORE: 'array',
    QUEUE_CONNECTION: 'sync',
    LOG_CHANNEL: 'stderr',
};
