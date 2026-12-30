@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-5xl py-6 px-4">
    <div class="mb-6 flex items-center justify-between border-b border-slate-200 pb-4">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-blue-600 block mb-1">{{ __('الاستقبال وتسجيل الدخول') }}</span>
            <h1 class="text-2xl sm:text-3xl font-black text-slate-900">{{ __('تسجيل نزيل جديد وأرشفة الوثائق') }}</h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">{{ __('إدخال البيانات الرسمية للنزيل ومسح وثائق الهوية وجوازات السفر ضوئياً') }}</p>
        </div>
        <a href="{{ route('guests.index') }}" class="btn btn-secondary btn-sm font-medium">{{ __('العودة للنزلاء') }}</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ __($error) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('guests.store') }}" enctype="multipart/form-data" class="space-y-6">
        @csrf

        {{-- Personal Details Card --}}
        <div class="card p-6 shadow-sm border border-slate-200 bg-white rounded-2xl">
            <h2 class="text-lg font-extrabold text-slate-900 mb-4 pb-2 border-b border-slate-100 flex items-center gap-2">
                <span>🪪</span>
                <span>{{ __('البيانات الشخصية وهوية النزيل') }}</span>
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
                <div>
                    <label class="block text-sm font-bold text-slate-700 mb-1">{{ __('الاسم الأول') }} <span class="text-red-500">*</span></label>
                    <input type="text" name="first_name" id="first_name" value="{{ old('first_name') }}" required placeholder="{{ __('مثال: أحمد') }}" class="w-full rounded-xl border border-slate-300 p-2.5 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-bold text-slate-700 mb-1">{{ __('اسم الأب') }}</label>
                    <input type="text" name="father_name" id="father_name" value="{{ old('father_name') }}" placeholder="{{ __('مثال: محمد') }}" class="w-full rounded-xl border border-slate-300 p-2.5 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-bold text-slate-700 mb-1">{{ __('النسبة / الكنية') }} <span class="text-red-500">*</span></label>
                    <input type="text" name="last_name" id="last_name" value="{{ old('last_name') }}" required placeholder="{{ __('مثال: الخالد') }}" class="w-full rounded-xl border border-slate-300 p-2.5 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4 mb-4">
                <div>
                    <label class="block text-sm font-bold text-slate-700 mb-1">{{ __('الجنسية') }} <span class="text-red-500">*</span></label>
                    <input type="text" name="nationality" value="{{ old('nationality', __('سوري')) }}" required placeholder="{{ __('سوري، لبناني، أردني...') }}" class="w-full rounded-xl border border-slate-300 p-2.5 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-bold text-slate-700 mb-1">{{ __('تاريخ المواليد') }}</label>
                    <input type="date" name="birth_date" value="{{ old('birth_date') }}" class="w-full rounded-xl border border-slate-300 p-2.5 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-bold text-slate-700 mb-1">{{ __('نوع الوثيقة') }} <span class="text-red-500">*</span></label>
                    <select name="id_type" class="w-full rounded-xl border border-slate-300 p-2.5 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                        <option value="national_id" @selected(old('id_type') === 'national_id')>{{ __('بطاقة شخصية / هوية') }}</option>
                        <option value="passport" @selected(old('id_type') === 'passport')>{{ __('جواز سفر') }}</option>
                        <option value="residence" @selected(old('id_type') === 'residence')>{{ __('بطاقة إقامة') }}</option>
                        <option value="driver_license" @selected(old('id_type') === 'driver_license')>{{ __('رخصة قيادة') }}</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-bold text-slate-700 mb-1">{{ __('رقم الوثيقة / الجواز') }} <span class="text-red-500">*</span></label>
                    <input type="text" name="id_number" value="{{ old('id_number') }}" required placeholder="{{ __('رقم الهوية أو الجواز') }}" class="w-full rounded-xl border border-slate-300 p-2.5 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-bold text-slate-700 mb-1">{{ __('رقم الهاتف / الموبايل') }}</label>
                    <input type="tel" name="phone" value="{{ old('phone') }}" placeholder="09xxxxxxxx" class="w-full rounded-xl border border-slate-300 p-2.5 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-bold text-slate-700 mb-1">{{ __('البريد الإلكتروني') }}</label>
                    <input type="email" name="email" value="{{ old('email') }}" placeholder="guest@example.com" class="w-full rounded-xl border border-slate-300 p-2.5 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </div>
            </div>

            <div class="mt-4">
                <label class="block text-sm font-bold text-slate-700 mb-1">{{ __('ملاحظات إضافية عن النزيل') }}</label>
                <textarea name="notes" rows="2" placeholder="{{ __('أي تفضيلات أو ملاحظات خاصة بالنزيل...') }}" class="w-full rounded-xl border border-slate-300 p-2.5 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">{{ old('notes') }}</textarea>
            </div>
        </div>

        {{-- Documents & Scanner Capture Card --}}
        <div class="card p-6 shadow-sm border border-slate-200 bg-white rounded-2xl">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4 pb-2 border-b border-slate-100">
                <div>
                    <h2 class="text-lg font-extrabold text-slate-900 flex items-center gap-2">
                        <span>📷</span>
                        <span>{{ __('مرفقات ووثائق النزيل (رفع ملفات أو مسح ضوئي مباشر)') }}</span>
                    </h2>
                    <p class="text-xs text-slate-500 mt-0.5">{{ __('يمكنك رفع صور الوثائق أو الاتصال المباشر بالسكنر / الكاميرا لأخذ صورة فورية للهوية أو الجواز') }}</p>
                </div>
                <button type="button" id="btn_toggle_scanner" class="btn btn-outline-primary btn-sm d-flex align-items-center gap-1.5 font-bold shadow-xs">
                    <span>📹</span>
                    <span>{{ __('فتح الكاميرا / السكنر المباشر') }}</span>
                </button>
            </div>

            {{-- Direct Scanner / Webcam Section (collapsible) --}}
            <div id="scanner_section" class="hidden mb-6 p-4 rounded-2xl bg-slate-900 text-white border border-slate-800 shadow-inner">
                <div class="flex items-center justify-between mb-3">
                    <span class="text-xs font-bold text-slate-300 flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        {{ __('كاميرا ومسح ضوئي مباشر للوثائق') }}
                    </span>
                    <button type="button" id="btn_close_scanner" class="text-xs text-slate-400 hover:text-white">{{ __('✕ إغلاق الكاميرا') }}</button>
                </div>

                {{-- Device Selector: Choose Camera or Connected Scanner --}}
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2 bg-slate-800 p-2.5 rounded-xl border border-slate-700">
                    <div class="flex items-center gap-2 flex-1 min-w-[220px]">
                        <span class="text-xs text-slate-300 font-bold whitespace-nowrap">{{ __('جهاز الإدخال:') }}</span>
                        <select id="scanner_device_selector" class="bg-slate-900 text-white text-xs rounded-lg p-2 border border-slate-600 w-full focus:outline-none">
                            <option value="">{{ __('الكاميرا / السكنر التلقائي') }}</option>
                        </select>
                    </div>
                    <button type="button" id="btn_refresh_devices" class="text-xs bg-slate-700 hover:bg-slate-600 text-white px-3 py-1.5 rounded-lg flex items-center gap-1 font-bold transition">
                        <span>🔄</span>
                        <span>{{ __('تحديث الأجهزة') }}</span>
                    </button>
                </div>

                <div class="relative w-full max-w-md mx-auto aspect-video rounded-xl overflow-hidden bg-black border border-slate-700">
                    <video id="scanner_video" autoplay playsinline class="w-full h-full object-cover"></video>
                    <canvas id="scanner_canvas" class="hidden"></canvas>
                </div>

                <div class="text-center mt-3">
                    <button type="button" id="btn_capture_doc" class="btn btn-primary px-5 py-2 text-sm font-bold shadow-lg">
                        {{ __('📸 التقاط صورة الوثيقة الآن') }}
                    </button>
                    <span class="text-[11px] text-slate-400 block mt-1">{{ __('اضبط وثيقة الهوية أو الجواز أمام العدسة بوضوح ثم انقر التقاط') }}</span>
                </div>
            </div>

            {{-- Regular File Upload --}}
            <div class="p-4 rounded-xl border border-dashed border-slate-300 bg-slate-50 mb-4">
                <label class="block cursor-pointer text-center">
                    <span class="text-2xl block mb-1">📁</span>
                    <span class="text-sm font-bold text-slate-700 block">{{ __('انقر لرفع صور الوثائق والمستندات (أو اسحبها هنا)') }}</span>
                    <span class="text-xs text-slate-400 block mt-0.5">{{ __('يدعم JPG, PNG, WEBP, PDF حتى 8 ميغابايت لكل ملف') }}</span>
                    <input type="file" name="attachments[]" id="file_attachments_input" multiple accept="image/*,application/pdf" class="hidden">
                </label>
            </div>

            {{-- Container for Captured & Uploaded Previews --}}
            <div>
                <span class="text-xs font-bold text-slate-700 block mb-2">{{ __('المرفقات والوثائق الجاهزة للحفظ:') }}</span>
                <div id="attachments_preview_grid" class="flex flex-wrap gap-3">
                    <span id="no_attachments_notice" class="text-xs text-slate-400 italic">{{ __('لم يتم إرفاق أو التقاط أي وثيقة حتى الآن.') }}</span>
                </div>
            </div>

            {{-- Hidden container for scanner base64 images --}}
            <div id="scanner_hidden_inputs"></div>
        </div>

        <div class="flex items-center justify-end gap-3 pt-2">
            <a href="{{ route('guests.index') }}" class="btn btn-light px-4 py-2 text-sm font-bold">{{ __('إلغاء') }}</a>
            <button type="submit" class="btn btn-primary px-6 py-2.5 text-sm font-bold shadow-sm">
                {{ __('💾 حفظ النزيل والوثائق') }}
            </button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnToggleScanner = document.getElementById('btn_toggle_scanner');
    const btnCloseScanner = document.getElementById('btn_close_scanner');
    const scannerSection = document.getElementById('scanner_section');
    const video = document.getElementById('scanner_video');
    const canvas = document.getElementById('scanner_canvas');
    const btnCapture = document.getElementById('btn_capture_doc');
    const previewGrid = document.getElementById('attachments_preview_grid');
    const hiddenInputsContainer = document.getElementById('scanner_hidden_inputs');
    const noAttachmentsNotice = document.getElementById('no_attachments_notice');
    const fileInput = document.getElementById('file_attachments_input');

    let stream = null;
    const deviceSelector = document.getElementById('scanner_device_selector');
    const btnRefreshDevices = document.getElementById('btn_refresh_devices');

    async function loadDevices() {
        if (!navigator.mediaDevices?.enumerateDevices) return;
        try {
            const devices = await navigator.mediaDevices.enumerateDevices();
            const videoDevs = devices.filter(d => d.kind === 'videoinput');
            if (videoDevs.length > 0 && deviceSelector) {
                const currentVal = deviceSelector.value;
                deviceSelector.innerHTML = '';
                videoDevs.forEach((dev, idx) => {
                    const opt = document.createElement('option');
                    opt.value = dev.deviceId;
                    opt.textContent = (dev.label || `{{ __('جهاز مسح ضوئي / كاميرا رقم') }} ${idx + 1}`);
                    if (dev.deviceId === currentVal) opt.selected = true;
                    deviceSelector.appendChild(opt);
                });
            }
        } catch (e) {
            console.error(e);
        }
    }

    // تشغيل الكاميرا / السكنر المباشر
    async function startScanner(deviceId = null) {
        if (stream) {
            stream.getTracks().forEach(track => track.stop());
            stream = null;
        }

        try {
            const constraints = {
                video: deviceId 
                    ? { deviceId: { exact: deviceId }, width: { ideal: 1920 }, height: { ideal: 1080 } }
                    : { facingMode: 'environment', width: { ideal: 1920 }, height: { ideal: 1080 } },
                audio: false
            };
            stream = await navigator.mediaDevices.getUserMedia(constraints);
            video.srcObject = stream;
            scannerSection.classList.remove('hidden');
            await loadDevices();
        } catch (err) {
            alert(@js(__('تعذر الوصول للكاميرا أو السكنر: ')) + err.message + '\nيرجى منح الإذن بالمتصفح أو استخدام خيار رفع الملفات.');
        }
    }

    function stopScanner() {
        if (stream) {
            stream.getTracks().forEach(track => track.stop());
            stream = null;
        }
        scannerSection.classList.add('hidden');
    }

    deviceSelector?.addEventListener('change', function() {
        if (this.value) {
            startScanner(this.value);
        }
    });

    btnRefreshDevices?.addEventListener('click', loadDevices);

    btnToggleScanner?.addEventListener('click', function() {
        if (scannerSection.classList.contains('hidden')) {
            startScanner(deviceSelector?.value || null);
        } else {
            stopScanner();
        }
    });

    btnCloseScanner?.addEventListener('click', stopScanner);

    // التقاط صورة الوثيقة من الفيديو
    btnCapture?.addEventListener('click', function() {
        if (!video.videoWidth) return;
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        const dataUrl = canvas.toDataURL('image/jpeg', 0.85);

        addCapturedDocPreview(dataUrl);
    });

    function addCapturedDocPreview(dataUrl) {
        if (noAttachmentsNotice) noAttachmentsNotice.style.display = 'none';

        // إنشاء hidden input
        const hiddenInput = document.createElement('input');
        hiddenInput.type = 'hidden';
        hiddenInput.name = 'scanner_images[]';
        hiddenInput.value = dataUrl;
        hiddenInputsContainer.appendChild(hiddenInput);

        // إنشاء بطاقة المعاينة
        const card = document.createElement('div');
        card.className = 'relative w-28 h-24 rounded-xl overflow-hidden border-2 border-emerald-500 shadow-sm group';
        card.innerHTML = `
            <img src="${dataUrl}" class="w-full h-full object-cover">
            <span class="absolute bottom-0 inset-x-0 bg-emerald-600 text-white text-[9px] font-bold text-center py-0.5">{{ __('سكنر مباشر') }}</span>
            <button type="button" class="absolute top-1 right-1 bg-red-600 text-white rounded-full w-5 h-5 flex items-center justify-center text-xs font-bold shadow" title="إزالة">×</button>
        `;

        card.querySelector('button').addEventListener('click', function() {
            card.remove();
            hiddenInput.remove();
            if (previewGrid.children.length <= 1) {
                if (noAttachmentsNotice) noAttachmentsNotice.style.display = 'block';
            }
        });

        previewGrid.appendChild(card);
    }

    // معاينة الملفات المختارة عادياً
    fileInput?.addEventListener('change', function() {
        if (this.files && this.files.length > 0) {
            if (noAttachmentsNotice) noAttachmentsNotice.style.display = 'none';

            Array.from(this.files).forEach(file => {
                const card = document.createElement('div');
                card.className = 'relative w-28 h-24 rounded-xl overflow-hidden border border-slate-300 shadow-sm bg-slate-100 flex flex-col items-center justify-center p-1 text-center';

                if (file.type.startsWith('image/')) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        card.innerHTML = `
                            <img src="${e.target.result}" class="w-full h-full object-cover rounded-lg">
                            <span class="absolute bottom-0 inset-x-0 bg-slate-900/70 text-white text-[9px] truncate px-1 py-0.5">${file.name}</span>
                        `;
                    };
                    reader.readAsDataURL(file);
                } else {
                    card.innerHTML = `
                        <span class="text-2xl">📄</span>
                        <span class="text-[10px] text-slate-700 font-bold truncate max-w-full px-1">${file.name}</span>
                    `;
                }
                previewGrid.appendChild(card);
            });
        }
    });
});
</script>
@endsection
