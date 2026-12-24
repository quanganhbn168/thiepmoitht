<?php

namespace Tests\Feature;

use App\Filament\Customer\Resources\GatheringResource\Pages\EditGathering as CustomerEditGathering;
use App\Filament\Customer\Resources\GatheringResource\Pages\ListGatherings as CustomerListGatherings;
use App\Filament\Customer\Resources\GatheringResource\Pages\ManageGuests;
use App\Filament\Customer\Resources\WeddingResource\Pages\EditWedding as CustomerEditWedding;
use App\Filament\Customer\Resources\WeddingResource\Pages\ListWeddings as CustomerListWeddings;
use App\Filament\Resources\GatheringResource\Pages\EditGathering;
use App\Filament\Resources\GatheringResource\Pages\ListGatherings;
use App\Filament\Resources\GatheringResource\RelationManagers\GuestsRelationManager;
use App\Models\Gathering;
use App\Models\User;
use App\Models\Wedding;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerGuestPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_sees_guest_stats_of_their_own_invitation_only(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $own = $this->createGathering('cua-khach', $customer);
        $other = $this->createGathering('cua-nguoi-khac', User::factory()->create());
        $own->guests()->create(['name' => 'A', 'rsvp_status' => 'attending', 'guest_count' => 3]);
        $own->guests()->create(['name' => 'B', 'rsvp_status' => 'attending', 'guest_count' => 1]);
        $own->guests()->create(['name' => 'C', 'rsvp_status' => 'declined', 'guest_count' => 5]);
        $own->guests()->create(['name' => 'D', 'rsvp_status' => 'pending']);
        $other->guests()->create(['name' => 'E', 'rsvp_status' => 'pending']);

        $this->actingAs($customer);
        $this->get(ManageGuests::getUrl(['record' => $own], panel: 'customer'))->assertOk();
        $this->get(ManageGuests::getUrl(['record' => $other], panel: 'customer'))->assertNotFound();

        Filament::setCurrentPanel(Filament::getPanel('customer'));
        $page = Livewire::test(ManageGuests::class, ['record' => $own->getRouteKey()]);

        $this->assertSame([
            'Khách trong danh sách' => 4,
            'Đã gửi thiệp' => 0,
            'Chưa gửi' => 1,
            'Báo có mặt' => 2,
            'Tổng số người đến' => 4,
            'Báo vắng' => 1,
            'Chưa phản hồi' => 1,
            'Cần kiểm tra' => 0,
        ], $page->instance()->getStats());
    }

    public function test_admin_issues_an_account_and_saving_the_open_form_keeps_the_owner(): void
    {
        $gathering = $this->createGathering('thiep-moi', null);
        $this->actingAs(User::factory()->create(['email' => User::SUPER_ADMIN_EMAIL]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
            ->callAction('issue_customer_account', [
                'name' => 'Khách Mới',
                'email' => 'Khach.Moi@Example.com',
                'phone' => '0987 654 321',
                'password' => 'mat-khau-tam',
            ])
            ->assertHasNoActionErrors()
            // Thiệp đã có chủ thì không cấp đè được nữa.
            ->assertActionHidden('issue_customer_account')
            ->call('save')
            ->assertHasNoFormErrors();

        $customer = User::query()->where('email', 'khach.moi@example.com')->sole();
        $this->assertSame('0987654321', $customer->phone);
        $this->assertTrue($customer->hasRole(User::ROLE_CUSTOMER));
        $this->assertFalse($customer->isAdmin());
        $this->assertTrue(Hash::check('mat-khau-tam', $customer->password));
        $this->assertSame($customer->id, $gathering->refresh()->user_id);
    }

    public function test_account_cannot_reuse_an_existing_email_or_phone(): void
    {
        User::factory()->create(['email' => 'cu@example.com', 'phone' => '0987654321']);
        $gathering = $this->createGathering('thiep-moi', null);
        $this->actingAs(User::factory()->create(['email' => User::SUPER_ADMIN_EMAIL]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
            ->callAction('issue_customer_account', [
                'name' => 'Khách',
                'email' => 'cu@example.com',
                'phone' => '0987 654 321',
                'password' => 'mat-khau-tam',
            ])
            ->assertHasActionErrors(['email', 'phone']);

        $this->assertNull($gathering->refresh()->user_id);
    }

    public function test_customer_cannot_issue_accounts(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $gathering = $this->createGathering('cua-khach', $customer);
        $this->actingAs($customer);
        Filament::setCurrentPanel(Filament::getPanel('customer'));

        $page = Livewire::test(CustomerEditGathering::class, ['record' => $gathering->getRouteKey()])
            ->assertActionHidden('issue_customer_account');

        // Kể cả khi thiệp vừa bị gỡ chủ: nút ẩn vì đang ở trang khách, không chỉ vì thiệp đã có chủ.
        $page->instance()->getRecord()->user_id = null;
        $this->assertTrue($page->instance()->getAction('issue_customer_account')->isHidden());
    }

    public function test_customer_cannot_delete_invitations_but_can_still_remove_a_guest(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $gathering = $this->createGathering('cua-khach', $customer);
        $wedding = Wedding::query()->create([
            'slug' => 'thiep-cuoi',
            'groom_name' => 'A',
            'bride_name' => 'B',
            'user_id' => $customer->id,
        ]);
        $guest = $gathering->guests()->create(['name' => 'Khách']);
        $this->actingAs($customer);
        Filament::setCurrentPanel(Filament::getPanel('customer'));

        Livewire::test(CustomerEditGathering::class, ['record' => $gathering->getRouteKey()])->assertActionHidden('delete');
        Livewire::test(CustomerEditWedding::class, ['record' => $wedding->getRouteKey()])->assertActionHidden('delete');
        Livewire::test(CustomerListGatherings::class)->assertTableBulkActionHidden('delete');
        Livewire::test(CustomerListWeddings::class)->assertTableBulkActionHidden('delete');

        // Quản lý khách mời vẫn phải xoá được từng khách.
        Livewire::test(GuestsRelationManager::class, ['ownerRecord' => $gathering, 'pageClass' => ManageGuests::class])
            ->callTableAction('delete', $guest);
        $this->assertModelMissing($guest);
    }

    public function test_admin_can_still_delete_invitations(): void
    {
        $gathering = $this->createGathering('thiep', null);
        $this->actingAs(User::factory()->create(['email' => User::SUPER_ADMIN_EMAIL]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListGatherings::class)->assertTableBulkActionVisible('delete');
        Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])->callAction('delete');
        $this->assertModelMissing($gathering);
    }

    private function createGathering(string $slug, ?User $owner): Gathering
    {
        return Gathering::query()->create([
            'slug' => $slug,
            'title' => 'Thiệp '.$slug,
            'status' => 'published',
            'is_active' => true,
            'user_id' => $owner?->id,
        ]);
    }
}
