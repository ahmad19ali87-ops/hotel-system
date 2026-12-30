@extends('layouts.app')

@section('content')
<div class="container my-4">

    <h2>{{ __('تحديث حالة الشكوى') }}</h2>

    <form action="{{ route('complaints.update', $complaint->id) }}" method="POST">
        @csrf @method('PUT')

        <div class="mb-3">
            <label>{{ __('الحالة') }}</label>
            <select name="status" class="form-select">
                <option value="new" {{ $complaint->status == 'new' ? 'selected' : '' }}>{{ __('جديدة') }}</option>
                <option value="in_progress" {{ $complaint->status == 'in_progress' ? 'selected' : '' }}>{{ __('قيد المعالجة') }}</option>
                <option value="closed" {{ $complaint->status == 'closed' ? 'selected' : '' }}>{{ __('مغلقة') }}</option>
            </select>
        </div>

        <div class="mb-3">
            <label>{{ __('رد الإدارة (اختياري)') }}</label>
            <textarea name="response" class="form-control" rows="4">{{ $complaint->response }}</textarea>
        </div>

        <button class="btn btn-success w-100">{{ __('تحديث الشكوى') }}</button>

    </form>

</div>
@endsection
