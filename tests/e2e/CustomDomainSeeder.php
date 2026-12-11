<?php

namespace Tests\e2e;

use App\Models\Gathering;
use Database\Seeders\ToanNamAnniversarySeeder;
use Illuminate\Database\Seeder;

/**
 * Chỉ dùng cho E2E: gắn tên miền giả (E2E_CUSTOM_HOST) vào thiệp Toàn Nam.
 * Để chưa kiểm tra DNS, nên link chia sẻ trên tên miền hệ thống vẫn như cũ.
 */
class CustomDomainSeeder extends Seeder
{
    public function run(): void
    {
        $host = (string) env('E2E_CUSTOM_HOST');

        if ($host === '') {
            throw new \RuntimeException('Thiếu E2E_CUSTOM_HOST.');
        }

        Gathering::query()
            ->where('slug', ToanNamAnniversarySeeder::SLUG)
            ->sole()
            ->customDomain()
            ->updateOrCreate([], ['host' => $host]);
    }
}
