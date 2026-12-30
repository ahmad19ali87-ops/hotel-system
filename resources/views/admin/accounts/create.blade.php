@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-2xl py-8 px-4">
    <div class="mb-6 flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">{{ __('إضافة عملية مالية جديدة') }}</h1>
            <p class="text-sm text-slate-500 mt-1">{{ __('تسجيل إيراد أو مصروف يدوي في قيود الحسابات') }}</p>
        </div>
        <a href="{{ route('accounts.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50">
            {{ __('← عودة للحسابات') }}
        </a>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <form action="{{ route('accounts.store') }}" method="POST" class="space-y-5">
            @csrf

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">{{ __('نوع العملية') }} <span class="text-rose-500">*</span></label>
                    <select name="type" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-blue-600 focus:outline-none focus:ring-1 focus:ring-blue-600">
                        <option value="income" @selected(old('type') === 'income')>{{ __('📥 إيراد (وارد)') }}</option>
                        <option value="expense" @selected(old('type') === 'expense')>{{ __('📤 مصروف (صادر)') }}</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">{{ __('العملة') }} <span class="text-rose-500">*</span></label>
                    <select name="currency" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-blue-600 focus:outline-none focus:ring-1 focus:ring-blue-600">
                        <option value="SYP" @selected(old('currency') === 'SYP')>{{ __('ليرة سورية (ل.س)') }}</option>
                        <option value="USD" @selected(old('currency') === 'USD')>{{ __('دولار أمريكي ($ USD)') }}</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1">{{ __('البيان / عنوان العملية') }} <span class="text-rose-500">*</span></label>
                <input type="text" name="title" value="{{ old('title') }}" required placeholder="{{ __('مثال: شراء منظفات، صيانة مكيفات، دفعة استشارات...') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-blue-600 focus:outline-none focus:ring-1 focus:ring-blue-600">
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">{{ __('المبلغ') }} <span class="text-rose-500">*</span></label>
                    <input type="number" step="0.01" name="amount" value="{{ old('amount') }}" required min="0" placeholder="0.00" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-blue-600 focus:outline-none focus:ring-1 focus:ring-blue-600">
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">{{ __('تاريخ العملية') }} <span class="text-rose-500">*</span></label>
                    <input type="date" name="transaction_date" value="{{ old('transaction_date', now()->toDateString()) }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-blue-600 focus:outline-none focus:ring-1 focus:ring-blue-600">
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1">{{ __('ملاحظات إضافية') }}</label>
                <textarea name="notes" rows="3" placeholder="{{ __('أي تفاصيل أو مستندات داعمة...') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-blue-600 focus:outline-none focus:ring-1 focus:ring-blue-600">{{ old('notes') }}</textarea>
            </div>

            <div class="flex items-center justify-end gap-3 pt-3">
                <a href="{{ route('accounts.index') }}" class="rounded-xl border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">{{ __('إلغاء') }}</a>
                <button type="submit" class="rounded-xl bg-slate-900 px-6 py-2.5 text-sm font-semibold text-white shadow hover:bg-slate-800">{{ __('حفظ العملية المالية') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection
