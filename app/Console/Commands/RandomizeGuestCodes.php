<?php

namespace App\Console\Commands;

use App\Models\Gathering;
use App\Models\GatheringGuest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Đổi mã link cũ (chỉ gồm tên, đoán được) sang mã có đuôi ngẫu nhiên. Link cũ sẽ hết hiệu lực,
 * nên chỉ chạy cho thiệp chưa gửi link, và giữ lại những mã đã có người dùng bằng --keep.
 */
class RandomizeGuestCodes extends Command
{
    protected $signature = 'gatherings:randomize-guest-codes
        {slug : Slug của thiệp}
        {--keep=* : Mã link giữ nguyên (lặp lại được nhiều lần)}
        {--apply : Đổi thật; không có thì chỉ xem trước}';

    protected $description = 'Đổi mã link khách mời của một thiệp sang mã có đuôi ngẫu nhiên';

    public function handle(): int
    {
        $gathering = Gathering::query()->where('slug', $this->argument('slug'))->first();

        if (! $gathering) {
            $this->error('Không tìm thấy thiệp.');

            return self::FAILURE;
        }

        $guests = $gathering->guests()->orderBy('id')->get();
        $unknown = array_diff($this->option('keep'), $guests->pluck('code')->all());

        if ($unknown !== []) {
            $this->error('Mã cần giữ không có trong thiệp: '.implode(', ', $unknown));

            return self::FAILURE;
        }

        $targets = $guests->reject(fn (GatheringGuest $guest): bool => $guest->hasRandomCode()
            || in_array($guest->code, $this->option('keep'), true));

        $this->line('Đổi '.$targets->count().' / '.$guests->count().' khách, giữ nguyên '.($guests->count() - $targets->count()).'.');

        if (! $this->option('apply')) {
            $this->line('Mới chỉ xem trước. Thêm --apply để đổi thật.');

            return self::SUCCESS;
        }

        // Lưu mã cũ trước khi đổi, để còn khôi phục được.
        $backup = 'guest-codes/'.$gathering->slug.'-'.now()->format('Ymd-His').'.json';

        if (! Storage::disk('local')->put($backup, $guests->pluck('code', 'id')->toJson())) {
            $this->error('Không lưu được bản sao mã cũ nên chưa đổi gì.');

            return self::FAILURE;
        }

        DB::transaction(fn () => $targets->each(fn (GatheringGuest $guest) => $guest->update(['code' => null])));

        $this->info('Đã đổi xong. Mã cũ lưu ở: '.Storage::disk('local')->path($backup));

        return self::SUCCESS;
    }
}
