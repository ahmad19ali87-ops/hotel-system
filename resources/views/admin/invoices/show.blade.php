@extends('layouts.app')

@section('content')
<div class="container my-4" style="max-width: 900px;">
    <style>
        @media print {
            header, footer, nav, .no-print, .btn, .custom-navbar { display: none !important; }
            body, main { background: #fff !important; margin: 0 !important; padding: 0 !important; }
            .invoice-wrapper { box-shadow: none !important; border: 0 !important; padding: 0 !important; margin: 0 !important; }
        }
        .invoice-wrapper {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 32px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            color: #1e293b;
            font-size: 13px;
        }
        .inv-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 14px;
            margin-bottom: 20px;
        }
        .inv-hotel-title {
            font-size: 22px;
            font-weight: bold;
            color: #0f172a;
            margin-bottom: 4px;
        }
        .inv-subtitle {
            font-size: 12px;
            color: #64748b;
            margin-bottom: 2px;
        }
        .badge-paid {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
            padding: 6px 14px;
            border-radius: 8px;
            font-weight: bold;
            font-size: 13px;
            display: inline-block;
        }
        .badge-unpaid {
            background: #fee2e2;
            color: #dc2626;
            border: 1px solid #fca5a5;
            padding: 6px 14px;
            border-radius: 8px;
            font-weight: bold;
            font-size: 13px;
            display: inline-block;
        }
        .inv-info-grid {
            display: flex;
            justify-content: space-between;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 16px;
            margin-bottom: 24px;
            gap: 16px;
        }
        .inv-info-col {
            flex: 1;
        }
        .inv-info-label {
            font-size: 11px;
            color: #64748b;
            font-weight: bold;
            margin-bottom: 4px;
        }
        .inv-info-val {
            font-size: 14px;
            font-weight: bold;
            color: #0f172a;
            margin-bottom: 2px;
        }
        .inv-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 24px;
        }
        .inv-table th {
            background: #f1f5f9;
            color: #0f172a;
            font-weight: bold;
            padding: 10px 12px;
            border: 1px solid #cbd5e1;
            text-align: right;
            font-size: 12px;
        }
        .inv-table td {
            padding: 10px 12px;
            border: 1px solid #cbd5e1;
            text-align: right;
            font-size: 13px;
        }
        .inv-bottom-section {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 30px;
            gap: 20px;
        }
        .inv-qr-box {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 14px;
            text-align: center;
            max-width: 240px;
        }
        .inv-qr-box svg, .inv-qr-box img {
            width: 120px;
            height: 120px;
            margin: 0 auto 8px auto;
            display: block;
        }
        .inv-totals-box {
            width: 320px;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 14px 16px;
        }
        .inv-totals-row {
            display: flex;
            justify-content: space-between;
            margin: 5px 0;
            font-size: 12px;
            color: #334155;
        }
        .inv-totals-final {
            font-size: 16px;
            font-weight: bold;
            color: #1d4ed8;
            border-top: 1px solid #cbd5e1;
            padding-top: 8px;
            margin-top: 8px;
        }
        .inv-signatures {
            display: flex;
            justify-content: space-around;
            margin-top: 40px;
            text-align: center;
            padding-top: 10px;
        }
        .inv-sign-line {
            border-bottom: 1px dotted #94a3b8;
            width: 170px;
            margin: 28px auto 4px auto;
        }
        .inv-footer {
            border-top: 1px solid #e2e8f0;
            margin-top: 24px;
            padding-top: 12px;
            text-align: center;
            font-size: 11px;
            color: #64748b;
        }
    </style>

    @php
        $hotel = $invoice->hotel;
        $hotelPhones = $hotel?->phones ? (json_decode($hotel->phones, true) ?: []) : [];
        if (!$hotelPhones && $hotel?->phone) $hotelPhones = [$hotel->phone];

        $currency = $invoice->currency ?: 'USD';
        $currSymbol = ($currency === 'USD') ? '$ USD' : __('ل.س');
        $isPaid = $invoice->status === 'paid';

        $checkIn = $invoice->booking?->check_in ? \Carbon\Carbon::parse($invoice->booking->check_in) : null;
        $checkOut = $invoice->booking?->check_out ? \Carbon\Carbon::parse($invoice->booking->check_out) : null;
        $nights = $invoice->nights ?: (($checkIn && $checkOut) ? max(1, $checkIn->diffInDays($checkOut)) : 1);
        $roomPricePerNight = $invoice->nightly_rate ?: round(((float) $invoice->amount) / $nights, 2);

        $cashier = $invoice->booking?->creator?->name ?? auth()->user()?->name ?? __('موظف الاستقبال');
        $dateStr = $invoice->created_at?->format('Y-m-d H:i') ?? date('Y-m-d H:i');
    @endphp

    {{-- Top Action Toolbar (No Print) --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 no-print">
        <a href="{{ route('invoices.index') }}" class="btn btn-outline-secondary btn-sm">
            {{ __('⬅️ العودة لقائمة الفواتير') }}
        </a>
        <div class="d-flex gap-2">
            @if(!$isPaid && in_array(auth()->user()->role, ['hotel_admin', 'reception', 'accountant', 'super_admin']))
                <button type="button" class="btn btn-success btn-sm font-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#payModal">
                    {{ __('💳 تسجيل سداد الفاتورة') }}
                </button>
            @endif
            <a href="{{ route('invoices.pdf', $invoice) }}?inline=1" target="_blank" class="btn btn-outline-primary btn-sm font-bold">
                {{ __('🖨️ طباعة الفاتورة (:p1)', ['p1' => ['a4' => 'A4', 'a5' => 'A5', 'thermal' => __('حراري 80مم')][$design['paper']] ?? 'A4']) }}
            </a>
            <a href="{{ route('invoices.pdf', $invoice) }}" class="btn btn-primary btn-sm font-bold">
                {{ __('⬇️ تنزيل كملف PDF') }}
            </a>
        </div>
    </div>

    {{-- Main Invoice Sheet (Desktop Design A4) --}}
    <style>
        .invoice-wrapper .inv-table th { background: {{ $design['accent'] }} !important; color: #fff !important; }
        .invoice-wrapper .inv-info-val, .invoice-wrapper .inv-info-label { color: {{ $design['accent'] }} !important; }
        @media print { .invoice-wrapper, .invoice-wrapper * { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
    <div class="invoice-wrapper">
        @include('invoices.partials.header', ['logoSrc' => $hotel?->logo_url])

        {{-- Info Grid (3 Columns) --}}
        <div class="inv-info-grid">
            <div class="inv-info-col">
                <div class="inv-info-label">{{ __('بيانات النزيل المستفيد') }}</div>
                <div class="inv-info-val">{{ $invoice->booking?->guest?->name ?? __('نزيل محترم') }}</div>
                <div style="font-size: 12px; color: #475569;">{{ __('الهاتف:') }} {{ $invoice->booking?->guest?->phone ?? '—' }}</div>
                @if($invoice->booking?->guest?->national_id || $invoice->booking?->guest?->id_number)
                    <div style="font-size: 11px; color: #64748b;">{{ __('الهوية/الجواز:') }} {{ $invoice->booking->guest->id_number ?: $invoice->booking->guest->national_id }}</div>
                @endif
            </div>
            <div class="inv-info-col">
                <div class="inv-info-label">{{ __('بيانات الغرفة والإقامة') }}</div>
                <div class="inv-info-val">{{ __('غرفة رقم') }} {{ $invoice->room?->room_number ?? '—' }}</div>
                <div style="font-size: 12px; color: #475569;">{{ __('تصنيف:') }} {{ $invoice->room?->room_type ?? __('غرفة فندقية') }}</div>
                <div style="font-size: 11px; color: #64748b;">
                    {{ $invoice->booking?->check_in }} ⬅️ {{ $invoice->booking?->check_out }} ({{ $nights }} {{ $nights > 1 ? __('ليالٍ') : __('ليلة') }})
                </div>
            </div>
            <div class="inv-info-col">
                <div class="inv-info-label">{{ __('رقم الفاتورة والمرجع') }}</div>
                <div class="inv-info-val">{{ $invoice->invoice_number }}</div>
                <div style="font-size: 12px; color: #475569;">{{ __('العملة المعتمدة: :p1 (:p2)', ['p1' => $currSymbol, 'p2' => $currency === 'USD' ? __('دولار أمريكي') : __('ليرة سورية')]) }}</div>
                <div style="font-size: 11px; color: #64748b;">{{ __('رقم الحجز: #') }}{{ $invoice->booking_id }}</div>
            </div>
        </div>

        {{-- Table --}}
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
                        <strong>{{ __('إقامة فندقية - غرفة رقم') }} {{ $invoice->room?->room_number ?? '—' }}</strong>
                        <span class="text-muted">{{ __('(:p1) · مدة الإقامة', ['p1' => $invoice->room?->room_type ?? __('غرفة')]) }} {{ $nights }} {{ $nights > 1 ? __('ليالٍ') : __('ليلة') }}</span>
                    </td>
                    <td style="text-align: center;">{{ $nights }}</td>
                    <td style="text-align: left;">{{ number_format($roomPricePerNight, 2) }} {{ $currSymbol }}</td>
                    <td style="text-align: left;"><strong>{{ number_format((float) $invoice->amount, 2) }} {{ $currSymbol }}</strong></td>
                </tr>
                @if((float) $invoice->service_amount > 0)
                    <tr>
                        <td>
                            <strong>{{ __('خدمات فندقية إضافية:') }}</strong> {{ $invoice->service_description ?: __('خدمات وضيافة إضافية') }}
                        </td>
                        <td style="text-align: center;">1</td>
                        <td style="text-align: left;">{{ number_format((float) $invoice->service_amount, 2) }} {{ $currSymbol }}</td>
                        <td style="text-align: left;"><strong>{{ number_format((float) $invoice->service_amount, 2) }} {{ $currSymbol }}</strong></td>
                    </tr>
                @endif
                @if((float) $invoice->tax > 0)
                    <tr>
                        <td>
                            <strong>{{ __('الضريبة والرسوم الفندقية:') }}</strong> {{ $invoice->tax_name ?: __('الضريبة الرسمية') }}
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

        {{-- Bottom Section: QR Code (Right) and Totals Box (Left) --}}
        <div class="inv-bottom-section">
            {{-- QR Code Box --}}
            @if($design['show_qr'])
            <div class="inv-qr-box">
                @if(isset($qrCode) && $qrCode)
                    {!! $qrCode !!}
                @endif
                <div style="font-size: 11px; font-weight: bold; color: #0f172a; margin-top: 6px;">{{ $design['label_qr'] }}</div>
                <div style="font-size: 10px; color: #64748b; word-break: break-all; margin-top: 2px;">
                    /{{ $hotel?->slug ?: 'hotel' }}/invoices/{{ $invoice->id }}
                </div>
            </div>
            @else
            <div></div>
            @endif

            {{-- Totals Box --}}
            <div class="inv-totals-box">
                <div class="inv-totals-row">
                    <span>{{ __('المجموع الفرعي للإقامة:') }}</span>
                    <span>{{ number_format((float) $invoice->amount, 2) }} {{ $currSymbol }}</span>
                </div>
                @if((float) $invoice->service_amount > 0)
                    <div class="inv-totals-row">
                        <span>{{ __('الخدمات الإضافية:') }}</span>
                        <span>{{ number_format((float) $invoice->service_amount, 2) }} {{ $currSymbol }}</span>
                    </div>
                @endif
                @if((float) $invoice->tax > 0)
                    <div class="inv-totals-row">
                        <span>{{ __('الضريبة والرسوم:') }}</span>
                        <span>{{ number_format((float) $invoice->tax, 2) }} {{ $currSymbol }}</span>
                    </div>
                @endif
                <div class="inv-totals-row inv-totals-final">
                    <span>{{ $design['label_grand_total'] }}:</span>
                    <span>{{ number_format((float) $invoice->total, 2) }} {{ $currSymbol }}</span>
                </div>

                @if($isPaid && $invoice->payments->last())
                    <div style="font-size: 11px; color: #166534; margin-top: 8px; padding-top: 8px; border-top: 1px dashed #cbd5e1;">
                        {{ __('✓ تم السداد بواسطة:') }} {{ ['cash' => __('نقدًا'), 'card' => __('بطاقة دفع'), 'transfer' => __('تحويل بنكي')][$invoice->payments->last()->payment_method] ?? $invoice->payments->last()->payment_method }}
                        <br>{{ __('تاريخ السداد:') }} {{ $invoice->payments->last()->paid_at?->format('Y-m-d H:i') ?? $invoice->payments->last()->created_at?->format('Y-m-d H:i') }}
                    </div>
                @endif
            </div>
        </div>

        @if($design['show_signatures'])
        {{-- Signatures --}}
        <div class="inv-signatures">
            <div>
                <div style="font-weight: bold; font-size: 12px; color: #475569;">{{ $design['label_sign_guest'] }}</div>
                <div class="inv-sign-line"></div>
            </div>
            <div>
                <div style="font-weight: bold; font-size: 12px; color: #475569;">{{ $design['label_sign_cashier'] }}</div>
                <div class="inv-sign-line"></div>
            </div>
            <div>
                <div style="font-weight: bold; font-size: 12px; color: #475569;">{{ $design['label_sign_manager'] }}</div>
                <div class="inv-sign-line"></div>
            </div>
        </div>
        @endif

        @include('invoices.partials.footer')
    </div>
</div>

{{-- Payment Modal (If unpaid) --}}
@if(!$isPaid)
<div class="modal fade no-print" id="payModal" tabindex="-1" aria-labelledby="payModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="{{ route('invoices.pay', $invoice) }}" method="POST">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title font-bold" id="payModalLabel">{{ __('💳 تسجيل سداد الفاتورة') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">
                        {{ __('المبلغ المطلوب سداده:') }} <strong class="text-primary fs-5">{{ number_format((float) $invoice->total, 2) }} {{ $currSymbol }}</strong>
                    </p>
                    <div class="mb-3">
                        <label class="form-label font-bold">{{ __('طريقة الدفع:') }}</label>
                        <select name="payment_method" class="form-select" required>
                            <option value="cash">{{ __('نقداً (كاش)') }}</option>
                            <option value="card">{{ __('بطاقة بنكية / نقطة بيع POS') }}</option>
                            <option value="transfer">{{ __('تحويل بنكي') }}</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label font-bold">{{ __('رقم المرجع / الإيصال (اختياري):') }}</label>
                        <input type="text" name="transaction_id" class="form-control" placeholder="{{ __('رقم إيصال الدفع إن وجد') }}">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('إلغاء') }}</button>
                    <button type="submit" class="btn btn-success font-bold">{{ __('تأكيد السداد وإصدار الإيصال') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection
