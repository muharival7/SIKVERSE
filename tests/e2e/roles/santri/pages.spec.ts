import { test, expect } from '@playwright/test';

const santriPages = [
    '/dashboard/santri',
    '/absensi-saya',
    '/nilai-saya',
    '/sertifikat-saya',
    '/profile',
];

test.describe('Santri', () => {
    for (const path of santriPages) {
        test(`halaman ${path} terbuka`, async ({ page }) => {
            const response = await page.goto(path);

            expect(response?.status()).toBe(200);
            await expect(page.locator('body')).toBeVisible();
        });
    }

    test('tidak dapat membuka halaman khusus staf', async ({ page }) => {
        for (const path of ['/santris', '/users', '/rekap-kehadiran-sik', '/dashboard/admin']) {
            const response = await page.goto(path);

            expect(response?.status()).toBe(403);
        }
    });
});
