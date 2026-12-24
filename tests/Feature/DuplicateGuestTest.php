<?php

namespace Tests\Feature;

use App\Filament\Resources\GatheringResource\Pages\EditGathering;
use App\Filament\Resources\GatheringResource\RelationManagers\GuestsRelationManager;
use App\Models\Gathering;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class DuplicateGuestTest extends TestCase
{
    use RefreshDatabase;

    private Gathering $gathering;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gathering = Gathering::query()->create(['slug' => 'thiep', 'title' => 'Thiệp', 'status' => 'published']);
        $this->actingAs(User::factory()->create(['email' => User::SUPER_ADMIN_EMAIL]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_quick_add_skips_names_already_listed_and_keeps_the_old_guest(): void
    {
        $old = $this->gathering->guests()->create(['name' => 'Nguyễn Văn An', 'code' => 'nguyen-van-an','rsvp_status' => 'attending']);

        $this->guests()
            ->callTableAction('quick_add', data: ['guest_names' => "nguyễn  văn AN\nTrần Bình\nTrần Bình\nNguyễn Văn Ân"])
            ->assertNotified('Đã tạo 2 khách mời');

        $this->assertSame(['Nguyễn Văn An', 'Trần Bình', 'Nguyễn Văn Ân'], $this->gathering->guests()->orderBy('id')->pluck('name')->all());
        $this->assertSame('attending', $old->refresh()->rsvp_status);
        $this->assertSame('nguyen-van-an', $old->code);

        $this->guests()
            ->callTableAction('quick_add', data: ['guest_names' => 'Trần Bình'])
            ->assertNotified('Không thêm khách nào: tất cả đều đã có');
        $this->assertSame(3, $this->gathering->guests()->count());
    }

    public function test_quick_add_can_keep_two_people_with_the_same_name(): void
    {
        $this->guests()->callTableAction('quick_add', data: ['guest_names' => "An\nAn", 'allow_duplicates' => true]);

        $this->assertSame(['An', 'An'], $this->gathering->guests()->pluck('name')->all());
        $this->assertCount(2, $this->gathering->guests()->pluck('code')->unique());
    }

    public function test_single_add_and_edit_report_a_taken_link_code_instead_of_crashing(): void
    {
        $guest = $this->gathering->guests()->create(['name' => 'An', 'code' => 'an']);
        $other = $this->gathering->guests()->create(['name' => 'Bình', 'code' => 'binh']);

        $this->guests()
            ->callTableAction('create', data: ['name' => 'An', 'code' => 'an', 'guest_count' => 1])
            ->assertHasTableActionErrors(['code']);
        $this->guests()
            ->callTableAction('edit', $other, data: ['code' => 'an'])
            ->assertHasTableActionErrors(['code']);
        // Sửa khách mà giữ nguyên mã của chính mình thì vẫn lưu được.
        $this->guests()
            ->callTableAction('edit', $guest, data: ['name' => 'An mới', 'code' => 'an'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('An mới', $guest->refresh()->name);

        // Mã chỉ cần khác nhau trong cùng một thiệp.
        $this->gathering = Gathering::query()->create(['slug' => 'thiep-khac', 'title' => 'Khác', 'status' => 'published']);
        $this->guests()
            ->callTableAction('create', data: ['name' => 'An', 'code' => 'an', 'guest_count' => 1])
            ->assertHasNoTableActionErrors();
        $this->assertSame(1, $this->gathering->guests()->count());
    }

    private function guests(): Testable
    {
        return Livewire::test(GuestsRelationManager::class, ['ownerRecord' => $this->gathering, 'pageClass' => EditGathering::class]);
    }
}
