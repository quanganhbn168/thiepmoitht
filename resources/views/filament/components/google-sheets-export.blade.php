{{-- Dùng style inline: CSS dựng sẵn của Filament không có sẵn mọi class Tailwind. --}}
<div
    x-data="{
        copied: false,
        failed: false,
        async run() {
            try {
                await window.navigator.clipboard.writeText(this.$refs.table.value)
                this.copied = true
                this.failed = false
            } catch (error) {
                this.failed = true
                return
            }
            window.open(this.$refs.link.href, '_blank', 'noopener')
        },
    }"
    style="display:grid;gap:14px"
>
    <ol style="margin:0;padding-left:20px;list-style:decimal;line-height:1.8;font-size:.9rem">
        <li>Bấm nút bên dưới: danh sách được chép sẵn và Google Sheets mở ra một bảng trống.</li>
        <li>Bấm vào ô đầu tiên (A1) rồi nhấn <strong>Ctrl + V</strong> (máy Mac: <strong>⌘ + V</strong>).</li>
    </ol>

    <textarea x-ref="table" data-sheets-table readonly hidden>{{ $table }}</textarea>

    <x-filament::button color="success" icon="heroicon-o-table-cells" x-on:click="run()">
        Copy {{ $count }} khách và mở Google Sheets
    </x-filament::button>

    <p x-show="copied" x-cloak style="margin:0;font-size:.875rem;font-weight:600;color:#15803d">Đã chép danh sách. Sang Google Sheets và dán vào ô A1.</p>
    <p x-show="failed" x-cloak style="margin:0;font-size:.875rem;font-weight:600;color:#b91c1c">Trình duyệt không cho chép. Anh/chị dùng nút “Xuất Excel” rồi tải file lên Google Sheets.</p>

    <p style="margin:0;font-size:.8rem;opacity:.7">
        Google Sheets không tự mở? <a x-ref="link" href="https://docs.google.com/spreadsheets/create" target="_blank" rel="noopener" style="text-decoration:underline">Bấm vào đây</a>.
        Đây là bản chụp lúc này, có phản hồi mới thì copy lại.
    </p>
</div>
