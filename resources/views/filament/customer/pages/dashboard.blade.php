{{-- Style inline: CSS dựng sẵn của Filament không có đủ mọi class Tailwind. --}}
@php
    $gatherings = $this->getGatherings();
    $weddings = $this->getWeddings();
@endphp
<x-filament-panels::page>
    @foreach ($gatherings as $gathering)
        <x-filament::section>
            <div style="display:grid;gap:20px">
                <div>
                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px">
                        <h2 style="font-size:1.25rem;font-weight:700;line-height:1.35">{{ $gathering->title }}</h2>
                        <x-filament::badge :color="$gathering->isPublic() ? 'success' : 'gray'">{{ $gathering->isPublic() ? 'Đang mở' : 'Chưa mở' }}</x-filament::badge>
                    </div>
                    <p style="margin-top:4px;font-size:.875rem;color:#6b7280">
                        {{ implode(' · ', array_filter([$gathering->event_time?->format('H:i d/m/Y') ?? $gathering->event_date?->format('d/m/Y') ?? 'Chưa chốt thời gian', $gathering->venue_name])) }}
                    </p>
                </div>

                @include('filament.customer.components.guest-progress', ['stats' => $gathering->guestStats()])

                <div style="display:flex;flex-wrap:wrap;gap:10px">
                    <x-filament::button tag="a" :href="$this->gatheringUrl('guests', $gathering)" icon="heroicon-o-paper-airplane">Gửi thiệp cho khách</x-filament::button>
                    <x-filament::button tag="a" color="gray" :href="$this->gatheringUrl('edit', $gathering)" icon="heroicon-o-pencil-square">Sửa thiệp</x-filament::button>
                    @if ($gathering->isPublic())
                        <x-filament::button tag="a" color="gray" :href="$gathering->publicUrl()" target="_blank" icon="heroicon-o-arrow-top-right-on-square">Xem thiệp</x-filament::button>
                    @endif
                </div>
            </div>
        </x-filament::section>
    @endforeach

    @foreach ($weddings as $wedding)
        <x-filament::section>
            <div style="display:grid;gap:16px">
                <div>
                    <h2 style="font-size:1.25rem;font-weight:700;line-height:1.35">Thiệp cưới {{ $wedding->groom_name }} &amp; {{ $wedding->bride_name }}</h2>
                    <p style="margin-top:4px;font-size:.875rem;color:#6b7280">{{ $wedding->event_time?->format('H:i d/m/Y') ?? $wedding->event_date?->format('d/m/Y') ?? 'Chưa chốt thời gian' }}</p>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:10px">
                    <x-filament::button tag="a" :href="$this->weddingUrl('edit', $wedding)" icon="heroicon-o-pencil-square">Sửa thiệp</x-filament::button>
                    @if ($wedding->status === 'published' && $wedding->is_active)
                        <x-filament::button tag="a" color="gray" :href="route('wedding.show', ['wedding' => $wedding->slug])" target="_blank" icon="heroicon-o-arrow-top-right-on-square">Xem thiệp</x-filament::button>
                    @endif
                </div>
            </div>
        </x-filament::section>
    @endforeach

    {{-- Hết lượt vẫn để nút: bấm vào sẽ báo đã tới giới hạn và cách liên hệ. --}}
    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px 20px;font-size:.875rem">
        <span style="color:#6b7280">{{ $gatherings->isEmpty() && $weddings->isEmpty() ? 'Chưa có thiệp nào. Bắt đầu tạo:' : 'Tạo thêm thiệp:' }}</span>
        <x-filament::link :href="$this->gatheringUrl('create')" icon="heroicon-o-plus">Thiệp sự kiện</x-filament::link>
        <x-filament::link :href="$this->weddingUrl('create')" icon="heroicon-o-plus">Thiệp cưới</x-filament::link>
    </div>
</x-filament-panels::page>
