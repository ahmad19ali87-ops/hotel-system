@extends('layouts.app')

@section('content')
<div class="container my-4">

    <h2 class="mb-4">{{ __('تعديل بلاغ صيانة') }}</h2>

    <form action="{{ route('maintenance.update', $maintenance->id) }}" method="POST">
        @csrf @method('PUT')

        @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        <div class="mb-3"><label>{{ __('الغرفة') }}</label>
            <select name="room_id" required class="form-select">
                @foreach($rooms as $room)
                    <option value="{{ $room->id }}" @selected(old('room_id', $maintenance->room_id) == $room->id)>{{ __('غرفة') }} {{ $room->room_number }}</option>
                @endforeach
            </select>
        </div>
        <div class="mb-3"><label>{{ __('نوع العطل') }}</label><input type="text" name="issue_type" required class="form-control" value="{{ old('issue_type', $maintenance->issue_type) }}"></div>
        <div class="mb-3"><label>{{ __('الأولوية') }}</label>
            <select name="priority" class="form-select">
                @foreach(['low' => __('منخفضة'), 'normal' => __('عادية'), 'high' => __('عالية'), 'urgent' => __('عاجلة')] as $value => $label)
                    <option value="{{ $value }}" @selected(old('priority', $maintenance->priority) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="mb-3"><label>{{ __('ملاحظات') }}</label><textarea name="notes" class="form-control">{{ old('notes', $maintenance->notes) }}</textarea></div>

        <div class="mb-3">
            <label>{{ __('الحالة') }}</label>
            <select name="status" class="form-select">
                <option value="open" {{ $maintenance->status === 'open' ? 'selected' : '' }}>{{ __('مفتوح') }}</option>
                <option value="in_progress" {{ $maintenance->status === 'in_progress' ? 'selected' : '' }}>{{ __('قيد التنفيذ') }}</option>
                <option value="closed" {{ $maintenance->status === 'closed' ? 'selected' : '' }}>{{ __('مغلق') }}</option>
            </select>
        </div>


        <button class="btn btn-success w-100">{{ __('تحديث البلاغ') }}</button>

    </form>

</div>
@endsection
