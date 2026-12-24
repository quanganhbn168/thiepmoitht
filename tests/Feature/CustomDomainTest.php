<?php

namespace Tests\Feature;

use App\Filament\Customer\Resources\GatheringResource\Pages\EditGathering as CustomerEditGathering;
use App\Filament\Resources\GatheringResource\Pages\EditGathering;
use App\Filament\Resources\GatheringResource\Pages\ListGatherings;
use App\Filament\Resources\GatheringResource\RelationManagers\GuestsRelationManager;
use App\Models\CustomDomain;
use App\Models\Gathering;
use App\Models\User;
use App\Support\DnsResolver;
use App\Support\InvitationQr;
use Database\Seeders\ToanNamAnniversarySeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class CustomDomainTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = '15nam.cokhitoannam.com';

    private const SERVER_IP = '203.0.113.10';

    /** @var array<string, list<string>> Bản ghi DNS giả: tên miền → IPv4. */
    private array $dnsRecords = [];

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(['maps.app.goo.gl/*' => Http::response('', 404)]);

        config([
            'custom_domains.target' => 'thiepmoitht.test',
            'custom_domains.server_ips' => [],
            'custom_domains.scheme' => 'https',
        ]);

        $this->dnsRecords = ['thiepmoitht.test' => [self::SERVER_IP]];
        $records = &$this->dnsRecords;
        $this->app->instance(DnsResolver::class, new class($records) extends DnsResolver
        {
            /** @param array<string, list<string>> $records */
            public function __construct(private array &$records)
            {
            }

            public function ipv4(string $host): array
            {
                return $this->records[$host] ?? [];
            }
        });
    }

    private function seedInvitation(?string $host = self::HOST, bool $verified = false): Gathering
    {
        $this->seed(ToanNamAnniversarySeeder::class);
        $gathering = Gathering::query()->where('slug', ToanNamAnniversarySeeder::SLUG)->sole();

        if ($host !== null) {
            $gathering->customDomain()->create([
                'host' => $host,
                'verified_at' => $verified ? now() : null,
            ]);
        }

        return $gathering->refresh();
    }

    private function actingAsAdmin(): void
    {
        $this->actingAs(User::factory()->create(['email' => User::SUPER_ADMIN_EMAIL]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function onDomain(string $path = '/'): string
    {
        return 'http://'.self::HOST.$path;
    }

    public function test_host_is_normalized_from_a_pasted_link(): void
    {
        $gathering = $this->seedInvitation('  https://15NAM.CoKhiToanNam.com:443/hoi-ngo?x=1 ');

        $this->assertSame(self::HOST, $gathering->customDomain->host);
    }

    public function test_custom_domain_root_serves_the_shared_invitation_with_short_links(): void
    {
        $this->seedInvitation();

        $response = $this->get($this->onDomain('/'))->assertOk();

        $response->assertSee('js/anniversary-invitation.js', false);
        $response->assertSee('action="https://'.self::HOST.'/xac-nhan"', false);
        $response->assertSee('<link rel="canonical" href="https://'.self::HOST.'">', false);
        $response->assertDontSee('/hoi-ngo/', false);
    }

    public function test_custom_domain_serves_personal_links_at_the_guest_code(): void
    {
        $gathering = $this->seedInvitation();
        $guest = $gathering->guests()->create(['name' => 'Nguyễn Văn A', 'code' => 'nguyen-van-a']);

        $this->get($this->onDomain('/'.$guest->code))
            ->assertOk()
            ->assertSee('value="Nguyễn Văn A" readonly', false)
            ->assertSee('action="https://'.self::HOST.'/'.$guest->code.'/xac-nhan"', false);

        $this->get($this->onDomain('/khong-co-khach-nay'))->assertNotFound();
    }

    public function test_rsvp_on_the_custom_domain_stays_on_the_custom_domain(): void
    {
        $gathering = $this->seedInvitation();

        $response = $this->post($this->onDomain('/xac-nhan'), [
            'name' => 'Trần Thị B',
            'organization' => 'Công ty B',
            'rsvp_status' => 'attending',
            'guest_count' => 2,
        ]);

        // Link riêng có đuôi ngẫu nhiên nên lấy từ khách vừa tạo.
        $guest = $gathering->guests()->sole();
        $this->assertStringStartsWith('tran-thi-b-', $guest->code);
        $response->assertRedirect('https://'.self::HOST.'/'.$guest->code);
        $this->assertSame(['Trần Thị B', 'Công ty B', 'attending', 2], [$guest->name, $guest->organization, $guest->rsvp_status, (int) $guest->guest_count]);

        $this->post($this->onDomain('/'.$guest->code.'/xac-nhan'), ['rsvp_status' => 'declined'])
            ->assertRedirect('https://'.self::HOST.'/'.$guest->code);
        $this->assertSame('declined', $guest->refresh()->rsvp_status);
    }

    public function test_form_errors_return_to_a_page_that_still_opens_on_the_custom_domain(): void
    {
        $this->seedInvitation();

        $this->get($this->onDomain('/'))->assertOk();
        $back = $this->post($this->onDomain('/xac-nhan'), ['rsvp_status' => 'attending'])
            ->assertSessionHasErrors('name')
            ->headers->get('Location');

        $this->assertSame('https://'.self::HOST.'/', $back);
        $this->get($back)->assertOk()->assertSee('js/anniversary-invitation.js', false);

        // Lỗi ở link riêng cũng quay về đúng link riêng dạng ngắn.
        $this->get($this->onDomain('/nguyen-van-a'))->assertNotFound();
        $guest = Gathering::query()->sole()->guests()->create(['name' => 'Nguyễn Văn A', 'code' => 'nguyen-van-a']);
        $this->get($this->onDomain('/'.$guest->code))->assertOk();
        $this->post($this->onDomain('/'.$guest->code.'/xac-nhan'), ['rsvp_status' => 'khong-hop-le'])
            ->assertSessionHasErrors('rsvp_status')
            ->assertRedirect('https://'.self::HOST.'/nguyen-van-a');
    }

    public function test_custom_domain_only_opens_its_own_invitation(): void
    {
        $this->seedInvitation();
        $other = Gathering::query()->create([
            'title' => 'Thiệp khác',
            'slug' => 'thiep-khac',
            'status' => 'published',
            'is_active' => true,
        ]);

        // Thiệp khác vẫn mở được trên tên miền hệ thống, nhưng không mở được qua tên miền của Toàn Nam.
        $this->get(route('gathering.show', $other))->assertOk();
        $this->get($this->onDomain('/hoi-ngo/thiep-khac'))->assertNotFound();
        $this->get($this->onDomain('/thiep-khac'))->assertNotFound();

        foreach (['/admin', '/admin/login', '/login', '/dashboard', '/tai-khoan/login', '/custom-domains/tls-check?domain='.self::HOST] as $path) {
            $this->get($this->onDomain($path))->assertNotFound();
        }
    }

    public function test_unknown_hosts_get_404_for_every_path(): void
    {
        $this->seedInvitation();

        foreach (['/', '/admin/login', '/hoi-ngo/'.ToanNamAnniversarySeeder::SLUG] as $path) {
            $this->get('http://ten-mien-la.example.com'.$path)->assertNotFound();
        }
    }

    public function test_unpublished_invitation_is_not_served_on_its_domain(): void
    {
        $gathering = $this->seedInvitation();
        $gathering->update(['status' => 'draft']);

        $this->get($this->onDomain('/'))->assertNotFound();
    }

    public function test_system_domain_links_are_unchanged_after_a_custom_domain_request(): void
    {
        $gathering = $this->seedInvitation();
        $mainUrl = route('gathering.show', $gathering);

        $this->get($this->onDomain('/'))->assertOk();

        // Cùng tiến trình: request sau trên tên miền hệ thống không được giữ cách rút gọn link của request trước.
        $this->get($mainUrl)
            ->assertOk()
            ->assertSee('<link rel="canonical" href="'.$mainUrl.'">', false)
            ->assertSee('action="'.route('gathering.shared-rsvp.store', $gathering).'"', false);
        $this->assertSame(url('/'.ToanNamAnniversarySeeder::SLUG), $mainUrl);
    }

    public function test_public_links_switch_to_the_custom_domain_only_after_verification(): void
    {
        $gathering = $this->seedInvitation();
        $guest = $gathering->guests()->create(['name' => 'Nguyễn Văn A', 'code' => 'nguyen-van-a']);
        $mainUrl = route('gathering.show', $gathering);

        $this->assertSame($mainUrl, $gathering->publicUrl());

        $gathering->customDomain->update(['verified_at' => now()]);
        $gathering->refresh();

        $this->assertSame('https://'.self::HOST.'/', $gathering->publicUrl());
        $this->assertSame('https://'.self::HOST.'/nguyen-van-a', $gathering->publicUrl($guest));

        // Mở bằng link hệ thống: canonical và QR in trên thiệp trỏ về tên miền riêng, form vẫn gửi về trang đang mở.
        $this->get($mainUrl)
            ->assertOk()
            ->assertSee('<link rel="canonical" href="https://'.self::HOST.'/">', false)
            ->assertSee(InvitationQr::inlineSvg('https://'.self::HOST.'/'), false)
            ->assertSee('action="'.route('gathering.shared-rsvp.store', $gathering).'"', false);
    }

    public function test_tls_check_only_allows_registered_domains(): void
    {
        $this->seedInvitation();
        $check = fn (string $domain) => $this->get(route('custom-domains.tls-check', ['domain' => $domain]));

        $check(self::HOST)->assertOk();
        $check('HTTPS://15Nam.CoKhiToanNam.com/')->assertOk();
        $check('khac.cokhitoannam.com')->assertNotFound();
        $check('')->assertNotFound();
    }

    public function test_admin_sets_and_removes_the_custom_domain(): void
    {
        $gathering = $this->seedInvitation(host: null);
        $this->actingAsAdmin();

        Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
            ->fillForm(['customDomain' => ['host' => 'https://15NAM.cokhitoannam.com/']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(self::HOST, $gathering->refresh()->customDomain?->host);

        Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
            ->assertFormSet(['customDomain.host' => self::HOST])
            ->fillForm(['customDomain' => ['host' => '']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(0, CustomDomain::query()->count());
    }

    public function test_admin_rejects_invalid_duplicate_and_system_domains(): void
    {
        $gathering = $this->seedInvitation(host: null);
        Gathering::query()->create(['title' => 'Thiệp khác', 'slug' => 'thiep-khac'])
            ->customDomain()->create(['host' => 'da-co.example.com']);
        $this->actingAsAdmin();

        $systemHost = (string) parse_url(config('app.url'), PHP_URL_HOST);

        foreach (['khong-hop-le', 'abc .com', 'https://DA-CO.example.com', $systemHost] as $host) {
            Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
                ->fillForm(['customDomain' => ['host' => $host]])
                ->call('save')
                ->assertHasFormErrors(['customDomain.host']);
        }

        $this->assertNull($gathering->refresh()->customDomain);
    }

    public function test_admin_check_verifies_dns_and_qr_then_uses_the_custom_domain(): void
    {
        $gathering = $this->seedInvitation();
        $this->actingAsAdmin();

        // Chưa trỏ DNS: báo lỗi, QR vẫn trỏ link hệ thống.
        Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
            ->callAction('verify_custom_domain')
            ->assertNotified('Tên miền '.self::HOST.' chưa trỏ đúng');
        $this->assertNull($gathering->customDomain()->first()->verified_at);
        $this->assertStringContainsString('Chưa tìm thấy bản ghi DNS', $gathering->customDomain()->first()->last_check_message);

        // Trỏ nhầm máy chủ khác.
        $this->dnsRecords[self::HOST] = ['198.51.100.7'];
        Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
            ->callAction('verify_custom_domain')
            ->assertNotified('Tên miền '.self::HOST.' chưa trỏ đúng');
        $this->assertStringContainsString('198.51.100.7', $gathering->customDomain()->first()->last_check_message);
        $this->assertNull($gathering->customDomain()->first()->verified_at);

        Livewire::test(ListGatherings::class)
            ->callTableAction('download_qr', $gathering)
            ->assertFileDownloaded('qr-toan-nam-15-nam.png', InvitationQr::png(route('gathering.show', $gathering)), 'image/png');

        // Trỏ đúng: đạt, từ giờ QR chung và QR riêng đều dùng tên miền của khách.
        $this->dnsRecords[self::HOST] = [self::SERVER_IP];
        Livewire::test(EditGathering::class, ['record' => $gathering->getRouteKey()])
            ->callAction('verify_custom_domain')
            ->assertNotified('Tên miền '.self::HOST.' đã trỏ đúng');
        $this->assertNotNull($gathering->customDomain()->first()->verified_at);

        Livewire::test(ListGatherings::class)
            ->callTableAction('download_qr', $gathering)
            ->assertFileDownloaded('qr-toan-nam-15-nam.png', InvitationQr::png('https://'.self::HOST.'/'), 'image/png');

        $guest = $gathering->guests()->create(['name' => 'Nguyễn Văn A', 'code' => 'nguyen-van-a']);
        Livewire::test(GuestsRelationManager::class, ['ownerRecord' => $gathering->refresh(), 'pageClass' => EditGathering::class])
            ->callTableAction('download_guest_qr', $guest)
            ->assertFileDownloaded('qr-toan-nam-15-nam-nguyen-van-a.png', InvitationQr::png('https://'.self::HOST.'/nguyen-van-a'), 'image/png');

        // Đổi sang tên miền khác thì phải kiểm tra lại từ đầu.
        $gathering->customDomain()->first()->update(['host' => 'khac.cokhitoannam.com']);
        $this->assertNull($gathering->customDomain()->first()->verified_at);
    }

    public function test_customers_cannot_see_or_change_the_custom_domain(): void
    {
        $gathering = $this->seedInvitation();
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $gathering->update(['user_id' => $customer->id]);
        $this->actingAs($customer);
        Filament::setCurrentPanel(Filament::getPanel('customer'));

        Livewire::test(CustomerEditGathering::class, ['record' => $gathering->getRouteKey()])
            ->assertOk()
            ->assertDontSee('Tên miền riêng')
            ->assertActionHidden('verify_custom_domain')
            // Kể cả gửi thẳng dữ liệu (không qua giao diện) cũng không đổi được tên miền.
            ->fillForm(['title' => 'Tên mới', 'customDomain' => ['host' => 'cuop.example.com']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Tên mới', $gathering->refresh()->title);
        $this->assertSame([self::HOST], CustomDomain::query()->pluck('host')->all());
    }
}
