<?php

namespace Tests\Feature;

use App\Filament\Customer\Resources\GatheringResource as CustomerGatheringResource;
use App\Filament\Customer\Resources\GatheringResource\Pages\CreateGathering as CustomerCreateGathering;
use App\Filament\Customer\Resources\GatheringResource\Pages\EditGathering as CustomerEditGathering;
use App\Filament\Customer\Resources\GatheringResource\Pages\ListGatherings as CustomerListGatherings;
use App\Filament\Customer\Resources\GatheringResource\Pages\ManageGuests;
use App\Filament\Customer\Resources\WeddingResource\Pages\EditWedding as CustomerEditWedding;
use App\Filament\Customer\Resources\WeddingResource\Pages\ListWeddings as CustomerListWeddings;
use App\Filament\Resources\GatheringResource\Pages\EditGathering;
use App\Filament\Resources\GatheringResource\Pages\ListGatherings;
use App\Filament\Resources\GatheringResource\RelationManagers\GuestsRelationManager;
use App\Filament\Resources\TemplateResource;
use App\Models\Gathering;
use App\Models\Template;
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
            'total' => 4, 'sent' => 0, 'unsent' => 1, 'attending' => 2, 'people' => 4, 'declined' => 1, 'review' => 0,
        ], $page->instance()->gathering()->guestStats());

        // Số trên từng mục lọc phải khớp số khách mục đó hiện ra.
        $guests = Livewire::test(GuestsRelationManager::class, ['ownerRecord' => $own, 'pageClass' => ManageGuests::class]);
        foreach ($guests->instance()->getTabs() as $key => $tab) {
            $guests->set('activeTab', $key)->assertCountTableRecords((int) $tab->getBadge());
        }
    }

    public function test_saving_the_customer_form_keeps_hidden_content_and_the_sent_link(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $gathering = $this->createGathering('cua-khach', $customer);
        $gathering->update(['content' => ['layout' => ['hero_kicker' => 'Giữ nguyên'], 'dress_code' => 'Cũ']]);
        $this->actingAs($customer);
        Filament::setCurrentPanel(Filament::getPanel('customer'));

        Livewire::test(CustomerEditGathering::class, ['record' => $gathering->getRouteKey()])
            ->assertFormFieldIsDisabled('slug')
            ->fillForm(['title' => 'Tên mới', 'slug' => 'duong-dan-khac', 'content.dress_code' => 'Áo trắng'])
            ->call('save')
            ->assertHasNoFormErrors();

        $gathering->refresh();
        $this->assertSame('Tên mới', $gathering->title);
        $this->assertSame('Áo trắng', $gathering->content['dress_code']);
        $this->assertSame('Giữ nguyên', $gathering->content['layout']['hero_kicker']);
        $this->assertSame('cua-khach', $gathering->slug);
        $this->assertSame($customer->id, $gathering->user_id);
    }

    public function test_menu_goes_straight_to_the_only_invitation(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $this->createGathering('cua-nguoi-khac', User::factory()->create());
        $this->actingAs($customer);
        Filament::setCurrentPanel(Filament::getPanel('customer'));
        $menu = fn (): array => collect(CustomerGatheringResource::getNavigationItems())->map->getLabel()->all();

        $this->assertSame([], $menu());
        $only = $this->createGathering('mot', $customer);
        $this->assertSame(['Khách mời', 'Nội dung thiệp'], $menu());
        $this->assertSame(
            ManageGuests::getUrl(['record' => $only], panel: 'customer'),
            CustomerGatheringResource::getNavigationItems()[0]->getUrl(),
        );
        $this->createGathering('hai', $customer);
        $this->assertSame(['Thiệp của tôi'], $menu());

        foreach (['/tai-khoan/customer-dashboard', '/tai-khoan/gatherings', '/tai-khoan/profile'] as $page) {
            $this->get($page)->assertOk();
        }
    }

    public function test_customer_with_an_invitation_cannot_create_more_or_see_the_templates(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $this->actingAs($customer);
        Filament::setCurrentPanel(Filament::getPanel('customer'));
        $template = Template::query()->create(['name' => 'Mẫu bí mật', 'type' => TemplateResource::TYPE_GATHERING, 'view_path' => 'templates.gathering-cheers', 'is_active' => true]);
        $create = ['/tai-khoan/gatherings/create', '/tai-khoan/weddings/create'];

        // Tài khoản tự đăng ký, chưa có thiệp nào, vẫn tạo được thiệp đầu tiên.
        foreach ($create as $url) {
            $this->get($url)->assertOk();
            $this->get('/tai-khoan/customer-dashboard')->assertSee($url);
        }

        // Trang tạo mở sẵn từ trước khi được giao thiệp cũng không lưu được.
        $opened = Livewire::test(CustomerCreateGathering::class)->fillForm(['title' => 'Tạo lậu']);
        $gathering = $this->createGathering('duoc-giao', $customer);
        $opened->call('create')->assertForbidden();
        $this->assertSame(1, $customer->gatherings()->count());
        $gathering->update(['template_id' => $template->id]);
        foreach ($create as $url) {
            // Nút vẫn còn để khách biết có dịch vụ; bấm vào thì về trang chủ kèm lời báo.
            $this->get('/tai-khoan/customer-dashboard')->assertOk()->assertSee($url);
            $this->get($url)->assertRedirect(url('/tai-khoan/customer-dashboard'))->assertDontSee('Mẫu bí mật');
            $this->assertSame('Tài khoản của quý khách đã tới giới hạn tạo thiệp', session('filament.notifications.0.title'));
            session()->forget('filament.notifications');
        }
        $this->get('/tai-khoan/gatherings')->assertOk()->assertDontSee($create[0]);
        $this->get('/tai-khoan/weddings')->assertOk()->assertDontSee($create[1]);

        $this->get("/tai-khoan/gatherings/{$gathering->id}/edit")->assertOk()->assertDontSee('Mẫu bí mật')->assertDontSee('Mẫu giao diện');
        Livewire::test(CustomerEditGathering::class, ['record' => $gathering->getRouteKey()])
            ->assertFormFieldIsHidden('template_id')
            ->set('data.template_id', null)
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame($template->id, $gathering->refresh()->template_id);

        $wedding = Wedding::query()->create(['slug' => 'thiep-cuoi', 'groom_name' => 'A', 'bride_name' => 'B', 'user_id' => $customer->id]);
        Livewire::test(CustomerEditWedding::class, ['record' => $wedding->getRouteKey()])->assertFormFieldIsHidden('template_id');
    }

    public function test_zalo_button_only_shows_for_a_real_phone_number(): void
    {
        $gathering = $this->createGathering('cua-khach', User::factory()->create(['role' => User::ROLE_CUSTOMER]));
        $this->actingAs($gathering->user);
        Filament::setCurrentPanel(Filament::getPanel('customer'));
        $ok = $gathering->guests()->create(['name' => 'Có số', 'phone' => '+84 987 654 321']);

        $guests = Livewire::test(GuestsRelationManager::class, ['ownerRecord' => $gathering, 'pageClass' => ManageGuests::class])
            ->assertTableActionHasUrl('zalo', 'https://zalo.me/0987654321', $ok);
        foreach ([null, '12345'] as $phone) {
            $guests->assertTableActionHidden('zalo', $gathering->guests()->create(['name' => 'Không số', 'phone' => $phone]));
        }
    }

    public function test_admin_issues_an_account_and_saving_the_open_form_keeps_the_owner(): void
    {
        $gathering = $this->createGathering('thiep-moi', null);
        $this->actingAs(User::factory()->create(['email' => User::SUPER_ADMIN_EMAIL])->refresh());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
            // Tài khoản này mang vai trò khách mặc định của CSDL, nhưng ở trang admin vẫn đổi được đường dẫn.
            ->assertFormFieldIsEnabled('slug')
            ->assertFormFieldIsVisible('template_id')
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
