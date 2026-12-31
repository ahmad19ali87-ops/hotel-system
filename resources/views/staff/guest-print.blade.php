@php
    $t = fn (string $ar, string $enText) => $en ? $enText : $ar;
    $idTypes = [
        'national_id' => $t('هوية وطنية', 'National ID'),
        'passport' => $t('جواز سفر', 'Passport'),
        'residence' => $t('إقامة', 'Residency permit'),
        'driver_license' => $t('رخصة قيادة', 'Driving licence'),
    ];
    $statuses = [
        'pending' => $t('قيد الانتظار', 'Pending'),
        'confirmed' => $t('محجوز', 'Confirmed'),
        'checked_in' => $t('مقيم', 'Staying'),
        'checked_out' => $t('غادر', 'Checked out'),
        'cancelled' => $t('ملغى', 'Cancelled'),
    ];
    $rows = [
        $t('الاسم الكامل', 'Full name') => $guest->full_name,
        $t('اسم الأب', "Father's name") => $guest->father_name,
        $t('الجنسية', 'Nationality') => $guest->nationality,
        $t('تاريخ الميلاد', 'Birth date') => $guest->birth_date,
        $t('نوع الوثيقة', 'Document type') => $idTypes[$guest->id_type] ?? $guest->id_type,
        $t('رقم الوثيقة', 'Document number') => $guest->id_number ?: $guest->national_id,
        $t('الهاتف', 'Phone') => $guest->phone,
        $t('البريد الإلكتروني', 'Email') => $guest->email,
        $t('العنوان', 'Address') => $guest->address,
        $t('ملاحظات', 'Notes') => $guest->notes,
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ $en ? 'en' : 'ar' }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
<meta charset="utf-8">
<title>{{ $t('بطاقة نزيل', 'Guest card') }} - {{ $guest->full_name }}</title>
<script>window.onload = () => setTimeout(() => window.print(), 400);</script>
<style>
    @page { size: A4; margin: 12mm; }
    * { box-sizing: border-box; }
    body { font-family: Tahoma, "Segoe UI", Arial, sans-serif; color: #0f172a; font-size: 12px; margin: 0 auto; max-width: 190mm; padding: 8px; }
    header { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #0f172a; padding-bottom: 8px; }
    h1 { margin: 0; font-size: 20px; }
    h2 { font-size: 13px; background: #f1f5f9; padding: 6px 10px; margin: 16px 0 8px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: start; vertical-align: top; }
    th { background: #f8fafc; }
    .info th { width: 30%; }
    tr { break-inside: avoid; }
    img { display: block; max-width: 100%; max-height: 120mm; margin: 0 auto 10px; border: 1px solid #cbd5e1; break-inside: avoid; }
    .sign { display: flex; justify-content: space-between; margin-top: 40px; break-inside: avoid; }
    .sign div { width: 40%; border-top: 1px solid #0f172a; padding-top: 6px; text-align: center; }
</style>
</head>
<body>
    <header>
        <div>
            <h1>{{ $hotel?->name ?? $t('الفندق', 'Hotel') }}</h1>
            <div>{{ $hotel?->address }} {{ $hotel?->phone }}</div>
        </div>
        <div>
            <strong>{{ $t('بطاقة تسجيل نزيل', 'Guest registration card') }}</strong><br>
            {{ now()->format('Y-m-d H:i') }}
        </div>
    </header>

    <h2>{{ $t('بيانات النزيل', 'Guest details') }}</h2>
    <table class="info">
        @foreach($rows as $label => $value)
            <tr><th>{{ $label }}</th><td dir="auto">{{ $value ?: '—' }}</td></tr>
        @endforeach
    </table>

    <h2>{{ $t('الإقامات في الفندق', 'Stays at the hotel') }} ({{ count($stays) }})</h2>
    <table>
        <tr>
            <th>{{ $t('الغرفة', 'Room') }}</th>
            <th>{{ $t('الوصول', 'Arrival') }}</th>
            <th>{{ $t('المغادرة', 'Departure') }}</th>
            <th>{{ $t('الليالي', 'Nights') }}</th>
            <th>{{ $t('الحالة', 'Status') }}</th>
            <th>{{ $t('المبلغ', 'Amount') }}</th>
        </tr>
        @forelse($stays as $s)
            <tr>
                <td>{{ $s['room_number'] }} - {{ $s['room_type'] }}</td>
                <td>{{ substr((string) $s['check_in'], 0, 10) }}</td>
                <td>{{ substr((string) $s['check_out'], 0, 10) }}</td>
                <td>{{ (int) $s['nights'] }}</td>
                <td>{{ $statuses[$s['status']] ?? $s['status'] }}</td>
                <td>
                    @if($s['is_companion'])
                        {{ $t('مرافق', 'Companion') }}
                    @else
                        <span dir="ltr">{{ number_format($s['invoice_total'], 2) }} {{ $s['currency'] }}</span>
                        - {{ $s['is_paid'] ? $t('مسدد', 'Paid') : $t('غير مسدد', 'Unpaid') }}
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6">{{ $t('لا توجد إقامات.', 'No stays.') }}</td></tr>
        @endforelse
    </table>

    @if($images)
        <h2>{{ $t('صور الوثائق', 'Document images') }}</h2>
        @foreach($images as $src)
            <img src="{{ $src }}" alt="">
        @endforeach
    @endif

    <div class="sign">
        <div>{{ $t('توقيع النزيل', 'Guest signature') }}</div>
        <div>{{ $t('موظف الاستقبال', 'Receptionist') }}</div>
    </div>
</body>
</html>
