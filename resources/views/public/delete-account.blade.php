@extends('layouts.app')

@section('title', __('حذف الحساب'))

@section('content')
<div class="row justify-content-center py-4">
    <div class="col-12 col-md-9 col-lg-7">
        <div class="card border-0 shadow rounded-3">
            <div class="card-body p-4">
                <h1 class="h4 fw-bold mb-3">{{ __('حذف حسابك في فندق بلس+') }}</h1>

                @if(session('deleted'))
                    <div class="alert alert-success mb-0">{{ __('تم حذف حسابك.') }}</div>
                @else
                    @if(app()->getLocale() === 'en')
                        <p>Deleting your account is immediate and cannot be undone.</p>
                        <p class="fw-bold mb-1">Deleted</p>
                        <ul>
                            <li>Your account, profile details and photo.</li>
                            <li>Your messages, reviews, complaints and notifications.</li>
                            <li>Upcoming bookings made with the account are cancelled.</li>
                        </ul>
                        <p class="fw-bold mb-1">Kept by the hotel</p>
                        <p>Records of bookings and stays with their invoices, including the guest details and identity documents recorded by reception, remain in the hotel's accounting and reception records without any link to an account.</p>
                    @else
                        <p>حذف الحساب فوري ولا يمكن التراجع عنه.</p>
                        <p class="fw-bold mb-1">ما يُحذف</p>
                        <ul>
                            <li>حسابك وبيانات ملفك الشخصي وصورتك.</li>
                            <li>رسائلك وتقييماتك وشكاواك وإشعاراتك.</li>
                            <li>تُلغى الحجوزات القادمة المسجلة بالحساب.</li>
                        </ul>
                        <p class="fw-bold mb-1">ما يبقى لدى الفندق</p>
                        <p>سجلات الحجوزات والإقامات وفواتيرها، ومنها بيانات النزيل ووثائق الهوية التي سجلها الاستقبال، تبقى في سجلات الفندق المحاسبية وسجل الاستقبال دون ارتباط بأي حساب.</p>
                    @endif

                    @if($errors->any())
                        <div class="alert alert-danger">{{ $errors->first() }}</div>
                    @endif

                    @auth
                        @if(auth()->user()->role === 'guest')
                            <form method="POST" action="{{ route('account.delete.destroy') }}">
                                @csrf
                                <label class="form-label" for="confirm_email">{{ __('للتأكيد، اكتب بريد حسابك') }} (<span dir="ltr">{{ auth()->user()->email }}</span>)</label>
                                <input type="email" dir="ltr" class="form-control mb-3" id="confirm_email" name="confirm_email" required autocomplete="off">
                                <button type="submit" class="btn btn-danger w-100">{{ __('حذف حسابي نهائياً') }}</button>
                            </form>
                        @else
                            <div class="alert alert-warning mb-0">{{ __('حذف الحساب من هنا متاح لحسابات النزلاء فقط.') }}</div>
                        @endif
                    @else
                        <p>{{ __('سجل الدخول إلى حسابك ثم ارجع إلى هذه الصفحة لحذفه. إن تعذر ذلك فراسلنا من بريد الحساب على') }}
                            <a href="mailto:info@ahmadinsights.online" dir="ltr">info@ahmadinsights.online</a></p>
                        <a href="{{ route('login') }}" class="btn btn-primary w-100">{{ __('تسجيل الدخول') }}</a>
                    @endauth
                @endif

                <p class="small text-muted mt-3 mb-0"><a href="{{ route('privacy') }}">{{ __('سياسة الخصوصية') }}</a></p>
            </div>
        </div>
    </div>
</div>
@endsection
