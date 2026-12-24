<?php

namespace Tests\Feature;

use App\Filament\Customer\Resources\GatheringResource\Pages\ManageGuests;
use App\Filament\Resources\GatheringResource\RelationManagers\GuestsRelationManager;
use App\Models\Gathering;
use App\Models\GatheringGuestGroup;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class GuestGroupTest extends TestCase
{
    use RefreshDatabase;

    private Gathering $gathering;

    private GatheringGuestGroup $bni;

    private GatheringGuestGroup $foreignGroup;

    protected function setUp(): void
    {
        parent::setUp();

        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $this->gathering = Gathering::query()->create([
            'slug' => 'thiep', 'title' => 'Thiệp', 'status' => 'published', 'is_active' => true, 'user_id' => $customer->id,
        ]);
        $this->bni = $this->gathering->guestGroups()->create(['name' => 'BNI']);
        $this->foreignGroup = Gathering::query()->create(['slug' => 'khac', 'title' => 'Khác'])->guestGroups()->create(['name' => 'Nhóm người khác']);
        $this->actingAs($customer);
        Filament::setCurrentPanel(Filament::getPanel('customer'));
    }

    public function test_groups_are_added_renamed_and_removed_without_losing_guests(): void
    {
        $friends = $this->gathering->guestGroups()->create(['name' => 'Bạn bè']);
        $guest = $friends->guests()->create(['gathering_id' => $this->gathering->id, 'name' => 'An']);

        $this->guests()
            ->mountTableAction('manage_groups')
            // Thay cả danh sách (gỡ dòng "Bạn bè"); setTableActionData chỉ thêm vào các dòng đang có.
            ->set('mountedTableActionsData.0.groups', [
                'a' => ['id' => $this->bni->id, 'name' => ' BNI  Kinh Bắc '],
                'b' => ['id' => $this->foreignGroup->id, 'name' => 'Đổi trộm'],
                'c' => ['id' => null, 'name' => 'Tâm Việt'],
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertEqualsCanonicalizing(['BNI Kinh Bắc', 'Tâm Việt'], $this->gathering->guestGroups()->pluck('name')->all());
        $this->assertSame('BNI Kinh Bắc', $this->bni->refresh()->name);
        $this->assertSame('Nhóm người khác', $this->foreignGroup->refresh()->name);
        $this->assertNull($guest->refresh()->guest_group_id);
    }

    public function test_guests_are_filtered_and_moved_by_group(): void
    {
        $in = $this->gathering->guests()->create(['name' => 'Trong nhóm', 'guest_group_id' => $this->bni->id]);
        $out = $this->gathering->guests()->create(['name' => 'Ngoài nhóm']);

        $this->guests()
            ->filterTable('group', $this->bni->id)
            ->assertCanSeeTableRecords([$in])->assertCanNotSeeTableRecords([$out])
            ->filterTable('group', 'none')
            ->assertCanSeeTableRecords([$out])->assertCanNotSeeTableRecords([$in]);

        $this->guests()->callTableBulkAction('assign_group', [$out], ['guest_group_id' => $this->foreignGroup->id])
            ->assertHasTableBulkActionErrors(['guest_group_id']);
        $this->assertNull($out->refresh()->guest_group_id);

        $this->guests()->callTableBulkAction('assign_group', [$out], ['guest_group_id' => $this->bni->id])
            ->assertHasNoTableBulkActionErrors();
        $this->assertSame($this->bni->id, $out->refresh()->guest_group_id);

        $this->guests()->callTableAction('quick_add', data: ['guest_names' => 'Mới', 'guest_group_id' => $this->bni->id]);
        $this->assertSame($this->bni->id, $this->gathering->guests()->where('name', 'Mới')->sole()->guest_group_id);
    }

    public function test_review_note_is_internal_and_can_be_cleared(): void
    {
        $flagged = $this->gathering->guests()->create(['name' => 'Anh Hùng', 'review_note' => 'File ghi: A Hùng Mập']);
        $plain = $this->gathering->guests()->create(['name' => 'Bình']);

        $this->guests()
            ->filterTable('needs_review', true)
            ->assertCanSeeTableRecords([$flagged])->assertCanNotSeeTableRecords([$plain]);
        $this->assertSame(1, $this->needsReview());

        $this->get($this->gathering->publicUrl($flagged))->assertOk()->assertSee('Anh Hùng')->assertDontSee('Hùng Mập');

        $this->guests()->callTableAction('mark_reviewed', $flagged)->assertDispatched('guests-updated');
        $this->assertSame(0, $this->needsReview());

        $flagged->update(['review_note' => 'Xem lại']);
        $this->guests()->callTableAction('edit', $flagged, data: ['review_note' => ''])->assertHasNoTableActionErrors();
        $this->assertSame(0, $this->needsReview());
    }

    private function needsReview(): int
    {
        return Livewire::test(ManageGuests::class, ['record' => $this->gathering->getRouteKey()])->instance()->getStats()['Cần kiểm tra'];
    }

    private function guests(): Testable
    {
        return Livewire::test(GuestsRelationManager::class, ['ownerRecord' => $this->gathering, 'pageClass' => ManageGuests::class]);
    }
}
