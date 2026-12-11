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
                'map_url' => 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($venueName.', '.$venueAddress),
                'contact_name' => 'Mr. Nguyễn Đình Kỳ',
                'contact_phone' => '0987 654 321',
                'event_date' => Carbon::parse('2027-01-09'),
                'event_time' => Carbon::parse('2027-01-09 15:30:00'),
                'status' => 'published',
                'is_active' => true,
                'can_share' => true,
                'content' => [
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
