@extends('layouts.app')

@section('content')
<div class="container my-4">
    @if($errors->any())
        <div class="alert alert-danger mb-3">{{ $errors->first() }}</div>
    @endif

    <h2 class="mb-4">{{ __('إنشاء حجز جديد') }}</h2>

    <form action="{{ route('bookings.store') }}" method="POST">
        @csrf

        <div class="mb-3">
            <label class="form-label fw-bold">{{ __('الغرفة') }}</label>
            <select name="room_id" class="form-select" required>
                @foreach($rooms as $room)
                    <option value="{{ $room->id }}">
                        {{ __('غرفة رقم :p1 (:p2 - :p3 ل.س / $:p4 USD)', ['p1' => $room->room_number, 'p2' => $room->type?->name ?? __('عادية'), 'p3' => number_format($room->price), 'p4' => number_format($room->price_usd ?? 0, 2)]) }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label fw-bold">{{ __('العملة المعتمدة للحساب والدفع') }}</label>
            <select name="currency" class="form-select" required>
                <option value="SYP" @selected(old('currency') === 'SYP')>{{ __('🇸🇾 الليرة السورية (ل.س)') }}</option>
                <option value="USD" @selected(old('currency') === 'USD')>{{ __('🇺🇸 الدولار الأمريكي ($ USD)') }}</option>
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label fw-bold">{{ __('اسم العميل / النزيل *') }}</label>
            <input type="text" name="guest_name" class="form-control" value="{{ old('guest_name') }}" required>
        </div>

        <div class="mb-3">
            <label class="form-label fw-bold">{{ __('هاتف العميل') }}</label>
            <input type="text" name="guest_phone" class="form-control" value="{{ old('guest_phone') }}" placeholder="09xxxxxxxx">
        </div>

        <div class="mb-3">
            <label class="form-label fw-bold">{{ __('البريد الإلكتروني للنزيل (اختياري)') }}</label>
            <input type="email" name="guest_email" class="form-control" value="{{ old('guest_email') }}" placeholder="guest@example.com">
            <div class="form-text text-muted">
                {{ __('يصل النزيل عبر هذا البريد إشعار فوري عند تسجيل الوصول والمغادرة مع الفاتورة الإلكترونية، ورابط تفعيل حسابه في حال لم يكن مسجلاً مسبقاً.') }}
            </div>
        </div>

        <div class="mb-3">
            <label>{{ __('تاريخ الدخول') }}</label>
            <input type="date" name="check_in" class="form-control">
        </div>

        <div class="mb-3">
            <label>{{ __('تاريخ الخروج') }}</label>
            <input type="date" name="check_out" class="form-control">
        </div>

        <button class="btn btn-success w-100">{{ __('حفظ الحجز') }}</button>

    </form>

</div>
@endsection
