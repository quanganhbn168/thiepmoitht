import { test, expect } from '@playwright/test';
import path from 'node:path';

const ADMIN_EMAIL = 'quanganhadmin@thtmedia.com.vn'; // User::SUPER_ADMIN_EMAIL
const ADMIN_PASSWORD = 'e2e-password'; // Tests\e2e\AdminUserSeeder::PASSWORD
const TITLE = 'Kỷ niệm 15 năm thành lập Toàn Nam Jsc';
const SHOT_DIR = process.env.E2E_SHOT_DIR || '';

test.use({ actionTimeout: 10_000 });
test.skip(({ isMobile }) => isMobile, 'Tự đổi cỡ màn hình trong bài test');

async function snap(page, name) {
    if (SHOT_DIR) {
        await page.screenshot({ path: path.join(SHOT_DIR, `${name}.png`), fullPage: true });
    }
}

test('admin cấp tài khoản, khách đăng nhập, nhập danh sách và copy lời mời', async ({ page, browser, baseURL }) => {
    await page.goto('/admin/login');
    await page.locator('input[type="email"]').fill(ADMIN_EMAIL);
    await page.locator('input[type="password"]').fill(ADMIN_PASSWORD);
    await page.locator('button[type="submit"]').click();
    await page.waitForURL(/\/admin(?!\/login)/);

    await page.goto('/admin/gatherings');
    await page.locator('tr', { hasText: TITLE }).locator('a[href$="/edit"]').first().click();
    await page.waitForURL(/\/admin\/gatherings\/\d+\/edit/);
    await page.getByRole('button', { name: 'Cấp tài khoản khách' }).click();
    const modal = page.locator('.fi-modal-window', { hasText: 'Cấp tài khoản cho khách xem thiệp này' });
    await modal.getByLabel('Tên khách hàng').fill('Khách E2E');
    await modal.getByLabel('Email đăng nhập').fill('khach-e2e@example.com');
    const password = await modal.getByLabel('Mật khẩu').inputValue();
    expect(password).toHaveLength(10);
    await modal.getByRole('button', { name: 'Tạo tài khoản' }).click();
    const notice = page.locator('.fi-no-notification', { hasText: 'Đã tạo tài khoản' });
    await expect(notice).toContainText(`Trang quản lý: ${baseURL}/tai-khoan/login`);
    await expect(notice).toContainText(`Mật khẩu: ${password}`);
    await snap(page, 'admin-account');

    // Khách dùng trình duyệt riêng, không chung phiên với admin.
    const context = await browser.newContext({
        baseURL,
        viewport: { width: 1440, height: 900 },
        permissions: ['clipboard-read', 'clipboard-write'],
    });
    const customer = await context.newPage();
    await customer.goto('/tai-khoan/login');
    await customer.getByLabel('Số điện thoại hoặc email').fill('khach-e2e@example.com');
    await customer.locator('input[type="password"]').fill(password);
    await customer.locator('button[type="submit"]').click();
    await customer.waitForURL(/\/tai-khoan(?!\/login)/);
    await expect(customer.getByText(TITLE)).toBeVisible();
    await snap(customer, 'customer-dashboard');

    await customer.getByRole('link', { name: 'Khách mời', exact: true }).click();
    await customer.waitForURL(/\/khach-moi$/);
    await customer.getByRole('button', { name: 'Nhập danh sách nhanh' }).click();
    await customer.getByLabel('Danh sách khách mời').fill("Nguyễn Văn An\nTrần O'Neil \"Bình\"");
    await customer.getByRole('button', { name: 'Tạo danh sách khách mời' }).click();

    const row = customer.locator('tr', { hasText: "Trần O'Neil" });
    await row.getByRole('button', { name: 'Copy lời mời' }).click();
    await expect(customer.locator('.fi-no-notification', { hasText: 'Đã chép lời mời' })).toBeVisible();
    // Windows trả clipboard với xuống dòng \r\n.
    const copied = (await customer.evaluate(() => navigator.clipboard.readText())).replaceAll('\r\n', '\n');
    expect(copied).toBe(
        `Kính gửi Trần O'Neil "Bình",\nTrân trọng kính mời tham dự: ${TITLE}.\nThiệp mời riêng: ${baseURL}/toan-nam-15-nam/tran-oneil-binh`,
    );

    await customer.reload();
    await expect(customer.locator('[data-guest-stats]')).toContainText(/Đã mời\s*2/);
    await snap(customer, 'customer-guests');

    // Điện thoại: phiên riêng (cùng đăng nhập); nút copy phải nằm trong màn hình, không phải kéo ngang bảng.
    const mobileContext = await browser.newContext({
        baseURL,
        viewport: { width: 390, height: 844 },
        isMobile: true,
        hasTouch: true,
        storageState: { cookies: await context.cookies(), origins: [] },
    });
    const mobile = await mobileContext.newPage();
    await mobile.goto(customer.url());
    const mobileCopy = mobile.locator('tr', { hasText: "Trần O'Neil" }).getByRole('button', { name: 'Copy lời mời' });
    await expect(mobileCopy).toBeVisible();
    // Menu phải đóng sẵn ngay lần vào đầu tiên, nếu không nó che kín trang.
    await expect(mobile.locator('.fi-sidebar-close-overlay')).toBeHidden();
    await expect(mobile.locator('.fi-sidebar')).not.toBeInViewport();
    await snap(mobile, 'customer-guests-mobile');
    await mobileCopy.scrollIntoViewIfNeeded();
    const box = await mobileCopy.boundingBox();
    expect(await mobile.locator('.fi-ta-content').evaluate((el) => el.scrollLeft)).toBe(0);
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(390);
    await mobileContext.close();

    const [download] = await Promise.all([
        customer.waitForEvent('download'),
        customer.getByRole('button', { name: 'Xuất Excel' }).click(),
    ]);
    expect(download.suggestedFilename()).toBe('khach-moi-toan-nam-15-nam.xlsx');

    // Google Sheets: chép cả bảng rồi mở bảng tính mới (chặn mạng thật, chỉ kiểm đúng địa chỉ được mở).
    await context.route('https://docs.google.com/**', (route) => route.fulfill({ contentType: 'text/html', body: 'sheets' }));
    await customer.getByRole('button', { name: 'Google Sheets', exact: true }).click();
    const sheetsButton = customer.getByRole('button', { name: 'Copy 2 khách và mở Google Sheets' });
    await expect(sheetsButton).toBeVisible();
    await snap(customer, 'google-sheets-modal');
    const [sheetsTab] = await Promise.all([context.waitForEvent('page'), sheetsButton.click()]);
    await expect(sheetsTab).toHaveURL('https://docs.google.com/spreadsheets/create');
    await sheetsTab.close();
    await customer.bringToFront();
    const table = (await customer.evaluate(() => navigator.clipboard.readText())).replaceAll('\r\n', '\n').split('\n').map((line) => line.split('\t'));
    expect(table).toHaveLength(3);
    expect(table.map((cells) => cells.length)).toEqual([9, 9, 9]);
    expect(table[2][1]).toBe('Trần O\'Neil "Bình"');
    expect(table[2][4]).toBe(`${baseURL}/toan-nam-15-nam/tran-oneil-binh`);

    // Link vừa copy mở đúng thiệp của khách đó.
    await customer.goto(copied.split('Thiệp mời riêng: ')[1]);
    await expect(customer.locator('.invite__name')).toContainText("Trần O'Neil");
    await context.close();
});
