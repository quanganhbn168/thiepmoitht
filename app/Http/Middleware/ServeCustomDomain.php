<?php

namespace App\Http\Middleware;

use App\Contracts\HasCustomDomain;
use App\Models\CustomDomain;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cho thiệp chạy trên tên miền riêng của khách, vd 15nam.cokhitoannam.com.
 *
 * Chạy trước bộ định tuyến: request tới tên miền khách được đổi đường dẫn sang đường dẫn thật
 * của thiệp (/ → /hoi-ngo/{slug}, /{ma-khach} → /hoi-ngo/{slug}/{ma-khach}) nên dùng lại
 * nguyên route, form, CSRF đang có. Ngược lại, mọi link route() sinh ra trong request đó được
 * rút gọn về dạng của tên miền khách. Mọi đường dẫn khác (admin, thiệp khác...) đều thành 404.
 */
class ServeCustomDomain
{
    /** Request trước đó (cùng tiến trình, vd khi chạy test) đã gắn bộ rút gọn link chưa. */
    private static bool $urlFormatterInstalled = false;

    public function handle(Request $request, Closure $next): Response
    {
        $host = CustomDomain::normalizeHost($request->getHost());

        if (CustomDomain::isAppHost($host)) {
            $this->resetUrlFormatter();

            return $next($request);
        }

        $domain = CustomDomain::query()->with('domainable')->where('host', $host)->first();
        $site = $domain?->domainable;

        if (! $site instanceof HasCustomDomain) {
            abort(404);
        }

        $basePath = '/'.trim($site->customDomainBasePath(), '/');

        URL::forceScheme(config('custom_domains.scheme', 'https'));
        URL::formatPathUsing(fn (string $path): string => CustomDomain::stripBasePath($path, $basePath));
        self::$urlFormatterInstalled = true;

        $response = $next($this->rewrite($request, $basePath));

        if ($response instanceof RedirectResponse) {
            $this->shortenRedirect($response, $host, $basePath);
        }

        return $response;
    }

    /**
     * back() lấy URL trang trước đã lưu trong session, tức URL sau khi đổi đường dẫn
     * (http://ten-mien/hoi-ngo/{slug}): đưa về dạng ngắn và đúng giao thức của tên miền khách.
     */
    private function shortenRedirect(RedirectResponse $response, string $host, string $basePath): void
    {
        $target = $response->getTargetUrl();
        $parts = parse_url($target);

        if (! is_array($parts) || CustomDomain::normalizeHost($parts['host'] ?? '') !== $host) {
            return;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = CustomDomain::stripBasePath($parts['path'] ?? '/', $basePath);
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

        $response->setTargetUrl(config('custom_domains.scheme', 'https').'://'.$host.$port.$path.$query.$fragment);
    }

    private function rewrite(Request $request, string $basePath): Request
    {
        $path = '/'.ltrim($request->getPathInfo(), '/');

        // Link dạng đầy đủ (vd quay lại trang trước khi form báo lỗi) đã đúng đường dẫn thật.
        if ($path === $basePath || str_starts_with($path, $basePath.'/')) {
            return $request;
        }

        $target = $basePath.($path === '/' ? '' : $path);
        $query = (string) $request->server->get('QUERY_STRING', '');

        return $request->duplicate(server: [
            ...$request->server->all(),
            'REQUEST_URI' => $target.($query !== '' ? '?'.$query : ''),
        ]);
    }

    private function resetUrlFormatter(): void
    {
        if (! self::$urlFormatterInstalled) {
            return;
        }

        URL::forceScheme(null);
        URL::formatPathUsing(fn (string $path): string => $path);
        self::$urlFormatterInstalled = false;
    }
}
