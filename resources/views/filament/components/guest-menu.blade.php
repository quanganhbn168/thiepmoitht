{{-- Menu ba chấm của một khách, vẽ gọn bằng tay: bản có sẵn của Filament nặng 15 KB mỗi dòng. --}}
@php
    $item = 'fi-dropdown-list-item flex w-full rounded-md p-2 text-sm hover:bg-gray-50 dark:hover:bg-white/5';
@endphp
<x-filament::dropdown placement="bottom-end" teleport>
    <x-slot name="trigger">
        <button type="button" class="px-2 py-1 text-xl font-bold leading-none text-gray-500" aria-label="Việc khác">⋮</button>
    </x-slot>
    <div class="p-1" x-on:click="close">
        @foreach ($getActions() as $action)
            @continue($action->isHidden())
            @if ($url = $action->getUrl())
                <a href="{{ $url }}" target="_blank" class="{{ $item }}">{{ $action->getLabel() }}</a>
            @else
                <button type="button" wire:click="{{ $action->getLivewireClickHandler() }}" class="{{ $item }}" @style(['color:rgb(var(--danger-600))' => $action->getColor() === 'danger'])>{{ $action->getLabel() }}</button>
            @endif
        @endforeach
    </div>
</x-filament::dropdown>
