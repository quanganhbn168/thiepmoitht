import { test, expect } from '@playwright/test';
import path from 'node:path';

const SLUG = 'toan-nam-15-nam';
// Mã nhúng Google Maps khách gửi (ToanNamAnniversarySeeder::MAP_EMBED_URL).
const MAP_EMBED_URL = 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3719.9871127786605!2d106.0662127!3d21.192670900000003!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31350d0062ca7ead%3A0xa4d3d5406340363c!2zTmjDoCBow6BuZyBEb2xwaGluIC0gVHJ1bmcgdMOibSBU4buVIGNo4bupYyBz4buxIGtp4buHbiAmIFRp4buHYyBjxrDhu5tpIERvbHBoaW4gUGFsYWNl!5e0!3m2!1svi!2s!4v1797005807117!5m2!1svi!2s';
const SHOT_DIR = process.env.E2E_SHOT_DIR || '';

async function snap(page, testInfo, name, options = {}) {
    const file = SHOT_DIR
        ? path.join(SHOT_DIR, `${testInfo.project.name}-${name}.png`)
        : testInfo.outputPath(`${name}.png`);
    await page.screenshot({ path: file, ...options });
}

function centerOf(box) {
    return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
}

async function scrollThroughPage(page) {
    const height = await page.evaluate(() => document.documentElement.scrollHeight);
    for (let y = 0; y <= height; y += 300) {
        await page.mouse.wheel(0, 300);
        await page.waitForTimeout(120);
    }
    await page.waitForTimeout(1200);
}

test('màn mở thiệp: khối 15 năm ở giữa, bấm mở thì bay lên đúng vị trí trong hero', async ({ page, baseURL }, testInfo) => {
    // Tự host toàn bộ: ghi lại mọi request ra ngoài server của mình. Riêng khung bản đồ Google
    // là nội dung nhúng có chủ đích: ghi riêng, và mọi thứ bên trong khung đó là của Google.
    const ownOrigin = new URL(baseURL).origin;
    const externalRequests = [];
    const mapRequests = [];
    page.on('request', (request) => {
        const url = request.url();
        if (url.startsWith('data:') || new URL(url).origin === ownOrigin) {
            return;
        }
        if (url === MAP_EMBED_URL) {
            mapRequests.push(url);
        } else if (request.frame() === page.mainFrame()) {
            externalRequests.push(url);
        }
    });

    await page.goto(`/${SLUG}`);

    expect(await page.evaluate(() => typeof window.gsap)).toBe('object');

    const intro = page.locator('#intro');
    const introEmblem = page.locator('#introEmblem');
    const openButton = page.locator('#openInvite');
    await expect(intro).toBeVisible();
    await expect(openButton).toBeVisible();
    await page.waitForTimeout(3200); // đợi chuỗi xuất hiện + đếm năm chạy xong
    await expect(page.locator('[data-year-counter]')).toHaveText('2027');

    // Chữ "Thư mời" viết tay: hiệu ứng xong không còn clip-path cắt nét chữ.
    expect(await page.locator('.intro__script').evaluate((el) => getComputedStyle(el).clipPath)).toBe('none');

    // Topbar chạy chữ: dải chữ phải dịch chuyển theo thời gian.
    const track = page.locator('.topbar__track');
    const x1 = (await track.boundingBox()).x;
    await page.waitForTimeout(600);
    expect((await track.boundingBox()).x).toBeLessThan(x1);

    const viewport = page.viewportSize();
    const introCenter = centerOf(await introEmblem.boundingBox());
    expect(Math.abs(introCenter.x - viewport.width / 2)).toBeLessThan(viewport.width * 0.2);
    await snap(page, testInfo, '01-intro');

    // Vị trí đích: khối 15 trong hero (đang ẩn chờ khối bay tới).
    const heroEmblem = page.locator('#heroEmblem');
    const target = centerOf(await heroEmblem.boundingBox());

    await openButton.click();
    await page.waitForTimeout(700);
    await snap(page, testInfo, '02-opening');

    await expect(intro).toHaveCount(0, { timeout: 5000 });
    await expect(page.locator('html')).not.toHaveClass(/has-intro/);
    await expect(heroEmblem).toBeVisible();
    expect(Number(await heroEmblem.evaluate((el) => getComputedStyle(el.parentElement).opacity))).toBe(1);

    // Khối 15 (giờ là của hero) phải nằm gần đúng điểm đích đã đo trước khi bấm.
    const landed = centerOf(await heroEmblem.boundingBox());
    expect(Math.abs(landed.x - target.x)).toBeLessThan(12);
    expect(Math.abs(landed.y - target.y)).toBeLessThan(24);

    await page.waitForTimeout(800);
    await snap(page, testInfo, '03-hero');

    // Cuộn hết trang: mọi khối phải hiện ra, đường timeline phải chạy.
    await scrollThroughPage(page);
    const hiddenReveals = await page.locator('.reveal').evaluateAll((nodes) => nodes.filter((n) => Number(getComputedStyle(n).opacity) < 0.99).length);
    expect(hiddenReveals).toBe(0);
    await expect(page.locator('.tl__item.is-on')).toHaveCount(6);

    const days = Number(await page.locator('[data-unit="days"]').textContent());
    expect(days).toBeGreaterThan(0);

    // Mở trang + cuộn hết: trang không tự gọi ra server ngoài (font, GSAP, ảnh, QR đều tự host).
    expect(externalRequests).toEqual([]);

    // Bản đồ hiện sẵn, không cần bấm: cuộn tới là trình duyệt tải đúng mã nhúng khách gửi
    // (thẻ "Nhà hàng Dolphin" của Google, không phải tìm theo chữ địa chỉ).
    const map = page.locator('.map iframe[data-map]');
    await expect(map).toBeVisible();
    await expect(map).toHaveAttribute('src', MAP_EMBED_URL);
    expect(mapRequests).toEqual([MAP_EMBED_URL]);
    expect((await map.boundingBox()).height).toBeGreaterThan(200);

    await page.evaluate(() => window.scrollTo(0, 0));
    await page.waitForTimeout(600);
    await snap(page, testInfo, '04-full', { fullPage: true });
});

test('xác nhận tham dự ở link chung chuyển sang link riêng, link riêng gọi đúng tên khách', async ({ page }, testInfo) => {
    const guestName = `Khách thử ${testInfo.project.name}`;

    await page.goto(`/${SLUG}`);
    await page.locator('#openInvite').click();
    await expect(page.locator('#intro')).toHaveCount(0, { timeout: 6000 });

    const form = page.locator('[data-rsvp-form]');
    await form.scrollIntoViewIfNeeded();
    await expect(form.locator('input[name="phone"]')).toHaveCount(0);
    await expect(form.getByLabel('Tôi sẽ tham dự')).toBeChecked(); // mặc định có đi
    await form.locator('input[name="name"]').fill(guestName);
    await form.locator('input[name="organization"]').fill('Công ty Thử Nghiệm');
    await form.locator('select[name="guest_count"]').selectOption('2');
    await form.locator('textarea[name="note"]').fill('Chúc mừng 15 năm Toàn Nam!');

    // Chọn "không tham dự" thì ẩn ô số người; chọn lại thì hiện.
    await form.getByLabel('Rất tiếc, tôi không thể tham dự').check();
    await expect(form.locator('[data-guest-count]')).toBeHidden();
    await form.getByLabel('Tôi sẽ tham dự').check();
    await expect(form.locator('[data-guest-count]')).toBeVisible();

    await form.getByRole('button', { name: 'Xác nhận tham dự' }).click();

    await expect(page).toHaveURL(new RegExp(`:\\d+/${SLUG}/khach-thu-`)); // link riêng không có /hoi-ngo/
    await expect(page.locator('#intro')).toBeHidden(); // vừa gửi xong: bỏ màn mở thiệp
    const thanks = page.locator('#xac-nhan .alert--ok');
    await expect(thanks).toBeVisible();
    await expect(thanks).toContainText('Toàn Nam Group rất hân hạnh được đón tiếp Quý vị vào 15:30 ngày 09.01.2027 tại Nhà hàng Dolphin.');
    await expect(thanks).toBeInViewport();
    await expect(page.locator('select[name="guest_count"]')).toHaveValue('2');
    await snap(page, testInfo, '05-rsvp-done');

    // Mở lại link riêng: màn mở thiệp gọi đúng tên, thư mời thay "Quý Đối tác..." bằng tên khách.
    await page.goto(page.url());
    await expect(page.locator('.intro__guest strong')).toHaveText(guestName);
    await page.waitForTimeout(3200);
    await snap(page, testInfo, '06-personal-intro');
    await page.locator('#openInvite').click();
    await expect(page.locator('#intro')).toHaveCount(0, { timeout: 6000 });
    await expect(page.locator('.invite__name')).toHaveText(guestName);
    await expect(page.locator('[data-guest-name]')).toHaveValue(guestName); // form tự điền tên khách
    await expect(page.locator('.invite__org')).toHaveText('Công ty Thử Nghiệm');
    await expect(page.locator('.invite__audience')).toHaveCount(0);
});
