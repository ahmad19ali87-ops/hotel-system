@extends('layouts.app')

@section('content')
<div class="container my-4" style="max-width: 1000px;" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h2 class="h4 fw-bold mb-1">{{ __('🎨 قوالب شكل الفاتورة') }}</h2>
            <p class="text-muted small mb-0">{{ __('اختر القالب المعتمد، أو عدّل الهيدر والفوتر والألوان والخط لكل قالب.') }}</p>
        </div>
        <a href="{{ route('invoices.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('العودة للفواتير') }}</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ __(session('success')) }}</div>
    @endif

    <div class="row g-3">
        @foreach($templates as $key => $template)
            @php $s = $template['settings']; @endphp
            <div class="col-md-6">
                <div class="card h-100 shadow-sm {{ $activeKey === $key ? 'border-success border-2' : '' }}">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h3 class="h6 fw-bold mb-0">{{ $template['name'] }}</h3>
                            @if($activeKey === $key)<span class="badge bg-success">{{ __('المعتمد حالياً') }}</span>@endif
                        </div>
                        {{-- مصغّر يوضح ألوان القالب --}}
                        <div class="border rounded p-2 mb-3" style="background: #fff;">
                            <div style="background: {{ $s['header_bg'] }}; color: {{ $s['header_color'] }}; border-bottom: 3px solid {{ $s['accent'] }}; padding: 8px; font-weight: bold;">{{ __('ترويسة الفندق') }}</div>
                            <div style="height: 8px; background: {{ $s['accent'] }}; margin: 10px 0 4px;"></div>
                            <div style="height: 6px; background: #e2e8f0; margin-bottom: 4px;"></div>
                            <div style="height: 6px; background: #e2e8f0; width: 70%;"></div>
                        </div>
                        <div class="d-flex gap-2">
                            <a href="{{ route('invoice-templates.edit', $key) }}" class="btn btn-primary btn-sm">{{ __('تعديل ومعاينة') }}</a>
                            @if($activeKey !== $key)
                                <form method="POST" action="{{ route('invoice-templates.activate', $key) }}">
                                    @csrf
                                    <button class="btn btn-outline-success btn-sm">{{ __('اعتماد هذا القالب') }}</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
