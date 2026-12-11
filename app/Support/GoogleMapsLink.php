<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Biến link Google Maps khách dán (kể cả link rút gọn maps.app.goo.gl) thành link nhúng iframe.
 *
 * Link rút gọn không nhúng được và không chứa toạ độ, nên phải hỏi Google xem nó chuyển hướng
 * tới đâu; kết quả được cache để mỗi link chỉ phải hỏi một lần.
 */
final class GoogleMapsLink
{
    private const SHORT_HOSTS = ['maps.app.goo.gl', 'goo.gl'];

    private const CACHE_HIT_SECONDS = 60 * 60 * 24 * 30;

    private const CACHE_MISS_SECONDS = 60 * 10;

    /**
     * Mã nhúng lấy từ Google Maps (Chia sẻ → Nhúng bản đồ): nhận cả đoạn <iframe ...> lẫn riêng link.
     * Chỉ trả về link nhúng bản đồ của Google; mọi thứ khác (link lạ, script...) đều bị bỏ.
     */
    public static function embedFromCode(?string $code): ?string
    {
        $code = trim((string) $code);

        if ($code === '') {
            return null;
        }

        if (stripos($code, '<iframe') !== false) {
            if (! preg_match('/\ssrc\s*=\s*(["\'])(.*?)\1/is', $code, $match)) {
                return null;
            }

            $code = $match[2];
        }

        $url = trim(html_entity_decode($code, ENT_QUOTES | ENT_HTML5));
        $parts = parse_url($url);

        $isGoogleEmbed = is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && in_array(strtolower($parts['host'] ?? ''), ['www.google.com', 'google.com', 'maps.google.com'], true)
            && str_starts_with($parts['path'] ?? '', '/maps/embed')
            && ! isset($parts['user'])
            && ! preg_match('/[\s"\'<>]/', $url);

        return $isGoogleEmbed ? $url : null;
    }

    public static function embedUrl(?string $mapUrl, string $fallbackQuery = ''): ?string
    {
        $query = self::queryFor(trim((string) $mapUrl)) ?? trim($fallbackQuery);

        if ($query === '') {
            return null;
        }

        return 'https://maps.google.com/maps?q='.rawurlencode($query).'&z=17&output=embed';
    }

    /**
     * Điểm cần ghim: ưu tiên toạ độ, sau đó tên địa điểm hoặc từ khoá trong link.
     */
    private static function queryFor(string $mapUrl): ?string
    {
        if ($mapUrl === '' || ! filter_var($mapUrl, FILTER_VALIDATE_URL)) {
            return null;
        }

        $fullUrl = self::isShortLink($mapUrl) ? self::expand($mapUrl) : $mapUrl;

        if ($fullUrl === null) {
            return null;
        }

        $url = rawurldecode($fullUrl);

        // !3d…!4d… là toạ độ chính xác của ghim; @lat,lng chỉ là tâm khung nhìn.
        if (preg_match('/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/', $url, $match)
            || preg_match('/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/', $url, $match)) {
            return $match[1].','.$match[2];
        }

        if (preg_match('#/maps/place/([^/@?]+)#', $fullUrl, $match)) {
            return trim(str_replace('+', ' ', rawurldecode($match[1])));
        }

        parse_str((string) parse_url($fullUrl, PHP_URL_QUERY), $params);
        $search = trim((string) ($params['query'] ?? $params['q'] ?? ''));

        return $search !== '' ? $search : null;
    }

    private static function isShortLink(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return in_array($host, self::SHORT_HOSTS, true);
    }

    private static function expand(string $shortUrl): ?string
    {
        $key = 'google-maps-link:'.sha1($shortUrl);
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached['url'];
        }

        $location = null;

        try {
            $response = Http::timeout(4)->withoutRedirecting()->get($shortUrl);
            $header = $response->header('Location');

            if ($response->redirect() && filter_var($header, FILTER_VALIDATE_URL)) {
                $location = $header;
            }
        } catch (Throwable) {
            $location = null;
        }

        Cache::put(
            $key,
            ['url' => $location],
            $location !== null ? self::CACHE_HIT_SECONDS : self::CACHE_MISS_SECONDS,
        );

        return $location;
    }
}
