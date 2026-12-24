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
 * Danh sách khách mời của một thiệp (Excel hoặc bảng để dán vào Google Sheets), kèm link mời riêng.
 */
class GatheringGuestExport
{
    /** Tiêu đề cột => độ rộng. */
    private const COLUMNS = [
        'STT' => 6,
        'Khách mời' => 30,
        'Nhóm' => 18,
        'Đơn vị / Công ty' => 32,
        'Số điện thoại' => 16,
        'Link mời riêng' => 60,
        'Phản hồi' => 16,
        'Số người' => 10,
        'Lời nhắn / lời chúc' => 45,
        'Phản hồi lúc' => 18,
        'Cần kiểm tra' => 45,
    ];

    public static function download(Gathering $gathering): StreamedResponse
    {
        return response()->streamDownload(
            fn () => self::write($gathering, 'php://output'),
            'khach-moi-'.$gathering->slug.'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    /**
     * Bảng dạng chữ, các ô cách nhau bằng tab: dán vào Google Sheets là tự chia đúng cột.
     */
    public static function clipboardTable(Gathering $gathering): string
    {
        return collect([array_keys(self::COLUMNS), ...self::rows($gathering)])
            ->map(fn (array $row): string => implode("\t", array_map(self::clipboardCell(...), $row)))
            ->implode("\n");
    }

    private static function clipboardCell(int|string $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        // Tab hay xuống dòng trong lời nhắn sẽ làm lệch cột.
        $text = trim((string) preg_replace('/\s+/u', ' ', $value));

        // Google Sheets hiểu ô dán vào như gõ tay: "=..." thành công thức, "0912..." mất số 0 đầu.
        // Dấu nháy đơn đứng đầu ép ô thành chữ và không hiện ra trong bảng.
        return preg_match("/^(?:[=+\-@']|0\d)/", $text) === 1 ? "'".$text : $text;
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

        foreach (self::rows($gathering) as $row) {
            // Tên và lời nhắn do người lạ gửi từ link chung: luôn ghi dạng chữ, để nội dung bắt đầu
            // bằng "=" không thành công thức chạy trong Excel (Row::fromValues sẽ biến nó thành công thức).
            $writer->addRow(new Row(array_map(
                fn (int|string $value) => is_int($value) ? new NumericCell($value, null) : new StringCell($value, null),
                $row,
            )));
        }

        $writer->close();
    }

    /**
     * @return list<list<int|string>>
     */
    private static function rows(Gathering $gathering): array
    {
        return $gathering->guests()->with('group')->orderBy('id')->get()->values()
            ->map(fn (GatheringGuest $guest, int $index): array => [
                $index + 1,
                (string) $guest->name,
                (string) $guest->group?->name,
                (string) $guest->organization,
                (string) $guest->phone,
                $gathering->publicUrl($guest),
                match ($guest->rsvp_status) {
                    'attending' => 'Có mặt',
                    'declined' => 'Vắng mặt',
                    default => 'Chưa phản hồi',
                },
                (int) $guest->guest_count,
                (string) $guest->note,
                (string) $guest->responded_at?->format('H:i d/m/Y'),
                (string) $guest->review_note,
            ])
            ->all();
    }
}
