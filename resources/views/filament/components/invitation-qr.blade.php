{{-- Dùng style inline: CSS dựng sẵn của Filament không có sẵn mọi class Tailwind. --}}
<div style="display:flex;flex-direction:column;align-items:center;gap:16px;text-align:center">
    <div data-invitation-qr style="flex:none;box-sizing:border-box;width:240px;height:240px;padding:12px;border:1px solid #e5e7eb;border-radius:14px;background:#fff;color:#0c3a91;box-shadow:0 1px 2px rgba(0,0,0,.05)">
        <style>[data-invitation-qr] svg{display:block;width:100%;height:100%}[data-invitation-qr] path{fill:currentColor}</style>
        {!! $svg !!}
    </div>
    <div style="display:grid;gap:8px;width:100%">
        <p style="margin:0;font-size:.875rem;color:#6b7280">Quét mã sẽ mở đúng link thiệp:</p>
        <a href="{{ $url }}" target="_blank" style="display:block;word-break:break-all;padding:8px;border-radius:8px;background:#f3f4f6;font-family:ui-monospace,monospace;font-size:.75rem;color:#1766d6">{{ $url }}</a>
        @unless($isPublic)
            <p style="margin:0;font-size:.875rem;font-weight:600;color:#d97706">Thiệp đang ở bản nháp hoặc bị ẩn: quét mã lúc này sẽ báo không tìm thấy. Xuất bản thiệp trước khi gửi khách.</p>
        @endunless
        <p style="margin:0;font-size:.75rem;color:#9ca3af">PNG để gửi Zalo/in nhanh; SVG để đưa bên in (phóng to bao nhiêu cũng nét).</p>
    </div>
</div>
