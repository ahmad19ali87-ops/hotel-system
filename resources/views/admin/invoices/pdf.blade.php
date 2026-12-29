<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        body {
            font-family: {{ \App\Support\InvoiceDesign::FONTS[$design['font']][1] ?? 'dejavusans' }};
            color: #1e293b;
            font-size: 11px;
            direction: rtl;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 10px;
            margin-bottom: 16px;
        }
        .header-table td {
            vertical-align: middle;
            border: none;
        }
        .hotel-title {
            font-size: 17px;
            font-weight: bold;
            color: #0f172a;
            margin-bottom: 2px;
        }
        .subtitle {
            font-size: 9px;
            color: #64748b;
            margin-bottom: 2px;
        }
        .badge-paid {
            background-color: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
            padding: 4px 10px;
            border-radius: 6px;
            font-weight: bold;
            font-size: 11px;
            display: inline-block;
        }
        .badge-unpaid {
            background-color: #fee2e2;
            color: #dc2626;
            border: 1px solid #fca5a5;
            padding: 4px 10px;
            border-radius: 6px;
            font-weight: bold;
            font-size: 11px;
            display: inline-block;
        }
        .info-table {
            width: 100%;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            margin-bottom: 16px;
        }
        .info-table td {
            padding: 8px 10px;
            vertical-align: top;
            border: none;
            width: 33.33%;
        }
        .info-label {
            font-size: 8.5px;
            color: #64748b;
            font-weight: bold;
            margin-bottom: 2px;
        }
        .info-val {
            font-size: 11px;
            font-weight: bold;
            color: #0f172a;
            margin-bottom: 2px;
        }
        .inv-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .inv-table th {
            background-color: #f1f5f9;
            color: #0f172a;
            font-weight: bold;
            padding: 7px 9px;
            border: 1px solid #cbd5e1;
            text-align: right;
            font-size: 9.5px;
        }
        .inv-table td {
            padding: 7px 9px;
            border: 1px solid #cbd5e1;
            text-align: right;
            font-size: 10px;
        }
        .bottom-table {
            width: 100%;
            margin-bottom: 18px;
        }
        .bottom-table td {
            vertical-align: top;
            border: none;
        }
        .qr-box {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 8px;
            text-align: center;
            width: 160px;
        }
        .qr-box svg, .qr-box img {
            width: 95px;
            height: 95px;
            margin: 0 auto;
        }
        .totals-box {
            width: 250px;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 8px 10px;
        }
        .totals-row-table {
            width: 100%;
            border-collapse: collapse;
        }
        .totals-row-table td {
            border: none;
            padding: 2px 0;
            font-size: 9.5px;
        }
        .totals-final {
            font-size: 12px;
            font-weight: bold;
            color: #1d4ed8;
            border-top: 1px solid #cbd5e1;
            padding-top: 4px;
            margin-top: 4px;
        }
        .signatures-table {
            width: 100%;
            margin-top: 20px;
            text-align: center;
        }
        .signatures-table td {
            border: none;
            vertical-align: top;
            width: 33.33%;
        }
        .sign-title {
            font-weight: bold;
            font-size: 9.5px;
            color: #475569;
        }
        .sign-line {
            border-bottom: 1px dotted #94a3b8;
            width: 120px;
            margin: 20px auto 0 auto;
        }
        .footer {
            border-top: 1px solid #e2e8f0;
            margin-top: 16px;
            padding-top: 8px;
            text-align: center;
            font-size: 8.5px;
            color: #64748b;
        }

        /* لون القالب المختار */
        .inv-table th { background-color: {{ $design['accent'] }}; color: #ffffff; border-color: {{ $design['accent'] }}; }
        .info-val, .info-label { color: {{ $design['accent'] }}; }
        .totals-final { color: {{ $design['accent'] }}; }
    </style>
</head>
<body>
    @php
        $hotel = $invoice->hotel;
        $hotelPhones = $hotel?->phones ? (json_decode($hotel->phones, true) ?: []) : [];
        if (!$hotelPhones && $hotel?->phone) $hotelPhones = [$hotel->phone];

        $currency = $invoice->currency ?: 'USD';
        $currSymbol = ($currency === 'USD') ? '$ USD' : 'ل.س';
        $isPaid = $invoice->status === 'paid';

        $checkIn = $invoice->booking?->check_in ? \Carbon\Carbon::parse($invoice->booking->check_in) : null;
        $checkOut = $invoice->booking?->check_out ? \Carbon\Carbon::parse($invoice->booking->check_out) : null;
        $nights = $invoice->nights ?: (($checkIn && $checkOut) ? max(1, $checkIn->diffInDays($checkOut)) : 1);
        $roomPricePerNight = $invoice->nightly_rate ?: round(((float) $invoice->amount) / $nights, 2);

        $cashier = $invoice->booking?->creator?->name ?? 'موظف الاستقبال';
        $dateStr = $invoice->created_at?->format('Y-m-d H:i') ?? date('Y-m-d H:i');
    @endphp

    @include('invoices.partials.header', ['logoSrc' => $logoData, 'forPdf' => true])

    {{-- Info Grid (3 Columns) --}}
    <table class="info-table">
        <tr>
            <td>
                <div class="info-label">بيانات النزيل المستفيد</div>
                <div class="info-val">{{ $invoice->booking?->guest?->name ?? 'نزيل محترم' }}</div>
                <div style="font-size: 9px; color: #475569;">الهاتف: {{ $invoice->booking?->guest?->phone ?? '—' }}</div>
                @if($invoice->booking?->guest?->national_id || $invoice->booking?->guest?->id_number)
                    <div style="font-size: 8.5px; color: #64748b;">الهوية/الجواز: {{ $invoice->booking->guest->id_number ?: $invoice->booking->guest->national_id }}</div>
                @endif
            </td>
            <td>
                <div class="info-label">بيانات الغرفة والإقامة</div>
                <div class="info-val">غرفة رقم {{ $invoice->room?->room_number ?? '—' }}</div>
                <div style="font-size: 9px; color: #475569;">تصنيف: {{ $invoice->room?->room_type ?? 'غرفة فندقية' }}</div>
                <div style="font-size: 8.5px; color: #64748b;">
                    من {{ substr((string) $invoice->booking?->check_in, 0, 16) }} إلى {{ substr((string) $invoice->booking?->check_out, 0, 16) }} ({{ $nights }} {{ $nights > 1 ? 'ليالٍ' : 'ليلة' }})
                </div>
            </td>
            <td>
                <div class="info-label">رقم الفاتورة والمرجع</div>
                <div class="info-val">{{ $invoice->invoice_number }}</div>
                <div style="font-size: 9px; color: #475569;">العملة: {{ $currSymbol }} ({{ $currency === 'USD' ? 'دولار أمريكي' : 'ليرة سورية' }})</div>
                <div style="font-size: 8.5px; color: #64748b;">رقم الحجز: #{{ $invoice->booking_id }}</div>
            </td>
        </tr>
    </table>

    {{-- Main Items Table --}}
    <table class="inv-table">
        <thead>
            <tr>
                <th style="width: 50%;">{{ $design['label_col_item'] }}</th>
                <th style="width: 15%; text-align: center;">{{ $design['label_col_qty'] }}</th>
                <th style="width: 15%; text-align: left;">{{ $design['label_col_price'] }}</th>
                <th style="width: 20%; text-align: left;">{{ $design['label_col_total'] }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <strong>إقامة فندقية - غرفة رقم {{ $invoice->room?->room_number ?? '—' }}</strong>
                    <span style="color: #64748b;">({{ $invoice->room?->room_type ?? 'غرفة' }}) · مدة الإقامة {{ $nights }} {{ $nights > 1 ? 'ليالٍ' : 'ليلة' }}</span>
                </td>
                <td style="text-align: center;">{{ $nights }}</td>
                <td style="text-align: left;">{{ number_format($roomPricePerNight, 2) }} {{ $currSymbol }}</td>
                <td style="text-align: left;"><strong>{{ number_format((float) $invoice->amount, 2) }} {{ $currSymbol }}</strong></td>
            </tr>
            @if((float) $invoice->service_amount > 0)
                <tr>
                    <td>
                        <strong>خدمات فندقية إضافية:</strong> {{ $invoice->service_description ?: 'خدمات وضيافة إضافية' }}
                    </td>
                    <td style="text-align: center;">1</td>
                    <td style="text-align: left;">{{ number_format((float) $invoice->service_amount, 2) }} {{ $currSymbol }}</td>
                    <td style="text-align: left;"><strong>{{ number_format((float) $invoice->service_amount, 2) }} {{ $currSymbol }}</strong></td>
                </tr>
            @endif
            @if((float) $invoice->tax > 0)
                <tr>
                    <td>
                        <strong>الضريبة والرسوم الفندقية:</strong> {{ $invoice->tax_name ?: 'الضريبة الرسمية' }}
                        @if((float) $invoice->tax_rate > 0)
                            ({{ number_format((float) $invoice->tax_rate, 2) }}%)
                        @endif
                    </td>
                    <td style="text-align: center;">1</td>
                    <td style="text-align: left;">{{ number_format((float) $invoice->tax, 2) }} {{ $currSymbol }}</td>
                    <td style="text-align: left;"><strong>{{ number_format((float) $invoice->tax, 2) }} {{ $currSymbol }}</strong></td>
                </tr>
            @endif
        </tbody>
    </table>

    {{-- Bottom Table: QR Code (Right) and Totals Box (Left) --}}
    <table class="bottom-table">
        <tr>
            <td style="width: 45%;">
                @if($design['show_qr'])
                <table class="qr-box" style="border-collapse: collapse;">
                    @if($design['show_qr'] && isset($qrCode) && $qrCode)
                        <tr><td style="text-align: center; padding: 8px 8px 4px;"><img src="data:image/svg+xml;base64,{{ base64_encode($qrCode) }}" width="95" height="95" alt="QR"></td></tr>
                    @endif
                    <tr><td style="text-align: center; font-size: 8.5px; font-weight: bold; color: #0f172a; padding: 2px 8px;">{{ $design['label_qr'] }}</td></tr>
                    <tr><td style="text-align: center; font-size: 7.5px; color: #64748b; padding: 2px 8px 8px;">/{{ $hotel?->slug ?: 'hotel' }}/invoices/{{ $invoice->id }}</td></tr>
                </table>
                @endif
            </td>
            <td style="width: 55%; text-align: left;">
                <div class="totals-box" style="margin-left: 0; margin-right: auto;">
                    <table class="totals-row-table">
                        <tr>
                            <td>المجموع الفرعي للإقامة:</td>
                            <td style="text-align: left; font-weight: bold;">{{ number_format((float) $invoice->amount, 2) }} {{ $currSymbol }}</td>
                        </tr>
                        @if((float) $invoice->service_amount > 0)
                            <tr>
                                <td>الخدمات الإضافية:</td>
                                <td style="text-align: left; font-weight: bold;">{{ number_format((float) $invoice->service_amount, 2) }} {{ $currSymbol }}</td>
                            </tr>
                        @endif
                        @if((float) $invoice->tax > 0)
                            <tr>
                                <td>الضريبة والرسوم:</td>
                                <td style="text-align: left; font-weight: bold;">{{ number_format((float) $invoice->tax, 2) }} {{ $currSymbol }}</td>
                            </tr>
                        @endif
                        <tr>
                            <td class="totals-final">{{ $design['label_grand_total'] }}:</td>
                            <td class="totals-final" style="text-align: left;">{{ number_format((float) $invoice->total, 2) }} {{ $currSymbol }}</td>
                        </tr>
                    </table>

                    @if($isPaid && $invoice->payments->last())
                        <div style="font-size: 8.5px; color: #166534; margin-top: 5px; padding-top: 4px; border-top: 1px dashed #cbd5e1;">
                            ✓ تم السداد بواسطة: {{ ['cash' => 'نقدًا', 'card' => 'بطاقة دفع', 'transfer' => 'تحويل بنكي'][$invoice->payments->last()->payment_method] ?? $invoice->payments->last()->payment_method }}
                            | تاريخ السداد: {{ $invoice->payments->last()->paid_at?->format('Y-m-d H:i') ?? $invoice->payments->last()->created_at?->format('Y-m-d H:i') }}
                        </div>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    @if($design['show_signatures'])
    {{-- Signatures Table --}}
    <table class="signatures-table">
        <tr>
            <td>
                <div class="sign-title">{{ $design['label_sign_guest'] }}</div>
                <div class="sign-line"></div>
            </td>
            <td>
                <div class="sign-title">{{ $design['label_sign_cashier'] }}</div>
                <div class="sign-line"></div>
            </td>
            <td>
                <div class="sign-title">{{ $design['label_sign_manager'] }}</div>
                <div class="sign-line"></div>
            </td>
        </tr>
    </table>
    @endif

    @include('invoices.partials.footer', ['forPdf' => true])
</body>
</html>
