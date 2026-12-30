@extends('layouts.app')

@section('content')
<div class="container my-4">

    <h2 class="mb-4">{{ __('تعديل نوع الغرفة') }}</h2>

    <form action="{{ route('room-types.update', $roomType->id) }}" method="POST">
        @csrf @method('PUT')

        <div class="mb-3">
            <label>{{ __('اسم النوع') }}</label>
            <input type="text" name="name" class="form-control" value="{{ $roomType->name }}">
        </div>

        <div class="mb-3">
            <label>{{ __('الوصف') }}</label>
            <textarea name="description" class="form-control">{{ $roomType->description }}</textarea>
        </div>

        <button class="btn btn-success w-100">{{ __('تحديث النوع') }}</button>

    </form>

</div>
@endsection
