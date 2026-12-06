import { test, expect } from '@playwright/test';

test.describe('Akses publik', () => {
    test('beranda dapat dibuka tanpa login', async ({ page }) => {
        const response = await page.goto('/');

        expect(response?.status()).toBe(200);
        await expect(page.locator('body')).toBeVisible();
    });

    test('halaman login menampilkan form masuk', async ({ page }) => {
        const response = await page.goto('/login');

        expect(response?.status()).toBe(200);
        await expect(page.locator('#login')).toBeVisible();
        await expect(page.locator('#password')).toBeVisible();
        await expect(page.getByRole('button', { name: 'MASUK' })).toBeVisible();
    });

    test('halaman internal mengalihkan tamu ke login', async ({ page }) => {
        for (const path of ['/dashboard', '/santris', '/rekap-kehadiran-sik', '/laporan-sik']) {
            await page.goto(path);
            await expect(page).toHaveURL(/\/login$/);
        }
    });
});
