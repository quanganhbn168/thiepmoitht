<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class GatheringGuest extends Model
{
    use HasFactory;

    /** Bỏ các ký tự dễ nhầm khi đọc hoặc gõ lại: 0/o, 1/i/l. */
    private const CODE_ALPHABET = '23456789abcdefghjkmnpqrstuvwxyz';

    private const CODE_SUFFIX_LENGTH = 6;

    private const CODE_SUFFIX_PATTERN = '/-(?=[a-z]*\d)[2-9a-hjkmnp-z]{6}$/';

    protected $guarded = [];

    protected $casts = [
        'responded_at' => 'datetime',
        'invited_at' => 'datetime',
    ];

    /**
     * Khách chưa được gửi thiệp và cũng chưa phản hồi. Người tự xác nhận ở link chung không cần gửi nữa.
     */
    public function scopeAwaitingInvitation(Builder $query): void
    {
        $query->whereNull('invited_at')->where('rsvp_status', 'pending');
    }

    public function gathering(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Gathering::class);
    }

    public function group(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(GatheringGuestGroup::class, 'guest_group_id');
    }

    protected static function booted(): void
    {
        static::saving(function (GatheringGuest $guest): void {
            if (filled($guest->code)) {
                return;
            }

            // Tên để khách nhận ra link của mình; phần ngẫu nhiên để không ai đoán tên mà mở
            // hay xác nhận thay được.
            $base = Str::limit(Str::slug($guest->name ?: ''), 200, '') ?: 'khach-moi';

            do {
                $code = $base.'-'.static::randomCodeSuffix();
            } while (static::query()
                ->where('gathering_id', $guest->gathering_id)
                ->where('code', $code)
                ->exists());

            $guest->code = $code;
        });
    }

    /**
     * Luôn có ít nhất một chữ số, để không trùng với chữ thật trong tên (vd "khuyen") khi cần tách ra.
     */
    private static function randomCodeSuffix(): string
    {
        do {
            $suffix = '';

            for ($i = 0; $i < self::CODE_SUFFIX_LENGTH; $i++) {
                $suffix .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (preg_match('/\d/', $suffix) !== 1);

        return $suffix;
    }

    public function hasRandomCode(): bool
    {
        return preg_match(self::CODE_SUFFIX_PATTERN, (string) $this->code) === 1;
    }

    /**
     * Phần ghi trong nội dung chuyển khoản: bỏ đuôi ngẫu nhiên vì VietQR chỉ nhận 25 ký tự
     * và link riêng không nên nằm trong sao kê ngân hàng.
     */
    public function paymentCode(): string
    {
        return (string) preg_replace(self::CODE_SUFFIX_PATTERN, '', (string) $this->code);
    }
}
