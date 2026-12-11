<?php

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Tạo mã QR ngay trên server (không gọi dịch vụ ngoài) cho link thiệp mời.
 */
final class InvitationQr
{
    /**
     * SVG để nhúng thẳng vào trang: chỉ vẽ ô tối, màu lấy theo CSS (fill: currentColor).
     */
    public static function inlineSvg(string $data): string
    {
        return self::render($data, [
            'outputType' => QROutputInterface::MARKUP_SVG,
            'svgAddXmlHeader' => false,
            'svgUseFillAttributes' => false,
            'drawLightModules' => false,
            'connectPaths' => true,
            'quietzoneSize' => 1,
            'cssClass' => 'qr-svg',
        ]);
    }

    /**
     * File SVG để tải về in ấn: nền trắng, ô đen, có viền trắng chuẩn.
     */
    public static function downloadSvg(string $data): string
    {
        return self::render($data, [
            'outputType' => QROutputInterface::MARKUP_SVG,
            'svgAddXmlHeader' => true,
            'connectPaths' => true,
            'quietzoneSize' => 4,
        ]);
    }

    /**
     * File PNG độ phân giải cao (mỗi ô 20px) để tải về in ấn.
     */
    public static function png(string $data, int $scale = 20): string
    {
        return self::render($data, [
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'scale' => $scale,
            'quietzoneSize' => 4,
        ]);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private static function render(string $data, array $options): string
    {
        $settings = new QROptions([
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'outputBase64' => false,
            ...$options,
        ]);

        return (new QRCode($settings))->render($data);
    }
}
