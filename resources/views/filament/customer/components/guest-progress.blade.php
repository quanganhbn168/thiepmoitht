{{-- Style inline: CSS dựng sẵn của Filament không có đủ mọi class Tailwind. --}}
@php
    $percent = $stats['total'] > 0 ? round($stats['sent'] / $stats['total'] * 100) : 0;
@endphp
<div style="display:flex;flex-wrap:wrap;gap:16px 32px;align-items:center">
    <div style="flex:1 1 240px">
        <div style="display:flex;justify-content:space-between;gap:12px;font-size:.875rem">
            <span style="color:#6b7280">Đã gửi thiệp</span>
            <strong>{{ $stats['sent'] }}/{{ $stats['total'] }}</strong>
        </div>
        <div style="margin-top:8px;height:8px;border-radius:999px;background:#e5e7eb;overflow:hidden">
            <div style="height:100%;width:{{ $percent }}%;border-radius:999px;background:rgb(var(--primary-600))"></div>
        </div>
    </div>
    <div style="display:flex;justify-content:space-between;gap:20px">
        @foreach (['Người sẽ đến' => $stats['people'], 'Khách nhận lời' => $stats['attending'], 'Báo vắng' => $stats['declined']] as $label => $value)
            <div>
                <div style="font-size:1.375rem;font-weight:700;line-height:1.2">{{ $value }}</div>
                <div style="font-size:.8125rem;color:#6b7280;white-space:nowrap">{{ $label }}</div>
            </div>
        @endforeach
    </div>
</div>
