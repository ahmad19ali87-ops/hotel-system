@extends('errors.layout')

@section('title', __('تنبيه: تعارض أو إجراء تم تنفيذه مسبقاً'))
@section('code', __('409 - تعارض في الحالة'))
@section('icon', '⚠️')
@section('icon-bg', 'bg-warning-subtle text-warning')

@section('message')
{{ !empty($exception?->getMessage()) ? $exception->getMessage() : ($message ?? __('هذا الإجراء تم تنفيذه مسبقاً أو غير متاح في الحالة الحالية. يرجى مراجعة مشغل البرنامج في حال وجود استفسار.')) }}
@endsection

