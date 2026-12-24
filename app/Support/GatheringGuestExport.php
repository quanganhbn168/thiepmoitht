<?php

namespace App\Support;

use App\Models\Gathering;
use App\Models\GatheringGuest;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Danh sách khách mời của một thiệp dạng Excel, kèm link mời riêng để gửi từng người.
 */
class GatheringGuestExport
{
    /** Tiêu đề cột => độ rộng. */
    private const COLUMNS = [
        'STT' => 6,
        'Khách mời' => 30,
        'Đơn vị / Công ty' => 32,
        'Số điện thoại' => 16,
        'Link mời riêng' => 60,
        'Phản hồi' => 16,
        'Số người' => 10,
        'Lời nhắn / lời chúc' => 45,
        'Phản hồi lúc' => 18,
    ];

    public static function download(Gathering $gathering): StreamedResponse
    {
        return response()->streamDownload(
            fn () => self::write($gathering, 'php://output'),
            'khach-moi-'.$gathering->slug.'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    private static function write(Gathering $gathering, string $path): void
    {
        $options = new Options;

        foreach (array_values(self::COLUMNS) as $index => $width) {
            $options->setColumnWidth($width, $index + 1);
        }

        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(array_keys(self::COLUMNS), (new Style)->setFontBold()));

        foreach ($gathering->guests()->orderBy('id')->get()->values() as $index => $guest) {
            $writer->addRow(self::row($gathering, $guest, $index + 1));
        }

        $writer->close();
    }

    private static function row(Gathering $gathering, GatheringGuest $guest, int $number): Row
    {
        // Tên và lời nhắn do người lạ gửi từ link chung: luôn ghi dạng chữ, để nội dung bắt đầu
        // bằng "=" không thành công thức chạy trong Excel (Row::fromValues sẽ biến nó thành công thức).
        $text = fn (?string $value): StringCell => new StringCell((string) $value, null);

        return new Row([
            new NumericCell($number, null),
            $text($guest->name),
            $text($guest->organization),
            $text($guest->phone),
            $text($gathering->publicUrl($guest)),
            $text(match ($guest->rsvp_status) {
                'attending' => 'Có mặt',
                'declined' => 'Vắng mặt',
                default => 'Chưa phản hồi',
            }),
            new NumericCell((int) $guest->guest_count, null),
            $text($guest->note),
            $text($guest->responded_at?->format('H:i d/m/Y')),
        ]);
    }
}
