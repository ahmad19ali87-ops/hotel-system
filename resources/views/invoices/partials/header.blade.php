{{-- هيدر الفاتورة حسب القالب. يعتمد على جداول وأنماط مضمنة ليعمل في PDF والمتصفح معاً --}}
@php
    $font = \App\Support\InvoiceDesign::FONTS[$design['font']] ?? \App\Support\InvoiceDesign::FONTS['dejavusans'];
    $family = ($forPdf ?? false) ? $font[1] : $font[2];
    $logoPos = $logoSrc ? $design['logo_position'] : 'none';
    $zones = [];
    foreach (['right', 'center', 'left'] as $side) {
        $zones[$side] = \App\Support\InvoiceDesign::lines($design["header_{$side}"], $invoice);
    }
    $used = array_values(array_filter(array_keys($zones), fn ($side) => $zones[$side] || $logoPos === $side));
    $width = $used ? floor(100 / count($used)) : 100;
    // الوسط يبقى في المنتصف فعلاً: عند استخدامه تُحجز الأعمدة الثلاثة
    if (in_array('center', $used, true)) {
        $used = ['right', 'center', 'left'];
        $width = 33;
    }
    $box = match ($design['key']) {
        'band' => "background-color: {$design['header_bg']};",
        'framed' => "background-color: {$design['header_bg']}; border: 2px solid {$design['accent']};",
        'minimal' => "background-color: {$design['header_bg']}; border-bottom: 1px solid #e2e8f0;",
        default => "background-color: {$design['header_bg']}; border-bottom: 3px solid {$design['accent']};",
    };
@endphp
<table data-no-translate dir="rtl" style="width: 100%; border-collapse: collapse; margin-bottom: 14px; {{ $box }}">
    <tr>
        @foreach($used as $side)
            <td style="width: {{ $width }}%; padding: 10px 12px; vertical-align: middle; border: none; text-align: {{ $side }}; color: {{ $design['header_color'] }};">
                @if($logoPos === $side)
                    <div style="text-align: {{ $side }};"><img src="{{ $logoSrc }}" alt="شعار الفندق" style="height: {{ (int) $design['logo_size'] }}px;"></div>
                @endif
                @foreach($zones[$side] as $i => $line)
                    @php $title = $design['header_title_first'] && $i === 0; @endphp
                    <div style="font-family: {!! $family !!}; font-size: {{ (int) $design['header_size'] + ($title ? 6 : 0) }}px; font-weight: {{ $title ? 'bold' : 'normal' }}; line-height: 1.5; text-align: {{ $side }};">{{ $line }}</div>
                @endforeach
            </td>
        @endforeach
    </tr>
</table>
@if($design['show_status'])
    <table data-no-translate dir="rtl" style="width: 100%; border-collapse: collapse; margin-bottom: 10px;">
        <tr>
            <td style="border: none; text-align: right; font-size: 11px; font-weight: bold; color: {{ $invoice->status === 'paid' ? '#166534' : '#dc2626' }};">
                {{ $invoice->status === 'paid' ? 'مدفوعة بالكامل ✓' : 'غير مسددة' }}
            </td>
            <td style="border: none; text-align: left; font-size: 10px; color: #64748b;">REF: {{ $invoice->invoice_number }}</td>
        </tr>
    </table>
@endif
