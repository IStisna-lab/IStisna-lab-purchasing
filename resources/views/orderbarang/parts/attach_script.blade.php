<script>
        // Gunakan var (bukan const/let) agar aman dieksekusi ulang oleh Turbo.
        var attachmentSavedCount = {{ isset($order) && $order->attachments ? count($order->attachments) : 0 }};
        var previewFiles = [];
        @if (isset($order) && $order->attachments)
            @foreach ($order->attachments as $index => $attachment)
                @php
                    $path = \App\Models\Order::attachmentPath($attachment);
                    $filename = \App\Models\Order::attachmentName($attachment);
                    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                    $filepath = storage_path('app/public/' . $path);
                    $filesize = file_exists($filepath) ? filesize($filepath) : 0;
                    $sizeStr = $filesize > 0 ? (
                        $filesize >= 1048576 ? number_format($filesize / 1048576, 2) . ' MB' :
                        ($filesize >= 1024 ? number_format($filesize / 1024, 2) . ' KB' :
                        $filesize . ' B'
                    ) ) : '-';
                @endphp
                previewFiles.push({ url: {{ Js::from(Storage::url($path)) }}, name: {{ Js::from($filename) }}, ext: {{ Js::from($ext) }}, size: {{ Js::from($sizeStr) }} });
            @endforeach
        @endif

        var currentAttachmentIndex = 0;

        function formatBytes(bytes) {
            if (!bytes && bytes !== 0) return '-';
            if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
            if (bytes >= 1024) return (bytes / 1024).toFixed(2) + ' KB';
            return bytes + ' B';
        }

        function syncPendingBlobFiles() {
            const input = document.getElementById('attachment');
            const blobStart = attachmentSavedCount;
            for (let i = previewFiles.length - 1; i >= blobStart; i--) {
                if (previewFiles[i].blobUrl) URL.revokeObjectURL(previewFiles[i].url);
                previewFiles.splice(i, 1);
            }
            if (!input || !input.files) return;
            for (let i = 0; i < input.files.length; i++) {
                const f = input.files[i];
                const ext = (f.name.split('.').pop() || '').toLowerCase();
                previewFiles.push({
                    url: URL.createObjectURL(f),
                    blobUrl: true,
                    name: f.name,
                    ext: ext,
                    size: formatBytes(f.size)
                });
            }
            if (currentAttachmentIndex >= previewFiles.length) {
                currentAttachmentIndex = Math.max(0, previewFiles.length - 1);
            }
            if (previewFiles.length === 0) closeAttachmentModal();
        }

        function escapeAttachHtml(str) {
            return String(str ?? '').replace(/[&<>"']/g, s => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            }[s]));
        }

        function renderAttachmentBody(file) {
            const imageExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];
            const body = document.getElementById('attachmentModalBody');
            const safeUrl = escapeAttachHtml(file.url);
            const safeName = escapeAttachHtml(file.name);
            const safeExt = escapeAttachHtml(file.ext || '?');
            if (imageExts.includes(file.ext)) {
                body.innerHTML = '<img src="' + safeUrl + '" alt="' + safeName + '" class="max-w-full max-h-[78vh] rounded-2xl shadow-xl shadow-blue-900/10 border-4 border-white object-contain">';
            } else if (file.ext === 'pdf') {
                body.innerHTML = '<iframe src="' + safeUrl + '" class="w-full h-[78vh] rounded-2xl shadow-xl shadow-blue-900/10 border-4 border-white bg-white"></iframe>';
            } else {
                body.innerHTML = '<div class="flex flex-col items-center justify-center text-center gap-4 p-10 rounded-2xl bg-white shadow-xl shadow-blue-900/10 border border-gray-100 w-full max-w-md">'
                    + '<span class="w-16 h-16 rounded-2xl bg-gradient-to-br from-gray-100 to-gray-50 border border-gray-200 flex items-center justify-center text-sm font-bold text-gray-500 uppercase shadow-sm">' + safeExt + '</span>'
                    + '<p class="text-sm font-semibold text-gray-700 break-all">' + safeName + '</p>'
                    + '<p class="text-xs text-gray-400">Jenis file ini tidak dapat ditampilkan langsung.<br>Silakan unduh untuk melihat isinya.</p>'
                    + '</div>';
            }
        }

        function updateAttachmentNav() {
            const counter = document.getElementById('attachmentCounter');
            if (counter) counter.textContent = (currentAttachmentIndex + 1) + ' / ' + previewFiles.length;
            const showPrev = previewFiles.length > 1 && currentAttachmentIndex > 0;
            const showNext = previewFiles.length > 1 && currentAttachmentIndex < previewFiles.length - 1;
            ['attachmentPrev', 'attachmentPrevHeader'].forEach(id => {
                const btn = document.getElementById(id);
                if (btn) btn.classList.toggle('hidden', !showPrev);
            });
            ['attachmentNext', 'attachmentNextHeader'].forEach(id => {
                const btn = document.getElementById(id);
                if (btn) btn.classList.toggle('hidden', !showNext);
            });
        }

        function displayAttachment() {
            const file = previewFiles[currentAttachmentIndex];
            if (!file) return;
            document.getElementById('attachmentModalExt').textContent = file.ext || '?';
            document.getElementById('attachmentModalName').textContent = file.name;
            document.getElementById('attachmentModalSize').textContent = file.size;
            renderAttachmentBody(file);
            updateAttachmentNav();
        }

        function openAttachmentModal(index) {
            if (!previewFiles.length) return;
            currentAttachmentIndex = Math.max(0, Math.min(previewFiles.length - 1, index));
            const modal = document.getElementById('attachmentModal');
            if (!modal) return;
            displayAttachment();
            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }

        function navigateAttachment(dir) {
            if (!previewFiles.length) return;
            const target = currentAttachmentIndex + dir;
            if (target < 0 || target >= previewFiles.length) return;
            currentAttachmentIndex = target;
            displayAttachment();
        }

        function closeAttachmentModal() {
            const modal = document.getElementById('attachmentModal');
            if (modal) {
                modal.classList.add('hidden');
                const body = document.getElementById('attachmentModalBody');
                if (body) body.innerHTML = '';
            }
            document.body.style.overflow = '';
        }

        if (window.__attachmentKeydownHandler) {
            document.removeEventListener('keydown', window.__attachmentKeydownHandler);
        }
        window.__attachmentKeydownHandler = function(e) {
            if (e.key === 'Escape') closeAttachmentModal();
            const modal = document.getElementById('attachmentModal');
            if (modal && !modal.classList.contains('hidden')) {
                if (e.key === 'ArrowLeft') navigateAttachment(-1);
                if (e.key === 'ArrowRight') navigateAttachment(1);
            }
        };
        document.addEventListener('keydown', window.__attachmentKeydownHandler);
    </script>