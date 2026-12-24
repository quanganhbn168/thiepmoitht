<?php

namespace Tests\Feature;

use App\Filament\Resources\GatheringResource\Pages\EditGathering;
use App\Filament\Resources\GatheringResource\RelationManagers\GuestsRelationManager;
use App\Models\Gathering;
use App\Models\GatheringGuest;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class GuestLinkCodeTest extends TestCase
{
    use RefreshDatabase;

    private const RANDOM = '-(?=[a-z]*\d)[2-9a-hjkmnp-z]{6}';

    private Gathering $gathering;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gathering = Gathering::query()->create([
            'slug' => 'thiep', 'title' => 'Thiệp', 'status' => 'published', 'is_active' => true,
        ]);
    }

    public function test_new_guest_link_cannot_be_opened_or_answered_by_guessing_the_name(): void
    {
        $guest = $this->gathering->guests()->create(['name' => 'Nguyễn Văn An']);

        $this->assertMatchesRegularExpression('/^nguyen-van-an'.self::RANDOM.'$/', $guest->code);
        $this->get($this->gathering->publicUrl($guest))->assertOk();
        $this->get('/thiep/nguyen-van-an')->assertNotFound();
        $this->post('/thiep/nguyen-van-an/xac-nhan', ['rsvp_status' => 'declined'])->assertNotFound();
        $this->assertSame('pending', $guest->refresh()->rsvp_status);

        $codes = collect(range(1, 50))->map(fn () => $this->gathering->guests()->create(['name' => 'An'])->code);
        $this->assertCount(50, $codes->unique());
    }

    public function test_link_stays_the_same_when_the_guest_is_renamed_or_answers(): void
    {
        $guest = $this->gathering->guests()->create(['name' => 'An']);
        $code = $guest->code;

        $guest->update(['name' => 'Bình', 'rsvp_status' => 'attending']);

        $this->assertSame($code, $guest->refresh()->code);
    }

    public function test_payment_note_leaves_out_only_the_random_part(): void
    {
        $guest = $this->gathering->guests()->create(['name' => 'Lê Thị Khuyên']);

        $this->assertSame('le-thi-khuyen', $guest->paymentCode());
        // Mã kiểu cũ giữ nguyên, kể cả khi chữ cuối dài đúng 6 ký tự hoặc có số thứ tự.
        $this->assertSame('le-thi-khuyen', (new GatheringGuest(['code' => 'le-thi-khuyen']))->paymentCode());
        $this->assertSame('an-2', (new GatheringGuest(['code' => 'an-2']))->paymentCode());
    }

    public function test_admin_form_creates_a_random_code_when_left_blank(): void
    {
        $this->actingAs(User::factory()->create(['email' => User::SUPER_ADMIN_EMAIL]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(GuestsRelationManager::class, ['ownerRecord' => $this->gathering, 'pageClass' => EditGathering::class])
            ->callTableAction('create', data: ['name' => 'Trần Bình', 'guest_count' => 1])
            ->assertHasNoTableActionErrors();

        $this->assertMatchesRegularExpression('/^tran-binh'.self::RANDOM.'$/', $this->gathering->guests()->sole()->code);
    }

    public function test_command_changes_old_codes_but_keeps_used_ones_and_backs_them_up(): void
    {
        Storage::fake('local');
        $old = $this->gathering->guests()->create(['name' => 'An', 'code' => 'an', 'rsvp_status' => 'attending']);
        $used = $this->gathering->guests()->create(['name' => 'Bình', 'code' => 'binh']);
        $new = $this->gathering->guests()->create(['name' => 'Cường']);
        $newCode = $new->code;
        $other = Gathering::query()->create(['slug' => 'khac', 'title' => 'Khác'])->guests()->create(['name' => 'An', 'code' => 'an']);

        $this->artisan('gatherings:randomize-guest-codes', ['slug' => 'thiep', '--keep' => ['binh']])->assertSuccessful();
        $this->assertSame('an', $old->refresh()->code);

        // Gõ sai mã cần giữ thì dừng, không đổi ai.
        $this->artisan('gatherings:randomize-guest-codes', ['slug' => 'thiep', '--keep' => ['bin'], '--apply' => true])->assertFailed();
        $this->assertSame('an', $old->refresh()->code);

        $this->artisan('gatherings:randomize-guest-codes', ['slug' => 'thiep', '--keep' => ['binh'], '--apply' => true])->assertSuccessful();
        $this->assertMatchesRegularExpression('/^an'.self::RANDOM.'$/', $old->refresh()->code);
        $this->assertSame('attending', $old->rsvp_status);
        $this->assertSame('binh', $used->refresh()->code);
        $this->assertSame($newCode, $new->refresh()->code);
        $this->assertSame('an', $other->refresh()->code);

        $files = Storage::disk('local')->files('guest-codes');
        $this->assertCount(1, $files);
        $this->assertSame('an', json_decode(Storage::disk('local')->get($files[0]), true)[$old->id]);
    }
}
