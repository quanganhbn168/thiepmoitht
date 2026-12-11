<?php

namespace Tests\e2e;

use App\Models\Gathering;
use Database\Seeders\ToanNamAnniversarySeeder;
use Illuminate\Database\Seeder;

/**
 * Chỉ dùng cho E2E: thay link bản đồ rút gọn bằng link đầy đủ mà nó chuyển tới,
 * để server chạy test không phải gọi ra Google. Việc mở link rút gọn có test PHPUnit riêng.
 */
class OfflineMapLinkSeeder extends Seeder
{
    public const FULL_MAP_LINK = 'https://www.google.com/maps/place/Nh%C3%A0+h%C3%A0ng+Dolphin/@21.1926709,106.0636378,17z/data=!3m1!4b1!4m6!3m5!1s0x31350d0062ca7ead:0xa4d3d5406340363c!8m2!3d21.1926709!4d106.0662127';

    public function run(): void
    {
        Gathering::query()
            ->where('slug', ToanNamAnniversarySeeder::SLUG)
            ->update(['map_url' => self::FULL_MAP_LINK]);
    }
}
