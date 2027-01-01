@php
    $editable = ! in_array($booking->status, ['cancelled', 'checked_out'], true) && auth()->user()->role !== 'hotel_owner';
@endphp
<div class="card mt-4" id="companions">
    <div class="card-header fw-bold">{{ __('المرافقون في الغرفة') }} ({{ $booking->companions->count() }})</div>
    <div class="card-body">
        @if(session('status'))
            <div class="alert alert-success py-2">{{ session('status') }}</div>
        @endif

        @forelse($booking->companions as $companion)
            <div class="d-flex justify-content-between align-items-center border-bottom py-2">
                <div>
                    <a href="{{ route('guests.history', $companion) }}" class="fw-bold">{{ $companion->name }}</a>
                    <span class="text-muted small ms-2">{{ $companion->phone }} {{ $companion->id_number }}</span>
                </div>
                @if($editable)
                    <form action="{{ route('bookings.companions.destroy', [$booking, $companion]) }}" method="POST">
                        @csrf @method('DELETE')
                        <button class="btn btn-outline-danger btn-sm">{{ __('إزالة') }}</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="text-muted">{{ __('لا يوجد مرافقون.') }}</div>
        @endforelse

        @if($editable)
            <form method="GET" action="{{ route('bookings.edit', $booking) }}#companions" class="input-group mt-3">
                <input type="text" name="companion_q" class="form-control" value="{{ request('companion_q') }}" placeholder="{{ __('ابحث عن نزيل مسجل: الاسم أو الهاتف أو البريد أو رقم الهوية') }}">
                <button class="btn btn-outline-primary">{{ __('بحث') }}</button>
            </form>

            @if(request()->filled('companion_q'))
                @forelse($matches as $match)
                    <div class="d-flex justify-content-between align-items-center border-bottom py-2">
                        <div><span class="fw-bold">{{ $match->name }}</span> <span class="text-muted small ms-2">{{ $match->phone }} {{ $match->id_number }} {{ $match->email }}</span></div>
                        <form action="{{ route('bookings.companions.store', $booking) }}" method="POST">
                            @csrf
                            <input type="hidden" name="guest_id" value="{{ $match->id }}">
                            <button class="btn btn-success btn-sm">{{ __('إضافة') }}</button>
                        </form>
                    </div>
                @empty
                    <div class="text-muted mt-2">{{ __('لا يوجد نزيل مطابق.') }}</div>
                @endforelse
            @endif

            <form action="{{ route('bookings.companions.store', $booking) }}" method="POST" class="row g-2 mt-3">
                @csrf
                <div class="col-12 fw-bold small">{{ __('أو سجل مرافقاً جديداً') }}</div>
                <div class="col-md-4"><input name="name" class="form-control" placeholder="{{ __('اسم النزيل') }}" required></div>
                <div class="col-md-3"><input name="phone" class="form-control" placeholder="{{ __('هاتف النزيل') }}"></div>
                <div class="col-md-3"><input name="id_number" class="form-control" placeholder="{{ __('رقم الوثيقة') }}"></div>
                <div class="col-md-2"><button class="btn btn-primary w-100">{{ __('إضافة') }}</button></div>
            </form>
        @endif
    </div>
</div>
