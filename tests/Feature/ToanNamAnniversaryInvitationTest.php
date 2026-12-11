<?php

namespace Tests\Feature;

use App\Filament\Resources\GatheringResource\Pages\EditGathering;
use App\Filament\Resources\GatheringResource\Pages\ListGatherings;
use App\Filament\Resources\GatheringResource\RelationManagers\GuestsRelationManager;
use App\Models\Gathering;
use App\Models\GatheringGuest;
use App\Models\User;
use App\Support\InvitationQr;
use chillerlan\QRCode\QRCode;
use Database\Seeders\ToanNamAnniversarySeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ToanNamAnniversaryInvitationTest extends TestCase
{
    use RefreshDatabase;

    private function seedInvitation(): Gathering
    {
        $this->seed(ToanNamAnniversarySeeder::class);

        return Gathering::query()->where('slug', ToanNamAnniversarySeeder::SLUG)->sole();
    }

    public function test_shared_link_renders_the_anniversary_template_with_default_audience(): void
    {
        $gathering = $this->seedInvitation();

        $response = $this->get(route('gathering.show', $gathering))->assertOk();

        // Đúng mẫu kỷ niệm (file hiệu ứng riêng), không phải mẫu "Kèo thân tình" mặc định.
        $response->assertSee('js/anniversary-invitation.js', false);
        $response->assertSee('<p class="invite__audience"><span class="nowrap">Quý Đối tác</span> • <span class="nowrap">Quý Khách hàng</span> • <span class="nowrap">Quý Thân hữu</span></p>', false);
        $response->assertDontSee('class="invite__name"', false);
        $response->assertDontSee('class="intro__guest', false);

        // Nội dung thiệp cứng: giờ, ngày, năm và 6 mốc chương trình.
        $response->assertSee('<span class="datebar__item datebar__big">15:30</span>', false);
        $response->assertSee('<span class="datebar__day">Thứ bảy ngày</span><span class="datebar__date">09.01</span>', false);
        $response->assertSee('data-countdown="2027-01-09T15:30:00+07:00"', false);
        $this->assertSame(6, substr_count($response->getContent(), '<li class="tl__item">'));
        $response->assertSee('<span class="tl__time">18:15 - 21:00</span>', false);

        // Địa điểm và địa chỉ tách thành 2 dòng riêng.
        $response->assertSee('<p class="venue__name"><svg aria-hidden="true"><use href="#pin"/></svg>Nhà hàng Dolphin</p>', false);
        $response->assertSee('<p class="venue__addr">119A Âu Cơ, P. Kinh Bắc, Bắc Ninh</p>', false);

        // Link chung: form có ô họ tên, không còn ô số điện thoại, mặc định chọn "Tôi sẽ tham dự".
        $response->assertSee('action="'.route('gathering.shared-rsvp.store', $gathering).'"', false);
        $response->assertSee('<input name="name" value="" placeholder="Nhập họ và tên..."', false);
        $response->assertDontSee('name="phone"', false);
        $response->assertSee('<input type="radio" name="rsvp_status" value="attending" checked required>', false);
        $response->assertSee('<input type="radio" name="rsvp_status" value="declined" >', false);

        // Tự host toàn bộ: không font Google, không CDN, không dịch vụ QR ngoài.
        $response->assertSee('fonts/anniversary/fonts.css', false);
        $response->assertSee('vendor/gsap/gsap.min.js', false);
        $response->assertSee('vendor/gsap/ScrollTrigger.min.js', false);
        $response->assertDontSee('fonts.googleapis.com', false);
        $response->assertDontSee('cdn.jsdelivr.net', false);
        $response->assertDontSee('qrserver', false);

        // Chưa upload QR: thiệp tự nhúng QR do server tạo, trỏ về link thiệp chung.
        $mainUrl = route('gathering.show', $gathering);
        $response->assertSee('<div class="qr__code" role="img" aria-label="Mã QR mở thư mời">'.InvitationQr::inlineSvg($mainUrl).'</div>', false);
    }

    public function test_generated_qr_scans_back_to_the_invitation_link(): void
    {
        $url = route('gathering.show', ['gathering' => ToanNamAnniversarySeeder::SLUG]);

        $decoded = (new QRCode)->readFromBlob(InvitationQr::png($url))->data;

        $this->assertSame($url, $decoded);
    }

    public function test_admin_can_view_and_download_invitation_qr(): void
    {
        $gathering = $this->seedInvitation();
        $this->actingAs(User::factory()->create(['email' => User::SUPER_ADMIN_EMAIL]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $url = route('gathering.show', $gathering);

        // Nút "Tải QR" trong danh sách thiệp.
        Livewire::test(ListGatherings::class)
            ->callTableAction('download_qr', $gathering)
            ->assertFileDownloaded('qr-toan-nam-15-nam.png', InvitationQr::png($url), 'image/png');

        // Nút "Mã QR thiệp" ở trang sửa: xem QR + link, tải PNG/SVG.
        Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
            ->mountAction('invitation_qr')
            ->assertSee($url)
            ->assertSee('data-invitation-qr', false)
            // Nút tải không mở modal mà chạy ngay, nên gọi thẳng như khi bấm trong cửa sổ đang mở.
            ->call('mountAction', 'download_qr_svg')
            ->assertFileDownloaded('qr-toan-nam-15-nam.svg', InvitationQr::downloadSvg($url), 'image/svg+xml');

        // Nút "QR riêng" từng khách: mã trỏ đúng link mời riêng của khách đó.
        $guest = $gathering->guests()->create(['name' => 'Nguyễn Văn A']);
        $guestUrl = route('gathering.invitation.show', [$gathering, $guest]);

        Livewire::test(GuestsRelationManager::class, ['ownerRecord' => $gathering, 'pageClass' => EditGathering::class])
            ->callTableAction('download_guest_qr', $guest)
            ->assertFileDownloaded('qr-toan-nam-15-nam-nguyen-van-a.png', InvitationQr::png($guestUrl), 'image/png');
    }

    public function test_uploaded_qr_image_replaces_the_qr_block(): void
    {
        Storage::fake('public');
        $gathering = $this->seedInvitation();
        $gathering->addMedia(UploadedFile::fake()->image('qr-zalo.png', 300, 300))->toMediaCollection('invite_qr');

        $response = $this->get(route('gathering.show', $gathering))->assertOk();

        $response->assertSee('<div class="qr">', false);
        $response->assertSee('<img src="'.$gathering->fresh()->getFirstMediaUrl('invite_qr').'" alt="Mã QR"', false);
    }

    public function test_personal_link_greets_the_guest_by_name_instead_of_the_default_audience(): void
    {
        $gathering = $this->seedInvitation();
        $guest = $gathering->guests()->create([
            'name' => 'Nguyễn Văn A',
            'greeting' => 'Ông Nguyễn Văn A - Giám đốc Công ty XYZ',
            'organization' => 'Công ty XYZ',
        ]);

        $response = $this->get(route('gathering.invitation.show', [$gathering, $guest]))->assertOk();

        $response->assertSee('<strong>Ông Nguyễn Văn A - Giám đốc Công ty XYZ</strong>', false);
        $response->assertSee('<p class="invite__name">Ông Nguyễn Văn A - Giám đốc Công ty XYZ</p>', false);
        $response->assertSee('<p class="invite__org">Công ty XYZ</p>', false);
        $response->assertDontSee('class="invite__audience"', false);
        $response->assertSee('action="'.route('gathering.rsvp.store', [$gathering, $guest]).'"', false);

        // Ô họ tên tự điền tên khách, chỉ đọc, không gửi lên (khách không tự đổi tên trong danh sách).
        $response->assertSee('<input value="Nguyễn Văn A" readonly aria-readonly="true" data-guest-name>', false);
        $response->assertDontSee('name="name"', false);
        $response->assertSee('<input type="radio" name="rsvp_status" value="attending" checked required>', false);
    }

    public function test_shared_rsvp_stores_organization_and_guest_count(): void
    {
        $gathering = $this->seedInvitation();

        $response = $this->post(route('gathering.shared-rsvp.store', $gathering), [
            'name' => 'Trần Thị B',
            'organization' => 'Công ty ABC',
            'rsvp_status' => 'attending',
            'guest_count' => 3,
            'note' => 'Chúc mừng 15 năm Toàn Nam!',
        ]);

        $guest = GatheringGuest::query()->sole();
        $response->assertRedirect(route('gathering.invitation.show', [$gathering, $guest]));

        $this->assertDatabaseHas('gathering_guests', [
            'gathering_id' => $gathering->id,
            'name' => 'Trần Thị B',
            'organization' => 'Công ty ABC',
            'guest_count' => 3,
            'rsvp_status' => 'attending',
            'note' => 'Chúc mừng 15 năm Toàn Nam!',
        ]);

        $this->get(route('gathering.invitation.show', [$gathering, $guest]))
            ->assertOk()
            ->assertSee('<div class="alert alert--ok" role="status">Cảm ơn Quý vị đã xác nhận! Toàn Nam Group rất hân hạnh được đón tiếp Quý vị vào 15:30 ngày 09.01.2027 tại Nhà hàng Dolphin.</div>', false);
    }

    public function test_personal_rsvp_keeps_existing_values_when_optional_fields_are_missing(): void
    {
        $gathering = $this->seedInvitation();
        $guest = $gathering->guests()->create([
            'name' => 'Lê Văn C',
            'organization' => 'Công ty DEF',
            'guest_count' => 2,
        ]);

        // Mẫu cũ (Kèo thân tình) không gửi organization/guest_count: dữ liệu cũ phải được giữ.
        $this->post(route('gathering.rsvp.store', [$gathering, $guest]), [
            'rsvp_status' => 'declined',
        ])->assertRedirect();

        $guest->refresh();
        $this->assertSame('declined', $guest->rsvp_status);
        $this->assertSame('Công ty DEF', $guest->organization);
        $this->assertSame(2, (int) $guest->guest_count);
    }

    public function test_guest_count_is_bounded(): void
    {
        $gathering = $this->seedInvitation();

        $this->post(route('gathering.shared-rsvp.store', $gathering), [
            'name' => 'Khách D',
            'rsvp_status' => 'attending',
            'guest_count' => 50,
        ])->assertSessionHasErrors('guest_count');

        $this->assertDatabaseCount('gathering_guests', 0);
    }

    public function test_short_link_redirects_only_for_published_invitations(): void
    {
        $gathering = $this->seedInvitation();

        $this->get('/'.ToanNamAnniversarySeeder::SLUG)
            ->assertRedirect(route('gathering.show', $gathering));

        $gathering->update(['status' => 'draft']);

        $this->get('/'.ToanNamAnniversarySeeder::SLUG)->assertNotFound();
    }
}
