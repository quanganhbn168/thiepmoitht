{{-- Một dòng khách, vẽ gọn bằng tay: để Filament tự dựng từng cột thì mỗi dòng nặng 10 KB, bấm gì cũng chậm. --}}
@php
    $columns = array_map(fn ($column) => $column->record($getRecord()), $getColumns());
    $badge = $columns['invited_state'];
    $details = $columns['details']->getState();
    $wish = $columns['wish']->getState();
@endphp
<div class="flex items-center gap-3">
    <div class="grid flex-1 gap-y-1 text-start text-sm">
        <span class="font-bold text-gray-950 dark:text-white">{{ $getRecord()->name }}</span>
        @if (filled($details))
            <span class="text-gray-500 dark:text-gray-400">{{ $details }}</span>
        @endif
        @if (filled($getRecord()->review_note))
            <span class="text-xs" style="color:rgb(var(--warning-600))">⚠ {{ $getRecord()->review_note }}</span>
        @endif
        @if (filled($wish))
            <span class="text-gray-950 dark:text-white">{{ $wish }}</span>
        @endif
    </div>
    <x-filament::badge :color="$badge->getColor($badge->getState())" :title="$badge->getTooltip()">{{ $badge->getState() }}</x-filament::badge>
</div>
