<?php

namespace App\Http\Controllers;

use App\Models\CustomDomain;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Máy chủ web (Caddy on-demand TLS) hỏi trước khi xin chứng chỉ SSL cho một tên miền lạ:
 * chỉ trả 200 khi tên miền đó đã được gắn vào một thiệp, để không ai trỏ bừa tên miền
 * về máy chủ mà bắt nó xin chứng chỉ.
 */
class CustomDomainTlsCheckController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $host = CustomDomain::normalizeHost((string) $request->query('domain'));

        $allowed = $host !== ''
            && CustomDomain::query()->where('host', $host)->whereHas('domainable')->exists();

        return response($allowed ? 'ok' : 'unknown domain', $allowed ? 200 : 404)
            ->header('Content-Type', 'text/plain');
    }
}
