import { test, expect } from '@playwright/test';

const kalabPages = [
    '/dashboard/ka-lab-mutu',
    '/laporan-sik',
    '/profile',
];

test.describe('Ka-Lab Mutu', () => {
    for (const path of kalabPages) {
        test(`halaman ${path} terbuka`, async ({ page }) => {
            const response = await page.goto(path);

            expect(response?.status()).toBe(200);
            await expect(page.locator('body')).toBeVisible();
        });
    }

    test('tidak dapat membuka halaman khusus admin', async ({ page }) => {
        for (const path of ['/santris', '/users', '/dashboard/admin']) {
            const response = await page.goto(path);

            expect(response?.status()).toBe(403);
        }
    });

    test('halaman tidak dikenal mengembalikan 404', async ({ page }) => {
        const response = await page.goto('/halaman-tidak-ada-e2e');

        expect(response?.status()).toBe(404);
    });

    test('tidak ada halaman yang mengembalikan 500', async ({ page }) => {
        for (const path of kalabPages) {
            const response = await page.goto(path);

            expect(response?.status(), `status ${path}`).toBeLessThan(500);
        }
    });
});
