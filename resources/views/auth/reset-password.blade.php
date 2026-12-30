@extends('layouts.app')

@section('title', __('تعيين كلمة المرور الجديدة'))

@section('content')
<div class="row justify-content-center py-5">
    <div class="col-12 col-sm-10 col-md-8 col-lg-5">
        <div class="card border-0 shadow-2xl rounded-3xl overflow-hidden">
            <div class="card-header bg-gradient-to-r from-blue-700 via-indigo-700 to-blue-900 text-white p-5 text-center border-0">
                <div class="w-16 h-16 rounded-2xl bg-white/10 backdrop-blur-md mx-auto d-flex align-items-center justify-content-center text-3xl mb-3 shadow-inner border border-white/20">
                    🔐
                </div>
                <h4 class="font-black text-2xl mb-1 text-white">{{ __('تعيين كلمة المرور الجديدة') }}</h4>
                <p class="text-xs text-blue-100 mb-0">{{ __('أدخل كلمة المرور الجديدة لتأكيد التغيير واستعادة حسابك') }}</p>
            </div>

            <div class="card-body p-4 sm:p-5">
                @if(session('status'))
                    <div class="alert alert-success rounded-2xl text-xs font-semibold mb-4 d-flex align-items-center gap-2 shadow-sm border border-success-subtle">
                        <span class="fs-4">📬</span>
                        <div>{{ __(session('status')) }}</div>
                    </div>
                @endif

                @if($errors->any())
                    <div class="alert alert-danger rounded-2xl text-xs font-semibold mb-4 d-flex align-items-center gap-2 shadow-sm">
                        <span>⚠️</span>
                        <div>{{ $errors->first() }}</div>
                    </div>
                @endif

                <form method="POST" action="{{ route('password.update') }}">
                    @csrf

                    @if(!empty($token))
                        <input type="hidden" name="token" value="{{ $token }}">
                    @else
                        <div class="mb-3 p-3 rounded-2xl bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-900">
                            <label for="token" class="form-label font-bold text-xs text-blue-900 dark:text-blue-200 d-flex justify-content-between">
                                <span>{{ __('كود التحقق والاستعادة (المكون من 6 أرقام)') }} <span class="text-rose-500">*</span></span>
                                <span class="text-xs text-muted font-normal">{{ __('وصلك عبر الإيميل') }}</span>
                            </label>
                            <input id="token" type="text" name="token" maxlength="60" class="form-control rounded-xl py-2.5 px-3 text-center text-lg font-monospace tracking-widest fw-bold @error('token') is-invalid @enderror" value="{{ old('token') }}" required autofocus placeholder="123456">
                            @error('token')
                                <div class="invalid-feedback text-xs font-bold">{{ $message }}</div>
                            @enderror
                            <div class="form-text text-[11px] text-muted text-center mt-1">
                                {{ __('أدخل الكود المستلم من') }} <strong>info@ahmadinsights.online</strong>
                            </div>
                        </div>
                    @endif

                    <div class="mb-3">
                        <label for="email" class="form-label font-bold text-xs text-slate-600 dark:text-slate-300">{{ __('البريد الإلكتروني المسجل') }} <span class="text-rose-500">*</span></label>
                        <input id="email" type="email" name="email" class="form-control rounded-xl py-2.5 px-3 text-sm @error('email') is-invalid @enderror" value="{{ old('email', $email ?? '') }}" required placeholder="your.email@example.com">
                        @error('email')
                            <div class="invalid-feedback text-xs font-bold">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label font-bold text-xs text-slate-600 dark:text-slate-300">{{ __('كلمة المرور الجديدة') }} <span class="text-rose-500">*</span></label>
                        <input id="password" type="password" name="password" class="form-control rounded-xl py-2.5 px-3 text-sm @error('password') is-invalid @enderror" required placeholder="••••••••">
                        @error('password')
                            <div class="invalid-feedback text-xs font-bold">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <label for="password_confirmation" class="form-label font-bold text-xs text-slate-600 dark:text-slate-300">{{ __('تأكيد كلمة المرور الجديدة') }} <span class="text-rose-500">*</span></label>
                        <input id="password_confirmation" type="password" name="password_confirmation" class="form-control rounded-xl py-2.5 px-3 text-sm" required placeholder="••••••••">
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-3 rounded-2xl font-bold shadow-lg shadow-blue-600/30 text-sm">
                        {{ __('حفظ كلمة المرور والدخول للحساب 🚀') }}
                    </button>
                </form>

                <div class="text-center mt-4 pt-3 border-top border-slate-100 dark:border-slate-800 d-flex justify-content-between align-items-center">
                    <a href="{{ route('login') }}" class="text-xs font-bold text-slate-500 hover:text-slate-800 text-decoration-none">
                        {!! __('&larr; العودة لتسجيل الدخول') !!}
                    </a>
                    <a href="{{ route('password.request') }}" class="text-xs font-bold text-blue-600 dark:text-blue-400 text-decoration-none">
                        {{ __('لم يصلك الكود؟ إعادة إرساله 🔄') }}
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

