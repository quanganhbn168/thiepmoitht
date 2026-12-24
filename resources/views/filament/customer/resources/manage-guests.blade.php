<x-filament-panels::page>
    <style>
        .khach-moi [data-no-filter] .fi-btn-badge-ctn { display: none; }
        .khach-moi .fi-ta-header-toolbar .fi-btn { white-space: nowrap; }
        .khach-moi .fi-ta-text-item-icon { flex-shrink: 0; }
        .khach-moi .fi-ta-page-checkbox { margin-block: .5rem; }
        .khach-moi .fi-ta-header, .khach-moi .fi-ta-header-toolbar { padding-block: .75rem; }
        @media (min-width: 768px) {
            /* Ô tìm kiếm và nút thêm khách nằm chung một hàng. */
            .khach-moi .fi-ta-header-ctn { display: flex; flex-direction: row-reverse; align-items: center; }
            .khach-moi .fi-ta-header-ctn > * { border-top-width: 0 !important; }
            .khach-moi .fi-ta-header-toolbar { flex: 1; justify-content: flex-start; }
            .khach-moi .fi-ta-header-toolbar > .ms-auto { margin-inline-start: 0; }
            .khach-moi .fi-ta-search-field { width: 20rem; }
        }
    </style>

    @unless ($this->gathering()->isPublic())
        <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="warning" compact>
            <x-slot name="heading">Thiệp chưa mở, khách bấm link sẽ không xem được</x-slot>
            Vào “Nội dung thiệp”, mục “Hiển thị &amp; chia sẻ”, chọn “Đã xuất bản” rồi lưu trước khi gửi.
        </x-filament::section>
    @endunless

    <div wire:poll.30s.visible data-guest-stats>
        <x-filament::section compact>
            @include('filament.customer.components.guest-progress', ['stats' => $this->gathering()->guestStats()])
        </x-filament::section>
    </div>

    <div class="khach-moi">
        @livewire(
            \App\Filament\Resources\GatheringResource\RelationManagers\GuestsRelationManager::class,
            ['ownerRecord' => $this->getRecord(), 'pageClass' => static::class],
            key('guests')
        )
    </div>
</x-filament-panels::page>
