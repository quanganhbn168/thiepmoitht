<?php

namespace App\Support;

use App\Models\CustomDomain;

/**
 * Kiểm tra tên miền của khách đã trỏ DNS về máy chủ thiệp chưa (CNAME hay bản ghi A đều được,
 * vì cùng phải ra đúng IP máy chủ), rồi lưu kết quả vào bản ghi.
 */
class CustomDomainVerifier
{
    public function __construct(private readonly DnsResolver $dns)
    {
    }

    public function verify(CustomDomain $domain): bool
    {
        $expected = $this->serverIps();
        $actual = $this->dns->ipv4($domain->host);
        $wrong = array_values(array_diff($actual, $expected));

        [$ok, $message] = match (true) {
            $expected === [] => [false, 'Chưa xác định được IP máy chủ: kiểm tra cấu hình CUSTOM_DOMAIN_TARGET / CUSTOM_DOMAIN_SERVER_IPS.'],
            $actual === [] => [false, 'Chưa tìm thấy bản ghi DNS của '.$domain->host.'. Tạo bản ghi rồi đợi vài phút đến vài giờ để DNS cập nhật.'],
            $wrong !== [] => [false, $domain->host.' đang trỏ về '.implode(', ', $actual).', cần trỏ về '.implode(', ', $expected).'. Nếu dùng Cloudflare, tắt đám mây cam (chỉ DNS).'],
            default => [true, 'Đã trỏ đúng về máy chủ ('.implode(', ', $actual).').'],
        };

        $domain->forceFill([
            'verified_at' => $ok ? ($domain->verified_at ?? now()) : null,
            'last_checked_at' => now(),
            'last_check_message' => $message,
        ])->save();

        return $ok;
    }

    /**
     * @return list<string>
     */
    public function serverIps(): array
    {
        $configured = config('custom_domains.server_ips', []);

        if ($configured !== []) {
            return array_values($configured);
        }

        $target = (string) config('custom_domains.target');

        return $target !== '' ? $this->dns->ipv4($target) : [];
    }
}
