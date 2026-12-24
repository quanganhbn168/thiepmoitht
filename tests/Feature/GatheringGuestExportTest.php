<?php

namespace Tests\Feature;

use App\Filament\Customer\Resources\GatheringResource\Pages\EditGathering;
use App\Filament\Resources\GatheringResource\RelationManagers\GuestsRelationManager;
use App\Models\Gathering;
use App\Models\User;
use App\Support\GatheringGuestExport;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;
use ZipArchive;

class GatheringGuestExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_downloads_their_guest_list_with_personal_links(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $gathering = $this->createGathering('thiep-cua-khach', $customer);
        $gathering->guests()->create([
            'name' => 'Nguyễn Văn A',
            'code' => 'nguyen-van-a',
            'organization' => 'Công ty XYZ',
            'phone' => '0912345678',
            'rsvp_status' => 'attending',
            'guest_count' => 2,
            'note' => 'Hẹn gặp mọi người.',
            'responded_at' => '2026-12-20 09:30:00',
            'guest_group_id' => $gathering->guestGroups()->create(['name' => 'BNI'])->id,
            'review_note' => 'Hỏi lại',
        ]);
        $gathering->guests()->create(['name' => '=1+1', 'code' => 'cong-thuc', 'rsvp_status' => 'pending']);
        // Khách của thiệp khác không được lẫn vào file.
        $this->createGathering('thiep-khac', User::factory()->create())->guests()->create(['name' => 'Người Lạ']);

        $this->actingAs($customer);
        Filament::setCurrentPanel(Filament::getPanel('customer'));

        $component = Livewire::test(GuestsRelationManager::class, ['ownerRecord' => $gathering, 'pageClass' => EditGathering::class])
            ->assertTableActionVisible('export_guests')
            ->callTableAction('export_guests')
            ->assertFileDownloaded('khach-moi-thiep-cua-khach.xlsx');

        [$rows, $hasFormula] = $this->readXlsx(base64_decode($component->effects['download']['content']));

        $this->assertSame([
            ['STT', 'Khách mời', 'Nhóm', 'Đơn vị / Công ty', 'Số điện thoại', 'Link mời riêng', 'Phản hồi', 'Số người', 'Lời nhắn / lời chúc', 'Phản hồi lúc', 'Cần kiểm tra'],
            [1, 'Nguyễn Văn A', 'BNI', 'Công ty XYZ', '0912345678', route('gathering.invitation.show', ['thiep-cua-khach', 'nguyen-van-a']), 'Có mặt', 2, 'Hẹn gặp mọi người.', '09:30 20/12/2026', 'Hỏi lại'],
            [2, '=1+1', '', '', '', route('gathering.invitation.show', ['thiep-cua-khach', 'cong-thuc']), 'Chưa phản hồi', 1, '', '', ''],
        ], $rows);
        $this->assertFalse($hasFormula, 'Tên khách bắt đầu bằng "=" không được thành công thức Excel.');
    }

    public function test_clipboard_table_keeps_columns_phone_zeros_and_blocks_formulas(): void
    {
        $gathering = $this->createGathering('thiep', User::factory()->create());
        $gathering->guests()->create([
            'name' => '=IMPORTXML("http://x","//a")',
            'code' => 'a',
            'phone' => '0912345678',
            'rsvp_status' => 'attending',
            'guest_count' => 2,
            'note' => "Dòng 1\nDòng\t2",
        ]);
        $this->createGathering('thiep-khac', User::factory()->create())->guests()->create(['name' => 'Người Lạ']);

        $this->assertSame(
            "STT\tKhách mời\tNhóm\tĐơn vị / Công ty\tSố điện thoại\tLink mời riêng\tPhản hồi\tSố người\tLời nhắn / lời chúc\tPhản hồi lúc\tCần kiểm tra\n"
            ."1\t'=IMPORTXML(\"http://x\",\"//a\")\t\t\t'0912345678\t".route('gathering.invitation.show', ['thiep', 'a'])."\tCó mặt\t2\tDòng 1 Dòng 2\t\t",
            GatheringGuestExport::clipboardTable($gathering),
        );
    }

    public function test_customer_cannot_open_another_customers_guest_list(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $own = $this->createGathering('thiep-cua-khach', $customer);
        $other = $this->createGathering('thiep-khac', User::factory()->create(['role' => User::ROLE_CUSTOMER]));

        $this->actingAs($customer);

        $this->get(EditGathering::getUrl(['record' => $own], panel: 'customer'))->assertOk();
        $this->get(EditGathering::getUrl(['record' => $other], panel: 'customer'))->assertNotFound();
    }

    private function createGathering(string $slug, User $owner): Gathering
    {
        return Gathering::query()->create([
            'slug' => $slug,
            'title' => 'Thiệp '.$slug,
            'status' => 'published',
            'is_active' => true,
            'user_id' => $owner->id,
        ]);
    }

    /** @return array{0: list<list<mixed>>, 1: bool} */
    private function readXlsx(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'guests');
        file_put_contents($path, $content);

        // Soi thẳng thẻ công thức <f> trong file: Reader tự coi mọi chữ bắt đầu bằng "=" là công thức
        // nên không phân biệt được ô chữ với ô công thức thật.
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertIsString($sheetXml);
        $this->assertStringContainsString('<sheetData>', $sheetXml);
        $hasFormula = preg_match('/<f[ >]/', $sheetXml) === 1;

        $rows = [];
        $reader = new Reader;
        $reader->open($path);

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_pad($row->toArray(), 11, '');
            }
        }

        $reader->close();
        unlink($path);

        return [$rows, $hasFormula];
    }
}
