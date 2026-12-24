{{-- Bố cục dùng style inline: CSS dựng sẵn của Filament không có đủ mọi class Tailwind. --}}
<x-filament-panels::page>
    @unless ($this->isPublic())
        <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="warning">
            <x-slot name="heading">Thiệp chưa xuất bản</x-slot>
            Khách bấm vào link lúc này sẽ không mở được. Vào “Sửa nội dung thiệp”, tab “Trạng thái &amp; SEO” để xuất bản trước khi gửi.
        </x-filament::section>
    @endunless

    <div wire:poll.15s data-guest-stats style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px">
        @foreach ($this->getStats() as $label => $value)
            <x-filament::section compact>
                <div style="font-size:.875rem;opacity:.7">{{ $label }}</div>
                <div style="font-size:1.75rem;font-weight:700;line-height:1.3">{{ $value }}</div>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section compact>
        <strong>Cách gửi:</strong> bấm “Nhập danh sách nhanh” để dán tên khách, rồi bấm “Copy lời mời” ở từng người và dán vào Zalo. Copy xong khách đó tự chuyển sang “Đã gửi”; copy nhầm thì bấm dấu ba chấm để bỏ đánh dấu. Mỗi người có một link riêng, đừng gửi nhầm link của người khác.
        <br><strong>Nhóm khách:</strong> bấm hình cái phễu để lọc theo nhóm; tích nhiều khách rồi chọn “Chuyển nhóm” để xếp nhóm một lượt. Dòng có dấu ⚠ là khách nên xem lại tên hoặc thông tin trước khi gửi; ghi chú này khách không nhìn thấy.
    </x-filament::section>

    @livewire(
        \App\Filament\Resources\GatheringResource\RelationManagers\GuestsRelationManager::class,
        ['ownerRecord' => $this->getRecord(), 'pageClass' => static::class],
        key('guests')
    )
</x-filament-panels::page>
