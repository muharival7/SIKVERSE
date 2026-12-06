import { test, expect } from '@playwright/test';

const adminPages = [
    '/dashboard/admin',
    '/santris',
    '/users',
    '/periode-sik',
    '/kelompok',
    '/kegiatan',
    '/pertemuan',
    '/anggota-periode-sik',
    '/kelulusan-sik',
    '/sertifikat-sik',
    '/rekap-absensi-dosen',
    '/rekap-kehadiran-sik',
    '/absensi-sik',
    '/rabu-mengaji',
    '/profile',
];

test.describe('Admin SIK', () => {
    for (const path of adminPages) {
        test(`halaman ${path} terbuka`, async ({ page }) => {
            const response = await page.goto(path);

            expect(response?.status()).toBe(200);
            await expect(page.locator('body')).toBeVisible();
        });
    }

    test('tidak dapat membuka dashboard role lain', async ({ page }) => {
        for (const path of ['/dashboard/santri', '/dashboard/infrastruktur-sik', '/dashboard/ka-lab-mutu']) {
            const response = await page.goto(path);

            expect(response?.status()).toBe(403);
        }
    });

    test('halaman tidak dikenal mengembalikan 404', async ({ page }) => {
        const response = await page.goto('/halaman-tidak-ada-e2e');

        expect(response?.status()).toBe(404);
    });

    test('data yang tidak ada mengembalikan 404', async ({ page }) => {
        const response = await page.goto('/santris/999999');

        expect(response?.status()).toBe(404);
    });

    test('tidak ada halaman yang mengembalikan 500', async ({ page }) => {
        for (const path of adminPages) {
            const response = await page.goto(path);

            expect(response?.status(), `status ${path}`).toBeLessThan(500);
        }
    });
});
