<div id="pwaBar" class="d-none position-fixed bottom-0 start-0 end-0 p-2 d-print-none" style="z-index:1080">
    <div class="card shadow border-0 mx-auto" style="max-width:460px">
        <div class="card-body d-flex align-items-center gap-2 p-2">
            <img src="{{ asset('icons/icon-192.png') }}" alt="" width="40" height="40" class="rounded-3">
            <div class="flex-grow-1 small">
                <div class="fw-bold">{{ $isEn ? 'Install Fondoq Plus' : 'ثبّت فندق بلس+ على هاتفك' }}</div>
                <div id="pwaIosHint" class="d-none text-muted">
                    {{ $isEn ? 'In Safari tap Share, then “Add to Home Screen”, and keep “Open as Web App” on.' : 'في Safari اضغط زر المشاركة ثم «إضافة إلى الشاشة الرئيسية»، وأبقِ خيار «فتح كتطبيق ويب» مفعّلاً.' }}
                </div>
            </div>
            <button type="button" id="pwaInstall" class="btn btn-primary btn-sm d-none">{{ $isEn ? 'Install' : 'تثبيت' }}</button>
            <button type="button" id="pwaClose" class="btn-close" aria-label="{{ $isEn ? 'Close' : 'إغلاق' }}"></button>
        </div>
    </div>
</div>
<script>
(function () {
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register(@json(asset('sw.js'))).catch(function () {});
    }

    const bar = document.getElementById('pwaBar');
    const button = document.getElementById('pwaInstall');
    const installed = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    let dismissed = false;
    try { dismissed = localStorage.getItem('pwa_dismissed') === '1'; } catch (e) {}
    if (installed || dismissed) return;

    document.getElementById('pwaClose').addEventListener('click', function () {
        bar.classList.add('d-none');
        try { localStorage.setItem('pwa_dismissed', '1'); } catch (e) {}
    });

    // Android / desktop Chrome and Edge offer their own prompt
    let promptEvent = null;
    window.addEventListener('beforeinstallprompt', function (event) {
        event.preventDefault();
        promptEvent = event;
        button.classList.remove('d-none');
        bar.classList.remove('d-none');
    });
    button.addEventListener('click', async function () {
        if (!promptEvent) return;
        promptEvent.prompt();
        await promptEvent.userChoice;
        promptEvent = null;
        bar.classList.add('d-none');
    });

    // iPhone / iPad have no prompt, so explain the steps
    if (/iphone|ipad|ipod/i.test(navigator.userAgent)) {
        document.getElementById('pwaIosHint').classList.remove('d-none');
        bar.classList.remove('d-none');
    }
})();
</script>
