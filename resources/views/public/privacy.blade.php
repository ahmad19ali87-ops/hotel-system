@extends('layouts.app')

@section('title', __('سياسة الخصوصية'))

@section('content')
<div class="row justify-content-center py-4">
    <div class="col-12 col-lg-9">
        <div class="card border-0 shadow rounded-3">
            <div class="card-body p-4">
            @if(app()->getLocale() === 'en')
                <h1 class="h4 fw-bold">Privacy policy — Fondoq Plus</h1>
                <p class="text-muted small">Applies to this website and the guest app. Last updated: 30 December 2026.</p>

                <h2 class="h6 fw-bold mt-3">What we collect</h2>
                <ul>
                    <li>Account: name, email, phone and password (stored hashed). With Google sign-in: name, email, picture and Google account identifier.</li>
                    <li>Profile and stay details that you or hotel reception enter: nationality, date of birth, address, identity document type and number, and copies of identity documents.</li>
                    <li>Your bookings, invoices, messages, reviews and complaints.</li>
                    <li>Technical data such as IP address and browser or device type, used for security.</li>
                </ul>

                <h2 class="h6 fw-bold mt-3">Why we use it</h2>
                <p>To create and protect your account, manage bookings and stays, issue invoices, let you contact the hotel, and send you verification codes and notices. We do not sell your data and we do not show third-party ads.</p>

                <h2 class="h6 fw-bold mt-3">Who receives it</h2>
                <ul>
                    <li>The hotel you book with or contact, and its authorised staff.</li>
                    <li>Service providers that run the service: our hosting and email provider, Google for sign-in, and ui-avatars.com, which receives your name to draw a picture when you have none.</li>
                    <li>Authorities where the law requires it.</li>
                </ul>

                <h2 class="h6 fw-bold mt-3">Security, retention and deletion</h2>
                <p>The connection is encrypted and identity documents are stored privately. Account data is kept while the account exists. You can <a href="{{ route('account.delete') }}">delete your account</a>; hotel booking, stay and invoice records are kept for the hotel's accounting and reception records.</p>

                <h2 class="h6 fw-bold mt-3">Contact</h2>
                <p class="mb-0">To see or correct your data, or to ask about this policy: <a href="mailto:info@ahmadinsights.online">info@ahmadinsights.online</a></p>
            @else
                <h1 class="h4 fw-bold">سياسة الخصوصية — فندق بلس+</h1>
                <p class="text-muted small">تسري على هذا الموقع وتطبيق النزلاء. آخر تحديث: 30 كانون الأول/ديسمبر 2026.</p>

                <h2 class="h6 fw-bold mt-3">ما نجمعه</h2>
                <ul>
                    <li>الحساب: الاسم والبريد والهاتف وكلمة المرور (مخزنة مشفرة بشكل لا يُسترجع). وعند الدخول بحساب Google: الاسم والبريد والصورة ومعرّف حساب Google.</li>
                    <li>بيانات الملف الشخصي والإقامة التي تدخلها أنت أو استقبال الفندق: الجنسية وتاريخ الميلاد والعنوان ونوع الوثيقة الثبوتية ورقمها وصور الوثائق.</li>
                    <li>حجوزاتك وفواتيرك ورسائلك وتقييماتك وشكاواك.</li>
                    <li>بيانات تقنية مثل عنوان IP ونوع المتصفح أو الجهاز، لأغراض الحماية.</li>
                </ul>

                <h2 class="h6 fw-bold mt-3">لماذا نستخدمها</h2>
                <p>لإنشاء حسابك وحمايته، وإدارة الحجوزات والإقامات، وإصدار الفواتير، وتمكينك من مراسلة الفندق، وإرسال رموز التحقق والإشعارات. لا نبيع بياناتك ولا نعرض إعلانات من أطراف أخرى.</p>

                <h2 class="h6 fw-bold mt-3">من يطلع عليها</h2>
                <ul>
                    <li>الفندق الذي تحجز لديه أو تراسله، وموظفوه المخولون.</li>
                    <li>مزودو خدمات تشغيل النظام: مزود الاستضافة والبريد، وGoogle لتسجيل الدخول، وخدمة ui-avatars.com التي يصلها اسمك لرسم صورة بديلة إن لم تكن لك صورة.</li>
                    <li>الجهات الرسمية حين يوجب القانون ذلك.</li>
                </ul>

                <h2 class="h6 fw-bold mt-3">الحماية والاحتفاظ والحذف</h2>
                <p>الاتصال مشفر، ووثائق الهوية محفوظة في مكان خاص. تبقى بيانات الحساب ما دام الحساب قائماً. يمكنك <a href="{{ route('account.delete') }}">حذف حسابك</a>، وتبقى سجلات الحجز والإقامة والفواتير ضمن سجلات الفندق المحاسبية وسجل الاستقبال.</p>

                <h2 class="h6 fw-bold mt-3">التواصل</h2>
                <p class="mb-0">للاطلاع على بياناتك أو تصحيحها، أو للسؤال عن هذه السياسة: <a href="mailto:info@ahmadinsights.online">info@ahmadinsights.online</a></p>
            @endif
            </div>
        </div>
    </div>
</div>
@endsection
