<?php

namespace Database\Seeders;

use App\Models\Gathering;
use App\Models\Template;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Tạo (hoặc cập nhật) thiệp Lễ kỷ niệm 15 năm Toàn Nam theo đúng nội dung thiệp cứng khách đã chốt.
 *
 * php artisan db:seed --class=ToanNamAnniversarySeeder
 *
 * Chạy lại an toàn: chỉ ghi đè thông tin thiệp, không động tới danh sách khách mời.
 */
class ToanNamAnniversarySeeder extends Seeder
{
    public const SLUG = 'toan-nam-15-nam';

    public const VIEW_PATH = 'templates.gathering-toan-nam-15';

    public const MAP_EMBED_URL = 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3719.9871127786605!2d106.0662127!3d21.192670900000003!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31350d0062ca7ead%3A0xa4d3d5406340363c!2zTmjDoCBow6BuZyBEb2xwaGluIC0gVHJ1bmcgdMOibSBU4buVIGNo4bupYyBz4buxIGtp4buHbiAmIFRp4buHYyBjxrDhu5tpIERvbHBoaW4gUGFsYWNl!5e0!3m2!1svi!2s!4v1797005807117!5m2!1svi!2s';

    public function run(): void
    {
        $template = Template::query()->updateOrCreate(
            ['view_path' => self::VIEW_PATH],
            [
                'name' => 'Kỷ niệm 15 năm - Toàn Nam',
                'type' => 'gathering',
                'required_tier' => 'standard',
                'is_active' => true,
            ],
        );

        $venueName = 'Nhà hàng Dolphin';
        $venueAddress = '119A Âu Cơ, P. Kinh Bắc, Bắc Ninh';

        Gathering::query()->updateOrCreate(
            ['slug' => self::SLUG],
            [
                'template_id' => $template->id,
                'title' => 'Kỷ niệm 15 năm thành lập Toàn Nam Group',
                'host_name' => 'Công ty Cổ phần Cơ khí Xây dựng Toàn Nam',
                'venue_name' => $venueName,
                'venue_address' => $venueAddress,
                'map_url' => 'https://maps.app.goo.gl/6b8h8jagzy26rdVd9',
                'contact_name' => 'Mr. Nguyễn Đình Kỳ',
                'contact_phone' => '0987 654 321',
                'event_date' => Carbon::parse('2027-01-09'),
                'event_time' => Carbon::parse('2027-01-09 15:30:00'),
                'status' => 'published',
                'is_active' => true,
                'can_share' => true,
                'content' => [
                    // Mã nhúng Google Maps (Chia sẻ → Nhúng bản đồ) do khách gửi: hiện cả thẻ tên nhà hàng.
                    'map_embed' => self::MAP_EMBED_URL,
                    'invitation_headline' => 'Khát vọng - Đổi mới - Vươn xa',
                    'introduction' => '<p>Nhân dịp kỷ niệm 15 năm thành lập, Công ty Cổ phần Cơ khí Xây dựng Toàn Nam trân trọng kính mời Quý vị tới tham dự chương trình, cùng nhìn lại chặng đường đã qua và chia vui cùng Toàn Nam Group.</p>',
                    'host_note' => 'Sự hiện diện của Quý Anh/Chị là niềm vinh hạnh đối với Toàn Nam',
                    'menu_note' => 'Quý khách vui lòng xác nhận trước ngày 05.01.2027 để Ban Tổ chức đón tiếp chu đáo.',
                    'dress_code' => null,
                    'schedule' => [
                        ['time' => '15:30 - 17:00', 'title' => 'Đón tiếp và trải nghiệm', 'description' => ''],
                        ['time' => '17:00 - 17:30', 'title' => 'Khai mạc và hành trình 15 năm', 'description' => ''],
                        ['time' => '17:30 - 18:00', 'title' => 'Tri ân và vinh danh', 'description' => ''],
                        ['time' => '18:00 - 18:15', 'title' => 'Công bố tầm nhìn tương lai', 'description' => ''],
                        ['time' => '18:15 - 21:00', 'title' => 'Gala Dinner và giao lưu', 'description' => ''],
                        ['time' => '21:00 - 21:30', 'title' => 'Bế mạc chương trình', 'description' => ''],
                    ],
                    'seo' => [
                        'title' => 'Thư mời Lễ kỷ niệm 15 năm thành lập Toàn Nam Group',
                        'description' => '15:30 thứ Bảy 09.01.2027 tại Nhà hàng Dolphin, 119A Âu Cơ, P. Kinh Bắc, Bắc Ninh. Khát vọng - Đổi mới - Vươn xa.',
                    ],
                ],
            ],
        );
    }
}
