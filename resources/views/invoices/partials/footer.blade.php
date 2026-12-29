@php
    $font = \App\Support\InvoiceDesign::FONTS[$design['font']] ?? \App\Support\InvoiceDesign::FONTS['dejavusans'];
    $family = ($forPdf ?? false) ? $font[1] : $font[2];
    $zones = [];
    foreach (['right', 'center', 'left'] as $side) {
        $zones[$side] = \App\Support\InvoiceDesign::lines($design["footer_{$side}"], $invoice);
    }
    $used = array_values(array_filter(array_keys($zones), fn ($side) => (bool) $zones[$side]));
    $width = $used ? floor(100 / count($used)) : 100;
    if (in_array('center', $used, true) && count($used) > 1) {
        $used = ['right', 'center', 'left'];
        $width = 33;
    }
    $line = match ($design['key']) {
        'band' => "border-top: 4px solid {$design['accent']};",
        'framed' => "border: 1px solid {$design['accent']};",
        'minimal' => '',
        default => "border-top: 2px solid {$design['accent']};",
    };
@endphp
@if($used)
    <table data-no-translate dir="rtl" style="width: 100%; border-collapse: collapse; margin-top: 16px; {{ $line }}">
        <tr>
            @foreach($used as $side)
                <td style="width: {{ $width }}%; padding: 8px; vertical-align: top; border: none; text-align: {{ $side }}; color: {{ $design['footer_color'] }};">
                    @foreach($zones[$side] as $text)
                        <div style="font-family: {!! $family !!}; font-size: {{ (int) $design['footer_size'] }}px; line-height: 1.6; text-align: {{ $side }};">{{ $text }}</div>
                    @endforeach
                </td>
            @endforeach
        </tr>
    </table>
@endif
