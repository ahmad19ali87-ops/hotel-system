@extends('layouts.app')

@section('content')
<div class="container my-4">

    <h2 class="mb-4">{{ __('إضافة بلاغ صيانة جديد') }}</h2>

    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <form action="{{ route('maintenance.store') }}" method="POST">
        @csrf

        <div class="mb-3">
            <label>{{ __('الغرفة') }}</label>
            <select name="room_id" required class="form-select">
                <option value="">{{ __('اختر الغرفة') }}</option>
                @foreach($rooms as $room)
                    <option value="{{ $room->id }}" @selected(old('room_id') == $room->id)>{{ __('غرفة') }} {{ $room->room_number }}</option>
                @endforeach
            </select>
        </div>

        <div class="mb-3">
            <label>{{ __('نوع العطل') }}</label>
            <input type="text" name="issue_type" value="{{ old('issue_type') }}" required maxlength="255" class="form-control">
        </div>

        <div class="mb-3">
            <label>{{ __('الأولوية') }}</label>
            <select name="priority" class="form-select">
                <option value="low" @selected(old('priority') === 'low')>{{ __('منخفضة') }}</option>
                <option value="normal" @selected(old('priority', 'normal') === 'normal')>{{ __('عادية') }}</option>
                <option value="high" @selected(old('priority') === 'high')>{{ __('عالية') }}</option>
                <option value="urgent" @selected(old('priority') === 'urgent')>{{ __('عاجلة') }}</option>
            </select>
        </div>

        <div class="mb-3"><label>{{ __('ملاحظات') }}</label><textarea name="notes" maxlength="4000" class="form-control">{{ old('notes') }}</textarea></div>

        <button class="btn btn-success w-100">{{ __('حفظ البلاغ') }}</button>

    </form>

</div>
@endsection
