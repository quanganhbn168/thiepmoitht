<?php

namespace Tests\Feature;

use App\Filament\Customer\Resources\GatheringResource\Pages\ManageGuests;
use App\Filament\Resources\GatheringResource\RelationManagers\GuestsRelationManager;
use App\Models\Gathering;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class InvitedGuestTest extends TestCase
{
    use RefreshDatabase;

    private Gathering $gathering;

    protected function setUp(): void
    {
        parent::setUp();

        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $this->gathering = Gathering::query()->create([
            'slug' => 'thiep', 'title' => 'Thiệp', 'status' => 'published', 'is_active' => true, 'user_id' => $customer->id,
        ]);
        $this->actingAs($customer);
        Filament::setCurrentPanel(Filament::getPanel('customer'));
    }

    public function test_copying_marks_the_guest_once_and_updates_the_totals(): void
    {
        $guest = $this->gathering->guests()->create(['name' => 'An', 'rsvp_status' => 'pending']);
        $this->gathering->guests()->create(['name' => 'Bình', 'rsvp_status' => 'pending']);
        $this->gathering->guests()->create(['name' => 'Tự điền', 'rsvp_status' => 'attending']);
        $this->assertSame([3, 0, 2], $this->totals());

        $this->travelTo('2026-12-25 08:00:00');
        $this->guests()->call('markInvited', $guest->id)->assertDispatched('guests-updated');
        $this->travelTo('2026-12-26 08:00:00');
        $this->guests()->call('markInvited', $guest->id);

        // Copy lại không làm mất thời điểm gửi đầu tiên.
        $this->assertSame('2026-12-25 08:00:00', $guest->refresh()->invited_at->toDateTimeString());
        $this->assertSame([3, 1, 1], $this->totals());
    }

    public function test_guests_of_another_invitation_cannot_be_marked(): void
    {
        $other = Gathering::query()->create(['slug' => 'khac', 'title' => 'Khác'])->guests()->create(['name' => 'Lạ']);

        $this->guests()->call('markInvited', $other->id);

        $this->assertNull($other->refresh()->invited_at);
    }

    public function test_mark_can_be_undone_and_list_can_be_filtered(): void
    {
        $sent = $this->gathering->guests()->create(['name' => 'Đã', 'rsvp_status' => 'pending', 'invited_at' => now()]);
        $unsent = $this->gathering->guests()->create(['name' => 'Chưa', 'rsvp_status' => 'pending']);
        $self = $this->gathering->guests()->create(['name' => 'Tự', 'rsvp_status' => 'attending'])->refresh();

        $this->guests()
            ->assertTableColumnStateSet('invited_state', 'Đã gửi', $sent)
            ->assertTableColumnStateSet('invited_state', 'Chưa gửi', $unsent)
            ->assertTableColumnStateSet('invited_state', 'Sẽ đến · 1 người', $self)
            ->set('activeTab', 'unsent')
            ->assertCanSeeTableRecords([$unsent])
            ->assertCanNotSeeTableRecords([$sent, $self])
            ->set('activeTab', 'sent')
            ->assertCanSeeTableRecords([$sent])
            ->assertCanNotSeeTableRecords([$unsent, $self]);

        $this->guests()->callTableAction('toggle_invited', $sent)->assertDispatched('guests-updated');
        $this->assertNull($sent->refresh()->invited_at);
        $this->guests()->callTableAction('toggle_invited', $sent);
        $this->assertNotNull($sent->refresh()->invited_at);
    }

    /** Từng có lúc 34 KB mỗi khách, bảng 25 dòng nặng 1 MB và bấm gì cũng chậm. */
    public function test_each_guest_row_stays_light(): void
    {
        $empty = strlen($this->guests()->html());
        foreach (range(1, 20) as $i) {
            $this->gathering->guests()->create(['name' => "Khách $i", 'phone' => '0987654321', 'review_note' => 'Xem lại']);
        }

        $page = $this->guests()->assertSee('Khách 20')->assertSee('Sửa thông tin')->assertSee('Xoá khách');
        $this->assertLessThan(17_000, (strlen($page->html()) - $empty) / 20);
    }

    /** @return list<int> */
    private function totals(): array
    {
        $stats = $this->gathering->guestStats();

        return [$stats['total'], $stats['sent'], $stats['unsent']];
    }

    private function guests(): Testable
    {
        return Livewire::test(GuestsRelationManager::class, ['ownerRecord' => $this->gathering, 'pageClass' => ManageGuests::class]);
    }
}
