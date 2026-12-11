<?php

$csv = static fn (?string $value): array => array_values(array_filter(array_map(
    static fn (string $item): string => strtolower(trim($item)),
    explode(',', (string) $value),
)));

$appHost = strtolower((string) parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST));

return [
    /*
     * Tên miền của chính hệ thống thiệp: request tới các tên miền này chạy như bình thường.
     * Mọi tên miền khác được coi là tên miền riêng của khách và chỉ mở đúng thiệp đã gắn.
     * Thêm tên miền phụ (vd www.) qua APP_HOSTS, cách nhau bằng dấu phẩy.
     */
    'app_hosts' => array_values(array_unique(array_filter([
        $appHost,
        'localhost',
        '127.0.0.1',
        ...$csv(env('APP_HOSTS')),
    ]))),

    /*
     * Khách tạo bản ghi CNAME trỏ về tên miền này (mặc định là tên miền của hệ thống).
     */
    'target' => strtolower((string) env('CUSTOM_DOMAIN_TARGET', $appHost)),

    /*
     * IP máy chủ dùng để kiểm tra DNS. Để trống thì lấy theo IP của tên miền đích ở trên.
     */
    'server_ips' => $csv(env('CUSTOM_DOMAIN_SERVER_IPS')),

    /*
     * Link sinh ra trên tên miền khách dùng giao thức này (máy chủ cấp SSL cho từng tên miền).
     */
    'scheme' => env('CUSTOM_DOMAIN_SCHEME', 'https'),
];
