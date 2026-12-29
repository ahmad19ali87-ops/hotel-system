<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: {{ \App\Support\InvoiceDesign::FONTS[$design['font']][1] ?? 'dejavusans' }}; color: #000; font-size: 10px; direction: rtl; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 2px 0; vertical-align: top; }
        .center { text-align: center; }
        .end { text-align: left; }
        .rule { border-top: 1px dashed #000; margin: 5px 0; }
        .big { font-size: 13px; font-weight: bold; }
    </style>
</head>
<body>
@php
    $currSymbol = ($invoice->currency ?: 'USD') === 'USD' ? '$' : 'ل.س';
    $money = fn ($value) => number_format((float) $value, 2) . ' ' . $currSymbol;
    $checkIn = $invoice->booking?->check_in ? \Carbon\Carbon::parse($invoice->booking->check_in) : null;
    $checkOut = $invoice->booking?->check_out ? \Carbon\Carbon::parse($invoice->booking->check_out) : null;
    $nights = $invoice->nights ?: (($checkIn && $checkOut) ? max(1, (int) $checkIn->diffInDays($checkOut)) : 1);
    $rate = $invoice->nightly_rate ?: round((float) $invoice->amount / $nights, 2);

    // الورق ضيق: تُجمع خانات اليمين والوسط واليسار في عمود واحد متوسط
    $zone = fn ($part) => collect(['right', 'center', 'left'])
        ->flatMap(fn ($side) => \App\Support\InvoiceDesign::lines($design["{$part}_{$side}"], $invoice))
        ->values();

    $items = [[$invoice->room?->room_number ? 'إقامة - غرفة ' . $invoice->room->room_number : 'إقامة فندقية', $nights, $rate, $invoice->amount]];
    if ((float) $invoice->service_amount > 0) {
        $items[] = [$invoice->service_description ?: 'خدمات إضافية', 1, $invoice->service_amount, $invoice->service_amount];
    }
    if ((float) $invoice->tax > 0) {
        $items[] = [$invoice->tax_name ?: 'الضريبة', 1, $invoice->tax, $invoice->tax];
    }
@endphp

    @if($logoData && $design['logo_position'] !== 'none')
        <div class="center"><img src="{{ $logoData }}" style="height: {{ min(70, (int) $design['logo_size']) }}px;" alt="شعار الفندق"></div>
    @endif
    @foreach($zone('header') as $i => $line)
        <div class="center {{ $i === 0 && $design['header_title_first'] ? 'big' : '' }}">{{ $line }}</div>
    @endforeach

    <div class="rule"></div>
    <div>رقم الفاتورة: {{ $invoice->invoice_number }}</div>
    <div>النزيل: {{ $invoice->booking?->guest?->name ?? 'نزيل محترم' }}</div>
    <div>من: {{ substr((string) $invoice->booking?->check_in, 0, 16) }}</div>
    <div>إلى: {{ substr((string) $invoice->booking?->check_out, 0, 16) }} ({{ $nights }} {{ $nights > 1 ? 'ليالٍ' : 'ليلة' }})</div>
    @if($design['show_status'])
        <div><b>{{ $invoice->status === 'paid' ? 'مدفوعة بالكامل ✓' : 'غير مسددة' }}</b></div>
    @endif
    <div class="rule"></div>

    <table>
        <tr>
            <th style="text-align: right; width: 46%;">{{ $design['label_col_item'] }}</th>
            <th class="center" style="width: 12%;">{{ $design['label_col_qty'] }}</th>
            <th class="end" style="width: 42%;">{{ $design['label_col_total'] }}</th>
        </tr>
        @foreach($items as [$name, $qty, $price, $total])
            <tr>
                <td>{{ $name }}@if($qty > 1)<br><span style="font-size: 8px;">{{ $design['label_col_price'] }}: {{ $money($price) }}</span>@endif</td>
                <td class="center">{{ $qty }}</td>
                <td class="end">{{ $money($total) }}</td>
            </tr>
        @endforeach
    </table>

    <div class="rule"></div>
    <table>
        <tr>
            <td class="big">{{ $design['label_grand_total'] }}</td>
            <td class="big end">{{ $money($invoice->total) }}</td>
        </tr>
    </table>

    @if($design['show_qr'])
        <div class="center" style="margin-top: 8px;"><img src="data:image/svg+xml;base64,{{ base64_encode($qrCode) }}" width="120" height="120" alt="QR"></div>
        <div class="center" style="font-size: 8.5px;">{{ $design['label_qr'] }}</div>
    @endif

    @if($design['show_signatures'])
        <table style="margin-top: 14px;">
            <tr>
                <td class="center">{{ $design['label_sign_guest'] }}<br><br>..............</td>
                <td class="center">{{ $design['label_sign_cashier'] }}<br><br>..............</td>
            </tr>
        </table>
    @endif

    @if($zone('footer')->isNotEmpty())
        <div class="rule"></div>
        @foreach($zone('footer') as $line)
            <div class="center" style="font-size: 9px;">{{ $line }}</div>
        @endforeach
    @endif
</body>
</html>
