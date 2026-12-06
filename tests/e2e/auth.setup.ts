import { test as setup, expect } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';

const authDir = join(process.cwd(), 'tests/e2e/.auth');
mkdirSync(authDir, { recursive: true });

const roles = [
    {
        name: 'admin',
        login: process.env.E2E_ADMIN_LOGIN ?? 'admin@sik.test',
        passwordEnv: 'E2E_ADMIN_PASSWORD',
        landing: '/dashboard/admin',
    },
    {
        name: 'instruktur',
        login: process.env.E2E_INSTRUKTUR_LOGIN ?? 'instruktur@sik.test',
        passwordEnv: 'E2E_INSTRUKTUR_PASSWORD',
        landing: '/dashboard/infrastruktur-sik',
    },
    {
        name: 'kalab',
        login: process.env.E2E_KALAB_LOGIN ?? 'kalab@sik.test',
        passwordEnv: 'E2E_KALAB_PASSWORD',
        landing: '/dashboard/ka-lab-mutu',
    },
    {
        name: 'santri',
        login: process.env.E2E_SANTRI_LOGIN ?? 'sik001@sik.test',
        passwordEnv: 'E2E_SANTRI_PASSWORD',
        landing: '/dashboard/santri',
    },
];

for (const role of roles) {
    setup(`login sebagai ${role.name}`, async ({ page }) => {
        const password = process.env[role.passwordEnv];

        setup.skip(!password, `Isi ${role.passwordEnv} di .env.e2e untuk mengaktifkan role ini.`);

        await page.goto('/login');
        await page.locator('#login').fill(role.login);
        await page.locator('#password').fill(password as string);
        await page.getByRole('button', { name: 'MASUK' }).click();

        await expect(page).toHaveURL(new RegExp(`${escapeRegExp(role.landing)}$`));
        await page.context().storageState({ path: join(authDir, `${role.name}.json`) });
    });
}

function escapeRegExp(value: string): string {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}
