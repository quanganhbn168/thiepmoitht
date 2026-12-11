import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import { E2E_DB_FILE, e2eEnv } from './e2e-env.js';

export default function globalSetup() {
    fs.writeFileSync(E2E_DB_FILE, '');

    const run = (args) => execFileSync('php', ['artisan', ...args], { env: e2eEnv, stdio: 'inherit' });

    run(['migrate:fresh', '--force']);
    run(['db:seed', '--class=ToanNamAnniversarySeeder', '--force']);
    run(['db:seed', '--class=Tests\\e2e\\AdminUserSeeder', '--force']);
    run(['db:seed', '--class=Tests\\e2e\\OfflineMapLinkSeeder', '--force']);
    run(['db:seed', '--class=Tests\\e2e\\CustomDomainSeeder', '--force']);
}
