<?php

namespace Tests\Feature;

use App\Filament\Customer\Resources\GatheringResource\Pages\EditGathering;
use App\Filament\Resources\GatheringResource\RelationManagers\GuestsRelationManager;
use App\Models\Gathering;
use App\Models\User;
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
            'organization' => 'Công ty XYZ',
            'phone' => '0912345678',
            'rsvp_status' => 'attending',
            'guest_count' => 2,
            'note' => 'Hẹn gặp mọi người.',
            'responded_at' => '2026-12-20 09:30:00',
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
            ['STT', 'Khách mời', 'Đơn vị / Công ty', 'Số điện thoại', 'Link mời riêng', 'Phản hồi', 'Số người', 'Lời nhắn / lời chúc', 'Phản hồi lúc'],
            [1, 'Nguyễn Văn A', 'Công ty XYZ', '0912345678', route('gathering.invitation.show', ['thiep-cua-khach', 'nguyen-van-a']), 'Có mặt', 2, 'Hẹn gặp mọi người.', '09:30 20/12/2026'],
            [2, '=1+1', '', '', route('gathering.invitation.show', ['thiep-cua-khach', 'cong-thuc']), 'Chưa phản hồi', 1, '', ''],
        ], $rows);
        $this->assertFalse($hasFormula, 'Tên khách bắt đầu bằng "=" không được thành công thức Excel.');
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
                $rows[] = array_pad($row->toArray(), 9, '');
            }
        }

        $reader->close();
        unlink($path);

        return [$rows, $hasFormula];
    }
}
