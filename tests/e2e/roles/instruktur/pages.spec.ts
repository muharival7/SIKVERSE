import { test, expect } from '@playwright/test';

const instrukturPages = [
    '/dashboard/infrastruktur-sik',
    '/kelompok-saya',
    '/anggota-saya',
    '/absensi-sik',
    '/nilai',
    '/rekap-kehadiran-sik',
    '/rabu-mengaji',
    '/profile',
];

test.describe('Instruktur SIK', () => {
    for (const path of instrukturPages) {
        test(`halaman ${path} terbuka`, async ({ page }) => {
            const response = await page.goto(path);

            expect(response?.status()).toBe(200);
            await expect(page.locator('body')).toBeVisible();
        });
    }

    test('tidak dapat membuka halaman khusus admin', async ({ page }) => {
        for (const path of ['/santris', '/users', '/periode-sik', '/dashboard/admin']) {
            const response = await page.goto(path);

            expect(response?.status()).toBe(403);
        }
    });

    test('halaman tidak dikenal mengembalikan 404', async ({ page }) => {
        const response = await page.goto('/halaman-tidak-ada-e2e');

        expect(response?.status()).toBe(404);
    });

    test('data yang tidak ada mengembalikan 404', async ({ page }) => {
        const response = await page.goto('/absensi-sik/999999/detail');

        expect(response?.status()).toBe(404);
    });

    test('tidak ada halaman yang mengembalikan 500', async ({ page }) => {
        for (const path of instrukturPages) {
            const response = await page.goto(path);

            expect(response?.status(), `status ${path}`).toBeLessThan(500);
        }
    });
});
