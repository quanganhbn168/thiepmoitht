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
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ToanNamAnniversaryInvitationTest extends TestCase
{
    use RefreshDatabase;

    private const MAP_SHORT_LINK = 'https://maps.app.goo.gl/6b8h8jagzy26rdVd9';

    // Nơi link rút gọn của khách thật sự chuyển tới (lấy từ Google ngày 11.12.2026).
    private const MAP_FULL_LINK = 'https://www.google.com/maps/place/Nh%C3%A0+h%C3%A0ng+Dolphin+-+Trung+t%C3%A2m+T%E1%BB%95+ch%E1%BB%A9c+s%E1%BB%B1+ki%E1%BB%87n+%26+Ti%E1%BB%87c+c%C6%B0%E1%BB%9Bi+Dolphin+Palace/@21.1926709,106.0636378,17z/data=!3m1!4b1!4m6!3m5!1s0x31350d0062ca7ead:0xa4d3d5406340363c!8m2!3d21.1926709!4d106.0662127!16s%2Fg%2F11ltjn4_sd!18m1!1e1?entry=tts';

    /** Mã Google trả về khi mở link rút gọn; từng test có thể đổi trước khi gửi request. */
    private int $mapShortLinkStatus = 302;

    protected function setUp(): void
    {
        parent::setUp();

        // Test không được gọi ra mạng thật; Google Maps trả lời giả như ngoài đời.
        Http::preventStrayRequests();
        Http::fake([
            'maps.app.goo.gl/*' => fn () => $this->mapShortLinkStatus === 302
                ? Http::response('', 302, ['Location' => self::MAP_FULL_LINK])
                : Http::response('', $this->mapShortLinkStatus),
        ]);
    }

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

    /** Thiệp không có mã nhúng: bản đồ phải tự lấy theo link bản đồ. */
    private function seedInvitationWithoutMapEmbed(): Gathering
    {
        $gathering = $this->seedInvitation();
        $gathering->update(['content' => [...$gathering->content, 'map_embed' => null]]);

        return $gathering;
    }

    public function test_pasted_google_embed_code_is_shown_and_directions_keep_the_link(): void
    {
        $gathering = $this->seedInvitation();
        $this->assertSame(ToanNamAnniversarySeeder::MAP_EMBED_URL, $gathering->content['map_embed']);

        $this->get(route('gathering.show', $gathering))
            ->assertOk()
            ->assertSee('<iframe src="'.ToanNamAnniversarySeeder::MAP_EMBED_URL.'" title="Bản đồ Nhà hàng Dolphin, 119A Âu Cơ, P. Kinh Bắc, Bắc Ninh" loading="lazy"', false)
            ->assertSee('href="'.self::MAP_SHORT_LINK.'"', false);

        // Có mã nhúng thì không cần hỏi Google link rút gọn dẫn tới đâu.
        Http::assertNothingSent();
    }

    public function test_admin_stores_only_the_google_map_url_from_pasted_embed_code(): void
    {
        $gathering = $this->seedInvitationWithoutMapEmbed();
        $this->actingAs(User::factory()->create(['email' => User::SUPER_ADMIN_EMAIL]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $pasted = '<iframe src="'.ToanNamAnniversarySeeder::MAP_EMBED_URL.'" width="400" height="300" style="border:0;" allowfullscreen="" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>';

        Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
            ->fillForm(['content.map_embed' => $pasted])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(ToanNamAnniversarySeeder::MAP_EMBED_URL, $gathering->refresh()->content['map_embed']);

        foreach ([
            '<iframe src="https://evil.example.com/maps/embed?pb=x"></iframe>',
            '<script>alert(1)</script>',
            'javascript:alert(1)',
            'https://www.google.com/maps/place/Dolphin',
            'http://www.google.com/maps/embed?pb=x',
        ] as $bad) {
            Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
                ->fillForm(['content.map_embed' => $bad])
                ->call('save')
                ->assertHasFormErrors(['content.map_embed']);
        }

        // Xoá trắng ô mã nhúng thì quay về bản đồ theo link.
        Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
            ->fillForm(['content.map_embed' => ''])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNull($gathering->refresh()->content['map_embed'] ?? null);
    }

    public function test_unsafe_embed_values_in_the_database_are_never_rendered(): void
    {
        $gathering = $this->seedInvitation();

        foreach (['https://evil.example.com/maps/embed?pb=x', 'https://www.google.com/maps/embed?pb=x" onload="alert(1)'] as $bad) {
            $gathering->update(['content' => [...$gathering->content, 'map_embed' => $bad]]);

            $this->get(route('gathering.show', $gathering))
                ->assertOk()
                ->assertDontSee('evil.example.com', false)
                ->assertDontSee('onload=', false)
                ->assertSee('<iframe src="https://maps.google.com/maps?q=21.1926709%2C106.0662127&amp;z=17&amp;output=embed"', false);
        }
    }

    public function test_map_short_link_is_expanded_to_the_exact_pin_once(): void
    {
        $gathering = $this->seedInvitationWithoutMapEmbed();
        $this->assertSame(self::MAP_SHORT_LINK, $gathering->map_url);

        $embed = '<iframe src="https://maps.google.com/maps?q=21.1926709%2C106.0662127&amp;z=17&amp;output=embed"';

        $this->get(route('gathering.show', $gathering))->assertOk()->assertSee($embed, false);
        $this->get(route('gathering.show', $gathering))->assertOk()->assertSee($embed, false);

        // Nút "Chỉ đường" vẫn mở đúng link khách dán; Google chỉ bị hỏi một lần, lần sau lấy cache.
        $this->get(route('gathering.show', $gathering))->assertSee('href="'.self::MAP_SHORT_LINK.'"', false);
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::MAP_SHORT_LINK);
    }

    public function test_map_falls_back_to_the_venue_text_when_the_link_cannot_be_resolved(): void
    {
        $this->mapShortLinkStatus = 404;
        $gathering = $this->seedInvitationWithoutMapEmbed();

        $this->get(route('gathering.show', $gathering))
            ->assertOk()
            ->assertSee('<iframe src="https://maps.google.com/maps?q='.rawurlencode('Nhà hàng Dolphin, 119A Âu Cơ, P. Kinh Bắc, Bắc Ninh').'&amp;z=17&amp;output=embed"', false);
    }

    public function test_full_map_links_are_used_without_calling_google(): void
    {
        $gathering = $this->seedInvitationWithoutMapEmbed();

        $cases = [
            self::MAP_FULL_LINK => '21.1926709%2C106.0662127',
            'https://www.google.com/maps/@21.18,106.07,15z' => '21.18%2C106.07',
            'https://www.google.com/maps/place/Nh%C3%A0+h%C3%A0ng+Dolphin/' => rawurlencode('Nhà hàng Dolphin'),
            'https://www.google.com/maps/search/?api=1&query=Dolphin+Palace+B%E1%BA%AFc+Ninh' => rawurlencode('Dolphin Palace Bắc Ninh'),
        ];

        foreach ($cases as $link => $query) {
            $gathering->update(['map_url' => $link]);

            $this->get(route('gathering.show', $gathering))
                ->assertOk()
                ->assertSee('<iframe src="https://maps.google.com/maps?q='.$query.'&amp;z=17&amp;output=embed"', false);
        }

        Http::assertNothingSent();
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
        $guest = $gathering->guests()->create(['name' => 'Nguyễn Văn A', 'code' => 'nguyen-van-a']);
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
            ->assertSee('<div class="alert alert--ok" role="status">Cảm ơn Quý vị đã xác nhận! Toàn Nam Jsc rất hân hạnh được đón tiếp Quý vị vào 15:30 ngày 09.01.2027 tại Nhà hàng Dolphin.</div>', false);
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

    public function test_links_have_no_hoi_ngo_prefix_and_only_published_invitations_open(): void
    {
        $gathering = $this->seedInvitation();
        $guest = $gathering->guests()->create(['name' => 'Nguyễn Văn A', 'code' => 'nguyen-van-a']);

        $this->assertSame(url('/toan-nam-15-nam'), route('gathering.show', $gathering));
        $this->assertSame(url('/toan-nam-15-nam/nguyen-van-a'), route('gathering.invitation.show', [$gathering, $guest]));

        $this->get('/toan-nam-15-nam')->assertOk()->assertSee('js/anniversary-invitation.js', false);
        $this->get('/toan-nam-15-nam/nguyen-van-a')->assertOk()->assertSee('value="Nguyễn Văn A" readonly', false);

        // Trang thiệp và câu giới thiệu khi chia sẻ link không còn chữ "hội ngộ".
        foreach (['/toan-nam-15-nam', '/toan-nam-15-nam/nguyen-van-a'] as $path) {
            $html = mb_strtolower($this->get($path)->getContent());
            $this->assertStringNotContainsString('hội ngộ', $html, $path);
            $this->assertStringNotContainsString('hoi-ngo', $html, $path);
        }

        $gathering->update(['status' => 'draft']);

        $this->get('/toan-nam-15-nam')->assertNotFound();
        $this->get('/toan-nam-15-nam/nguyen-van-a')->assertNotFound();
    }

    public function test_old_hoi_ngo_links_move_permanently_to_the_new_links(): void
    {
        $gathering = $this->seedInvitation();
        $guest = $gathering->guests()->create(['name' => 'Nguyễn Văn A', 'code' => 'nguyen-van-a']);

        $this->get('/hoi-ngo/toan-nam-15-nam')
            ->assertStatus(301)
            ->assertRedirect(url('/toan-nam-15-nam'));
        $this->get('/hoi-ngo/toan-nam-15-nam/nguyen-van-a?utm_source=zalo')
            ->assertStatus(301)
            ->assertRedirect(url('/toan-nam-15-nam/nguyen-van-a?utm_source=zalo'));

        // Trang cũ còn mở trên máy khách vẫn gửi xác nhận được.
        $this->post('/hoi-ngo/toan-nam-15-nam/nguyen-van-a/xac-nhan', ['rsvp_status' => 'declined'])
            ->assertRedirect(route('gathering.invitation.show', [$gathering, $guest]));
        $this->assertSame('declined', $guest->refresh()->rsvp_status);
    }

    public function test_reunion_pages_still_open_at_their_slug(): void
    {
        $this->seedInvitation();
        $reunion = \App\Models\Reunion::query()->create([
            'school_name' => 'THPT Thử Nghiệm',
            'class_name' => '12A1',
            'graduation_year' => '2001',
            'status' => 'published',
        ]);

        $this->get('/'.$reunion->slug)->assertOk()->assertSee('THPT Thử Nghiệm');
        $this->get('/khong-co-thiep-nao')->assertNotFound();
    }

    public function test_slugs_never_collide_with_system_paths_or_reunions(): void
    {
        $reunion = \App\Models\Reunion::query()->create(['school_name' => 'Trùng', 'class_name' => 'Tên', 'graduation_year' => '2026']);

        // Tự sinh slug: tránh slug hệ thống và slug thiệp họp lớp.
        $this->assertSame('admin-2', Gathering::query()->create(['title' => 'Admin'])->slug);
        $this->assertSame($reunion->slug.'-2', Gathering::query()->create(['title' => $reunion->slug])->slug);

        // Nhập tay trong admin: báo lỗi.
        $gathering = $this->seedInvitation();
        $this->actingAs(User::factory()->create(['email' => User::SUPER_ADMIN_EMAIL]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        foreach (['admin', 'hoi-ngo', 'images', $reunion->slug, 'admin-2'] as $slug) {
            Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
                ->fillForm(['slug' => $slug])
                ->call('save')
                ->assertHasFormErrors(['slug']);
        }

        Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
            ->fillForm(['slug' => 'toan-nam-15-nam'])
            ->call('save')
            ->assertHasNoFormErrors();

        // Thiệp họp lớp tự sinh slug cũng tránh slug thiệp sự kiện đã có.
        $this->assertSame('toan-nam-15-nam-1', \App\Models\Reunion::query()->create(['school_name' => 'Toan', 'class_name' => 'Nam', 'graduation_year' => '15 nam'])->slug);
    }
}
