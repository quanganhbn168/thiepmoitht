import { test, expect } from '@playwright/test';
import { E2E_CUSTOM_HOST, E2E_PORT, E2E_UNKNOWN_HOST } from './e2e-env.js';

const DOMAIN = `http://${E2E_CUSTOM_HOST}:${E2E_PORT}`;

// Hai tên miền giả đều trỏ về server test ngay trong trình duyệt, như khi khách đã trỏ DNS về máy chủ.
test.use({
    launchOptions: {
        args: [`--host-resolver-rules=MAP ${E2E_CUSTOM_HOST} 127.0.0.1, MAP ${E2E_UNKNOWN_HOST} 127.0.0.1`],
    },
});

test('tên miền riêng mở thiệp ở trang chủ, gửi xác nhận xong ở lại tên miền đó với link ngắn', async ({ page }, testInfo) => {
    const guestName = `Khách tên miền ${testInfo.project.name}`;

    const home = await page.goto(`${DOMAIN}/`);
    expect(home.status()).toBe(200);
    await expect(page.locator('#openInvite')).toBeVisible();
    await page.locator('#openInvite').click();
    await expect(page.locator('#intro')).toHaveCount(0, { timeout: 6000 });

    const form = page.locator('[data-rsvp-form]');
    await expect(form).toHaveAttribute('action', `${DOMAIN}/xac-nhan`);
    await form.scrollIntoViewIfNeeded(); // các khối chỉ hiện khi cuộn tới

    // Gửi thiếu tên: trình duyệt chặn, nên bỏ chặn để server tự báo lỗi và đưa về đúng trang.
    // Bỏ cả header Referer (trình duyệt chặn theo dõi, trình duyệt trong app): khi đó server phải
    // tự nhớ trang trước, và trang đó vẫn phải là link ngắn trên tên miền riêng.
    await form.evaluate((element) => {
        element.setAttribute('novalidate', '');
        const noReferrer = document.createElement('meta');
        noReferrer.name = 'referrer';
        noReferrer.content = 'no-referrer';
        document.head.append(noReferrer);
    });
    const submit = page.waitForRequest((request) => request.method() === 'POST');
    await form.getByRole('button', { name: 'Xác nhận tham dự' }).click();
    expect((await submit).headers().referer).toBeUndefined();
    await expect(page).toHaveURL(`${DOMAIN}/`);
    await expect(page.locator('#xac-nhan .alert--err li')).toHaveCount(1);
    await expect(page.locator('#intro')).toBeHidden(); // có lỗi thì bỏ màn mở thiệp, vào thẳng form

    await form.scrollIntoViewIfNeeded();
    await form.locator('input[name="name"]').fill(guestName);
    await form.getByRole('button', { name: 'Xác nhận tham dự' }).click();

    // Link riêng dạng ngắn: tên-miền/mã-khách, không có /hoi-ngo/.
    await expect(page).toHaveURL(new RegExp(`^${DOMAIN.replace(/\./g, '\\.')}/khach-ten-mien-`));
    await expect(page.locator('#xac-nhan .alert--ok')).toBeVisible();

    await page.goto(page.url());
    await expect(page.locator('.intro__guest strong')).toHaveText(guestName);
});

test('tên miền riêng không mở được trang quản trị hay tên miền lạ', async ({ page }) => {
    for (const path of ['/admin', '/admin/login', '/login', '/hoi-ngo/thiep-khac']) {
        const response = await page.goto(`${DOMAIN}${path}`);
        expect(response.status(), path).toBe(404);
    }

    const unknown = await page.goto(`http://${E2E_UNKNOWN_HOST}:${E2E_PORT}/`);
    expect(unknown.status()).toBe(404);

    // Ảnh, font, JS tĩnh vẫn tải được trên tên miền riêng.
    const asset = await page.goto(`${DOMAIN}/js/anniversary-invitation.js`);
    expect(asset.status()).toBe(200);
});
