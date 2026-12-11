import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const SLUG = 'toan-nam-15-nam';
const ADMIN_EMAIL = 'quanganhadmin@thtmedia.com.vn'; // User::SUPER_ADMIN_EMAIL
const ADMIN_PASSWORD = 'e2e-password'; // Tests\e2e\AdminUserSeeder::PASSWORD
const SHOT_DIR = process.env.E2E_SHOT_DIR || '';

// Trang quản trị chỉ cần kiểm trên desktop.
test.skip(({ isMobile }) => isMobile, 'Trang quản trị kiểm trên desktop');

test('admin xem và tải mã QR của thiệp', async ({ page, baseURL }, testInfo) => {
    await page.goto('/admin/login');
    await page.locator('input[type="email"]').fill(ADMIN_EMAIL);
    await page.locator('input[type="password"]').fill(ADMIN_PASSWORD);
    await page.locator('button[type="submit"]').click();
    await page.waitForURL(/\/admin(?!\/login)/);

    // Danh sách thiệp: nút "Tải QR" trả về file PNG thật.
    await page.goto('/admin/gatherings');
    const row = page.locator('tr', { hasText: 'Kỷ niệm 15 năm thành lập Toàn Nam Group' });
    const [listDownload] = await Promise.all([
        page.waitForEvent('download'),
        row.getByRole('button', { name: 'Tải QR' }).click(),
    ]);
    expect(listDownload.suggestedFilename()).toBe(`qr-${SLUG}.png`);
    const pngFile = testInfo.outputPath('list-qr.png');
    await listDownload.saveAs(pngFile);
    expect(fs.readFileSync(pngFile).subarray(0, 8).toString('hex')).toBe('89504e470d0a1a0a');

    // Trang sửa thiệp: nút "Mã QR thiệp" mở cửa sổ có QR + đúng link, tải được SVG.
    await row.locator('a[href$="/edit"]').first().click();
    await page.waitForURL(/\/admin\/gatherings\/\d+\/edit/);
    await page.getByRole('button', { name: 'Mã QR thiệp' }).click();
    const modal = page.locator('.fi-modal-window', { hasText: 'Mã QR link thiệp chung' });
    await expect(modal).toBeVisible();
    await expect(modal.locator('[data-invitation-qr] svg')).toBeVisible();
    await expect(modal.getByText(`${new URL(baseURL).origin}/${SLUG}`, { exact: true })).toBeVisible();
    // Cửa sổ Filament có hiệu ứng phóng to khi mở: chờ xong hiệu ứng rồi mới đo khung QR.
    await expect.poll(async () => Math.round((await modal.locator('[data-invitation-qr]').boundingBox()).width)).toBe(240);
    if (SHOT_DIR) {
        await page.screenshot({ path: path.join(SHOT_DIR, 'admin-qr-modal.png') });
    }

    const [svgDownload] = await Promise.all([
        page.waitForEvent('download'),
        modal.getByRole('button', { name: 'Tải SVG (in ấn)' }).click(),
    ]);
    expect(svgDownload.suggestedFilename()).toBe(`qr-${SLUG}.svg`);
    const svgFile = testInfo.outputPath('edit-qr.svg');
    await svgDownload.saveAs(svgFile);
    expect(fs.readFileSync(svgFile, 'utf8')).toContain('<svg');
});
