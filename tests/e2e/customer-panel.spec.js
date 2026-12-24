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

    // Đã được giao thiệp: bấm tạo thêm thì ở lại trang chủ và thấy lời báo giới hạn, không thấy kho mẫu.
    for (const name of ['Thiệp sự kiện', 'Thiệp cưới']) {
        await customer.getByRole('link', { name, exact: true }).click();
        const limit = customer.locator('.fi-no-notification', { hasText: 'đã tới giới hạn tạo thiệp' });
        await expect(limit).toBeVisible();
        await expect(customer).toHaveURL(/\/customer-dashboard$/);
        await expect(limit.getByRole('link', { name: 'Nhắn Zalo' })).toHaveAttribute('href', 'https://zalo.me/0375433678');
        await snap(customer, 'customer-limit');
        await customer.reload();
        await expect(limit).toBeHidden();
    }

    // Chuyển trang kiểu SPA: không tải lại cả trang nên biến đặt trên window vẫn còn.
    await customer.evaluate(() => { window.spaMarker = true; });
    await customer.getByRole('link', { name: 'Gửi thiệp cho khách' }).click();
    await customer.waitForURL(/\/khach-moi$/);
    await expect(customer.getByRole('button', { name: 'Thêm khách', exact: true })).toBeVisible();
    expect(await customer.evaluate(() => window.spaMarker)).toBe(true);
    // Các bài test khác dùng chung CSDL có thể đã thêm khách, nên đếm phần tăng thêm.
    const invited = async () => Number((await customer.locator('[data-guest-stats]').innerText()).match(/Đã gửi thiệp\s*\d+\/(\d+)/)[1]);
    const total = (await invited()) + 2;
    await customer.getByRole('button', { name: 'Thêm khách', exact: true }).click();
    await customer.getByLabel('Danh sách khách mời').fill("Nguyễn Văn An\nTrần O'Neil \"Bình\"");
    await customer.getByRole('button', { name: 'Thêm vào danh sách' }).click();

    const more = async (name) => {
        await customer.locator('.fi-ta-header').getByRole('button', { name: 'Việc khác' }).click();
        await customer.locator('.fi-ta-header').getByRole('button', { name, exact: true }).click();
    };
    const row = customer.locator('.fi-ta-record', { hasText: "Trần O'Neil" });
    await row.getByRole('button', { name: 'Copy lời mời' }).click();
    await expect(customer.locator('.fi-no-notification', { hasText: 'Đã chép lời mời' })).toBeVisible();
    // Copy xong: khách chuyển sang "Đã gửi" và ô đếm tự cập nhật, không cần tải lại trang (nhanh hơn nhịp tự làm mới 30 giây).
    await expect(row.getByText('Đã gửi', { exact: true })).toBeVisible();
    await expect(customer.locator('[data-guest-stats]')).toContainText(new RegExp(`Đã gửi thiệp\\s*1/${total}\\s`), { timeout: 4000 });
    await expect(customer.locator('.fi-tabs-item', { hasText: 'Đã gửi' })).toContainText(/Đã gửi\s*1\s*$/);
    await expect(customer.locator('.fi-ta-record', { hasText: 'Nguyễn Văn An' }).getByText('Chưa gửi', { exact: true })).toBeVisible();
    // Windows trả clipboard với xuống dòng \r\n.
    const copied = (await customer.evaluate(() => navigator.clipboard.readText())).replaceAll('\r\n', '\n');
    const guestUrl = copied.split('Thiệp mời riêng: ')[1];
    expect(copied).toBe(
        `Kính gửi Trần O'Neil "Bình",\nTrân trọng kính mời tham dự: ${TITLE}.\nThiệp mời riêng: ${guestUrl}`,
    );
    // Link giữ tên khách và có đuôi ngẫu nhiên 6 ký tự.
    expect(guestUrl.startsWith(`${baseURL}/toan-nam-15-nam/tran-oneil-binh-`)).toBe(true);
    expect(guestUrl.split('tran-oneil-binh-')[1]).toMatch(/^[2-9a-hjkmnp-z]{6}$/);

    await customer.reload();
    expect(await invited()).toBe(total);

    // Nhóm khách: tạo nhóm, tích khách rồi chuyển nhóm, lọc theo nhóm.
    await more('Quản lý nhóm');
    const groupsModal = customer.locator('.fi-modal-window', { hasText: 'Nhóm khách' });
    await groupsModal.getByRole('button', { name: 'Thêm nhóm' }).click();
    await groupsModal.getByLabel('Tên nhóm').fill('BNI');
    await snap(customer, 'groups-modal');
    await groupsModal.getByRole('button', { name: 'Lưu nhóm' }).click();
    await expect(customer.locator('.fi-no-notification', { hasText: 'Đã lưu nhóm khách' })).toBeVisible();
    await row.getByRole('checkbox').check();
    await customer.getByRole('button', { name: 'Chuyển nhóm' }).click();
    const moveModal = customer.locator('.fi-modal-window', { hasText: 'Để trống là bỏ khách khỏi nhóm' });
    await moveModal.getByLabel('Nhóm khách').selectOption({ label: 'BNI' });
    await moveModal.getByRole('button', { name: 'Chuyển', exact: true }).click();
    await expect(row.getByText('BNI', { exact: true })).toBeVisible();
    await customer.getByRole('button', { name: 'Lọc nhóm' }).click();
    await customer.locator('.fi-ta-filters').getByLabel('Nhóm khách').selectOption({ label: 'BNI (1)' });
    await expect(customer.locator('.fi-ta-record', { hasText: 'Nguyễn Văn An' })).toBeHidden();
    await expect(row).toBeVisible();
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
    const mobileCopy = mobile.locator('.fi-ta-record', { hasText: "Trần O'Neil" }).getByRole('button', { name: 'Copy lời mời' });
    await expect(mobileCopy).toBeVisible();
    // Vào trang là thấy ngay khách đầu tiên, không phải cuộn qua thống kê và hướng dẫn.
    await expect(mobile.locator('.fi-ta-record').first()).toBeInViewport();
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

    // Màn hình thấp: bảng chưa hiện ra mà đã bấm lọc thì bảng vẫn phải chạy, không lỗi JS.
    const low = await context.newPage();
    const lowErrors = [];
    low.on('pageerror', (error) => lowErrors.push(error.message));
    await low.setViewportSize({ width: 1440, height: 110 });
    await low.goto(customer.url().split('?')[0]);
    const unsentTab = low.locator('.fi-tabs-item', { hasText: 'Chưa gửi' });
    await low.waitForLoadState('networkidle');
    await unsentTab.dispatchEvent('click');
    await expect(low.locator('.fi-ta-record', { hasText: "Trần O'Neil" })).toHaveCount(0);
    await low.setViewportSize({ width: 1440, height: 900 });
    await low.locator('.fi-ta-record').first().getByRole('checkbox').check();
    await expect(low.getByRole('button', { name: 'Chuyển nhóm' })).toBeVisible();
    expect(lowErrors).toEqual([]);
    await low.close();

    const [download] = await Promise.all([
        customer.waitForEvent('download'),
        more('Xuất Excel'),
    ]);
    expect(download.suggestedFilename()).toBe('khach-moi-toan-nam-15-nam.xlsx');

    // Google Sheets: chép cả bảng rồi mở bảng tính mới (chặn mạng thật, chỉ kiểm đúng địa chỉ được mở).
    await context.route('https://docs.google.com/**', (route) => route.fulfill({ contentType: 'text/html', body: 'sheets' }));
    await more('Google Sheets');
    const sheetsButton = customer.getByRole('button', { name: `Copy ${total} khách và mở Google Sheets` });
    await expect(sheetsButton).toBeVisible();
    await snap(customer, 'google-sheets-modal');
    const [sheetsTab] = await Promise.all([context.waitForEvent('page'), sheetsButton.click()]);
    await expect(sheetsTab).toHaveURL('https://docs.google.com/spreadsheets/create');
    await sheetsTab.close();
    await customer.bringToFront();
    const table = (await customer.evaluate(() => navigator.clipboard.readText())).replaceAll('\r\n', '\n').split('\n').map((line) => line.split('\t'));
    expect(table).toHaveLength(total + 1);
    expect(table.every((cells) => cells.length === 11)).toBe(true);
    expect(table.at(-1).slice(1, 3)).toEqual(['Trần O\'Neil "Bình"', 'BNI']);
    expect(table.at(-1)[5]).toBe(guestUrl);

    // Link vừa copy mở đúng thiệp của khách đó.
    await customer.goto(guestUrl);
    await expect(customer.locator('.invite__name')).toContainText("Trần O'Neil");
    await context.close();
});
