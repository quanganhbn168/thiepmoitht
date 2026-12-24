<?php

namespace App\Models;

use App\Contracts\HasCustomDomain;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Gathering extends Model implements HasCustomDomain, HasMedia
{
    use HasFactory, InteractsWithMedia;

    /**
     * Thiệp nằm ngay sau tên miền (/{slug}), nên slug không được trùng đường dẫn của hệ thống
     * hay thư mục tĩnh trong public/.
     */
    public const RESERVED_SLUGS = [
        'admin', 'tai-khoan', 'thiep-cuoi', 'hoi-ngo', 'dashboard', 'login', 'logout', 'register',
        'profile', 'payment', 'api', 'livewire', 'filament', 'storage', 'build', 'images', 'js',
        'css', 'fonts', 'vendor', 'up', 'custom-domains', 'forgot-password', 'reset-password',
        'verify-email', 'confirm-password', 'email', 'password',
    ];

    protected $guarded = [];

    /**
     * Mẫu slug cho route: chữ thường-gạch-nối, trừ các slug hệ thống ở trên.
     */
    public static function slugRoutePattern(): string
    {
        $reserved = implode('|', array_map(fn (string $slug): string => preg_quote($slug, '/'), self::RESERVED_SLUGS));

        return '(?!(?:'.$reserved.')(?![a-z0-9-]))[a-z0-9]+(?:-[a-z0-9]+)*';
    }

    /**
     * Slug đã bị dùng: slug hệ thống, thiệp họp lớp (cũng nằm ở /{slug}) hoặc thiệp sự kiện khác.
     */
    public static function slugIsTaken(string $slug, ?int $ignoreId = null): bool
    {
        return in_array($slug, self::RESERVED_SLUGS, true)
            || Reunion::query()->where('slug', $slug)->exists()
            || static::query()->where('slug', $slug)->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->exists();
    }

    protected $casts = [
        'event_date' => 'date',
        'event_time' => 'datetime',
        'content' => 'array',
        'is_active' => 'boolean',
        'can_share' => 'boolean',
    ];

    public function template(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function guests(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(GatheringGuest::class);
    }

    public function guestGroups(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(GatheringGuestGroup::class);
    }

    /**
     * Số liệu khách mời, dùng chung cho trang chủ của khách, trang khách mời và các tab lọc.
     *
     * @return array{total: int, sent: int, unsent: int, attending: int, people: int, declined: int, review: int}
     */
    public function guestStats(): array
    {
        $row = $this->guests()->toBase()->selectRaw(<<<'SQL'
            count(*) as total,
            sum(case when invited_at is not null then 1 else 0 end) as sent,
            sum(case when invited_at is null and rsvp_status = 'pending' then 1 else 0 end) as unsent,
            sum(case when rsvp_status = 'attending' then 1 else 0 end) as attending,
            sum(case when rsvp_status = 'attending' then guest_count else 0 end) as people,
            sum(case when rsvp_status = 'declined' then 1 else 0 end) as declined,
            sum(case when review_note is not null then 1 else 0 end) as review
            SQL)->first();

        return array_map(intval(...), (array) $row);
    }

    public function isPublic(): bool
    {
        return $this->status === 'published' && $this->is_active;
    }

    public function customDomain(): MorphOne
    {
        return $this->morphOne(CustomDomain::class, 'domainable');
    }

    public function customDomainBasePath(): string
    {
        return '/'.$this->slug;
    }

    /**
     * Link công khai để in QR, chia sẻ, làm canonical: dùng tên miền riêng khi DNS đã được
     * kiểm tra trỏ đúng, còn không thì dùng link trên tên miền hệ thống.
     */
    public function publicUrl(?GatheringGuest $guest = null): string
    {
        [$name, $parameters] = $guest
            ? ['gathering.invitation.show', ['gathering' => $this->slug, 'guest' => $guest->code]]
            : ['gathering.show', ['gathering' => $this->slug]];

        $domain = $this->customDomain;

        if ($domain?->isVerified()) {
            return $domain->urlFor(route($name, $parameters, false), $this->customDomainBasePath());
        }

        return route($name, $parameters);
    }

    /**
     * Lời mời soạn sẵn kèm link riêng của khách, để dán vào Zalo/tin nhắn.
     */
    public function invitationMessage(GatheringGuest $guest): string
    {
        $greeting = rtrim(trim((string) $guest->greeting) ?: 'Kính gửi '.$guest->name, " ,.\n");

        return $greeting.",\nTrân trọng kính mời tham dự: ".$this->title.".\nThiệp mời riêng: ".$this->publicUrl($guest);
    }

    public function getCoverUrl(): ?string
    {
        return $this->getFirstMediaUrl('cover')
            ?: asset('images/gathering/gathering-cheers-hero.png');
    }

    public function getShareUrl(): ?string
    {
        return $this->getFirstMediaUrl('share') ?: $this->getCoverUrl();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')->useDisk('public')->singleFile();
        $this->addMediaCollection('share')->useDisk('public')->singleFile();
        $this->addMediaCollection('payment_qr')->useDisk('public')->singleFile();
        $this->addMediaCollection('invite_qr')->useDisk('public')->singleFile();
        $this->addMediaCollection('gallery')->useDisk('public');
    }

    protected static function booted(): void
    {
        static::creating(function (Gathering $gathering): void {
            $gathering->status ??= 'draft';
        });

        static::saving(function (Gathering $gathering): void {
            if (filled($gathering->slug)) {
                return;
            }

            $base = Str::slug($gathering->title ?: 'su-kien');
            $base = $base ?: 'su-kien';
            $slug = $base;
            $suffix = 2;

            while (static::slugIsTaken($slug, $gathering->exists ? $gathering->id : null)) {
                $slug = $base . '-' . $suffix++;
            }

            $gathering->slug = $slug;
        });
    }
}
