@extends('layouts.app')

@section('content')
<div class="container my-4">
    <div class="d-flex align-items-center justify-content-between mb-4">
        <h2 class="mb-0">{{ __('🧹 مهام وإدارة التنظيف') }}</h2>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white py-3">
            <h5 class="mb-0 text-primary">{{ __('الغرف المطلوب تنظيفها') }}</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">{{ __('رقم الغرفة') }}</th>
                            <th>{{ __('نوع الغرفة') }}</th>
                            <th>{{ __('الحالة الحالية') }}</th>
                            <th class="text-end pe-3">{{ __('الإجراء') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rooms as $room)
                            <tr>
                                <td class="ps-3 fw-bold">{{ __('غرفة') }} {{ $room->room_number }}</td>
                                <td>{{ $room->type?->name ?? '—' }}</td>
                                <td>
                                    <span class="badge bg-warning text-dark">{{ __('بحاجة لتنظيف') }}</span>
                                </td>
                                <td class="text-end pe-3">
                                    <form method="POST" action="{{ route('cleaning.complete', $room) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-success">
                                            {{ __('✓ تم التنظيف') }}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center py-4 text-muted">
                                    {{ __('🎉 جميع الغرف نظيفة حالياً، لا توجد غرف تنتظر التنظيف.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white py-3">
            <h5 class="mb-0 text-secondary">{{ __('سجل آخر مهام التنظيف المنجزة') }}</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">{{ __('الغرفة') }}</th>
                            <th>{{ __('الموظف المنفذ') }}</th>
                            <th class="text-end pe-3">{{ __('وقت الإنجاز') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentLogs as $log)
                            <tr>
                                <td class="ps-3 fw-bold">{{ __('غرفة') }} {{ $log->room?->room_number ?? '—' }}</td>
                                <td>{{ $log->cleaner?->name ?? '—' }}</td>
                                <td class="text-end pe-3 text-muted">{{ $log->cleaned_at }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="text-center py-4 text-muted">
                                    {{ __('لا يوجد سجل لعمليات التنظيف حتى الآن.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
