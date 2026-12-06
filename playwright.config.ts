import { defineConfig, devices } from '@playwright/test';
import { join } from 'node:path';
import './tests/e2e/support/env';

const baseURL = process.env.E2E_BASE_URL ?? 'http://127.0.0.1:8001';
const authFile = (role: string) => join(process.cwd(), 'tests/e2e/.auth', `${role}.json`);

const roles = [
    { name: 'admin', passwordEnv: 'E2E_ADMIN_PASSWORD' },
    { name: 'instruktur', passwordEnv: 'E2E_INSTRUKTUR_PASSWORD' },
    { name: 'kalab', passwordEnv: 'E2E_KALAB_PASSWORD' },
    { name: 'santri', passwordEnv: 'E2E_SANTRI_PASSWORD' },
];

const roleProjects = roles
    .filter((role) => Boolean(process.env[role.passwordEnv]))
    .map((role) => ({
        name: role.name,
        testMatch: `roles/${role.name}/**/*.spec.ts`,
        dependencies: ['setup'],
        use: { storageState: authFile(role.name) },
    }));

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 30_000,
    expect: { timeout: 10_000 },
    reporter: [
        ['list'],
    ],
    use: {
        baseURL,
        channel: 'chrome',
        locale: 'id-ID',
        timezoneId: 'Asia/Jakarta',
        trace: 'off',
        screenshot: 'only-on-failure',
        video: 'off',
    },
    projects: [
        {
            name: 'setup',
            testMatch: /auth\.setup\.ts/,
        },
        {
            name: 'public',
            testMatch: 'public/**/*.spec.ts',
            use: { storageState: { cookies: [], origins: [] } },
        },
        ...roleProjects,
        {
            name: 'desktop-chrome',
            testMatch: 'smoke/**/*.spec.ts',
            use: { ...devices['Desktop Chrome'], channel: 'chrome' },
        },
    ],
    webServer: {
        command: 'php artisan serve --env=uat --host=127.0.0.1 --port=8001',
        url: baseURL + '/up',
        reuseExistingServer: !process.env.CI,
        timeout: 30_000,
        cwd: process.cwd(),
    },
});
