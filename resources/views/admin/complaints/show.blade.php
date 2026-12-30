@extends('layouts.app')

@section('content')
<div class="container my-4">

    <h2>{{ $complaint->title }}</h2>

    <div class="card p-3 shadow mb-4">
        <p><strong>{{ __('العميل:') }}</strong> {{ $complaint->guest->name ?? '-' }}</p>
        <p><strong>{{ __('الحجز:') }}</strong> {{ $complaint->booking ? '#'.$complaint->booking->id : '-' }}</p>
        <p><strong>{{ __('الغرفة:') }}</strong> {{ $complaint->room ? __('غرفة ').$complaint->room->room_number : '-' }}</p>
        <p><strong>{{ __('الحالة:') }}</strong> {{ $complaint->status }}</p>
        <hr>
        <p><strong>{{ __('نص الشكوى:') }}</strong></p>
        <p>{{ $complaint->message }}</p>
        @if($complaint->response)
            <hr>
            <p><strong>{{ __('رد الإدارة:') }}</strong></p>
            <p>{{ $complaint->response }}</p>
        @endif
    </div>

</div>
@endsection
