{{-- Bật SPA thì Filament chỉ nạp JS của bảng, ô soạn thảo... khi chúng hiện ra; trong lúc chờ, phần đó được
     đánh dấu x-ignore. Livewire vẽ lại trang trong lúc này sẽ xoá mất dấu, Alpine chạy khi chưa có JS:
     lỗi "selectedRecords is not defined" và hỏng hẳn tới khi tải lại trang. Nên phải giữ lại dấu. --}}
<script>
    document.addEventListener('livewire:init', () => {
        Livewire.hook('morph.updating', ({ el, toEl }) => {
            if (el.nodeType === Node.ELEMENT_NODE && el.hasAttribute('x-load') && el.hasAttribute('x-ignore')) {
                toEl.setAttribute('x-ignore', el.getAttribute('x-ignore'));
            }
        });
    });
</script>
