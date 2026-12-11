<?php

namespace App\Support;

/**
 * Tra IPv4 của một tên miền (đi theo cả CNAME). Tách riêng để test thay bằng bản giả.
 */
class DnsResolver
{
    /**
     * @return list<string>
     */
    public function ipv4(string $host): array
    {
        // Dấu chấm cuối: tra đúng tên miền đầy đủ, không ghép thêm hậu tố tìm kiếm của máy.
        $ips = @gethostbynamel(rtrim($host, '.').'.');

        return $ips === false ? [] : array_values(array_unique($ips));
    }
}
