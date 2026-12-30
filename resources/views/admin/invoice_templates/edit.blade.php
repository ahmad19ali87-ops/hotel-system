@extends('layouts.app')

@section('content')
@php
    $v = fn ($name) => old($name, $settings[$name] ?? '');
    $checked = fn ($name) => (session()->hasOldInput() ? old($name) : ($settings[$name] ?? false)) ? 'checked' : '';
    $sides = \App\Support\InvoiceDesign::POSITIONS;
@endphp
<div class="container my-4" style="max-width: 1000px;" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="h4 fw-bold mb-0">{{ __('تعديل قالب «:p1»', ['p1' => $name]) }} @if($isActive)<span class="badge bg-success fs-6">{{ __('المعتمد') }}</span>@endif</h2>
        <a href="{{ route('invoice-templates.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('كل القوالب') }}</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ __(session('success')) }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ __($error) }}</li>@endforeach</ul></div>
    @endif

    <div class="alert alert-info small" data-no-translate>
        {{ __('يمكنك كتابة هذه الرموز داخل أي خانة ليُستبدل كل منها بقيمته:') }}
        @foreach(\App\Support\InvoiceDesign::PLACEHOLDERS as $code => $label)
            <span class="d-inline-block mx-2"><code dir="ltr">{{ $code }}</code> {{ $label }}</span>
        @endforeach
    </div>

    <form method="POST" action="{{ route('invoice-templates.update', $key) }}">
        @csrf
        @method('PUT')

        <div class="card shadow-sm mb-3"><div class="card-body">
            <h3 class="h6 fw-bold">{{ __('الشكل العام') }}</h3>
            <div class="row g-3">
                <div class="col-md-12">
                    <label class="form-label">{{ __('قياس الورق') }}</label>
                    <select name="paper" class="form-select">
                        @foreach(\App\Support\InvoiceDesign::PAPERS as $paperKey => $paperName)
                            <option value="{{ $paperKey }}" @selected($v('paper') === $paperKey)>{{ $paperName }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">{{ __('في الحراري تُرتّب الفاتورة في عمود واحد بالأبيض والأسود، ولا تُطبق ألوان القالب.') }}</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ __('الخط') }}</label>
                    <select name="font" class="form-select">
                        @foreach(\App\Support\InvoiceDesign::FONTS as $fontKey => $font)
                            <option value="{{ $fontKey }}" @selected($v('font') === $fontKey)>{{ $font[0] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ __('مكان الشعار') }}</label>
                    <select name="logo_position" class="form-select">
                        @foreach($sides + ['none' => __('بدون شعار')] as $pos => $label)
                            <option value="{{ $pos }}" @selected($v('logo_position') === $pos)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @unless($hotel->logo_url)
                        <div class="form-text text-warning">{{ __('لا يوجد شعار للفندق بعد، ارفعه من صفحة ملف الفندق.') }}</div>
                    @endunless
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ __('ارتفاع الشعار (30 - 130)') }}</label>
                    <input type="number" name="logo_size" class="form-control" min="30" max="130" value="{{ $v('logo_size') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label">{{ __('اللون الرئيسي') }}</label>
                    <input type="color" name="accent" class="form-control form-control-color w-100" value="{{ $v('accent') }}">
                </div>
                <div class="col-md-9 d-flex flex-wrap align-items-end gap-3">
                    @foreach(['show_status' => __('حالة الدفع'), 'show_qr' => __('رمز QR'), 'show_signatures' => __('خانات التوقيع')] as $flag => $label)
                        <label class="form-check-label"><input type="checkbox" class="form-check-input" name="{{ $flag }}" value="1" {{ $checked($flag) }}> {{ __('إظهار') }} {{ $label }}</label>
                    @endforeach
                </div>
            </div>
        </div></div>

        @foreach(['header' => __('الهيدر (أعلى الفاتورة)'), 'footer' => __('الفوتر (أسفل الفاتورة)')] as $part => $partLabel)
            <div class="card shadow-sm mb-3"><div class="card-body">
                <h3 class="h6 fw-bold">{{ $partLabel }}</h3>
                <div class="row g-3">
                    @foreach($sides as $side => $label)
                        <div class="col-md-4">
                            <label class="form-label">{{ $label }}</label>
                            <textarea name="{{ $part }}_{{ $side }}" rows="4" maxlength="600" class="form-control" style="text-align: {{ $side }};">{{ $v($part . '_' . $side) }}</textarea>
                        </div>
                    @endforeach
                    <div class="col-md-3">
                        <label class="form-label">{{ __('لون الكتابة') }}</label>
                        <input type="color" name="{{ $part }}_color" class="form-control form-control-color w-100" value="{{ $v($part . '_color') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ __('حجم الخط') }}</label>
                        <input type="number" name="{{ $part }}_size" class="form-control" min="{{ $part === 'header' ? 8 : 7 }}" max="{{ $part === 'header' ? 18 : 14 }}" value="{{ $v($part . '_size') }}">
                    </div>
                    @if($part === 'header')
                        <div class="col-md-3">
                            <label class="form-label">{{ __('لون خلفية الهيدر') }}</label>
                            <input type="color" name="header_bg" class="form-control form-control-color w-100" value="{{ $v('header_bg') }}">
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <label class="form-check-label"><input type="checkbox" class="form-check-input" name="header_title_first" value="1" {{ $checked('header_title_first') }}> {{ __('السطر الأول عنوان كبير') }}</label>
                        </div>
                    @endif
                </div>
            </div></div>
        @endforeach

        <div class="card shadow-sm mb-3"><div class="card-body">
            <h3 class="h6 fw-bold">{{ __('عناوين الفاتورة') }}</h3>
            <p class="small text-muted">{{ __('اترك الخانة فارغة لاستعادة نصها الأصلي.') }}</p>
            <div class="row g-3">
                @foreach(\App\Support\InvoiceDesign::LABELS as $labelKey => $label)
                    <div class="col-md-4">
                        <label class="form-label">{{ $label[0] }}</label>
                        <input type="text" name="{{ $labelKey }}" maxlength="60" class="form-control" value="{{ $v($labelKey) }}">
                    </div>
                @endforeach
            </div>
        </div></div>

        <div class="d-flex flex-wrap gap-2">
            {{-- المعاينة ترسل النموذج نفسه إلى رابط المعاينة دون حفظ --}}
            <button type="submit" class="btn btn-outline-primary" formaction="{{ route('invoice-templates.preview', $key) }}" formtarget="_blank" name="_method" value="POST">{{ __('👁️ معاينة قبل الحفظ') }}</button>
            <button type="submit" class="btn btn-primary">{{ __('💾 حفظ') }}</button>
            @unless($isActive)
                <button type="submit" class="btn btn-success" name="activate" value="1">{{ __('حفظ واعتماد القالب') }}</button>
            @endunless
        </div>
    </form>

    <form method="POST" action="{{ route('invoice-templates.reset', $key) }}" class="mt-3" onsubmit="return confirm(@js(__('استعادة الإعدادات الافتراضية لهذا القالب؟')));">
        @csrf
        @method('DELETE')
        <button class="btn btn-link text-danger p-0">{{ __('استعادة الإعدادات الافتراضية') }}</button>
    </form>
</div>
@endsection
