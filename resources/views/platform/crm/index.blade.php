@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-7xl py-6 px-4">
    {{-- Header --}}
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 pb-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-indigo-600 mb-1">
                <a href="{{ route('platform.hotels.index') }}" class="hover:underline text-indigo-600">{{ __('لوحة تحكم المنصة') }}</a>
                <span>/</span>
                <span class="text-slate-500">{{ __('نظام CRM والاشتراكات المدمج') }}</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black text-slate-900 flex items-center gap-2">
                <span>{{ __('💼 المركز الشامل لإدارة العملاء والاشتراكات (Platform CRM)') }}</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                {{ __('إدارة الفنادق المشتركة، الباقات والاشتراكات، الفواتير، تذاكر الدعم الفني، مسار المبيعات، فريق العمل، والحملات التسويقية') }}
            </p>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" class="btn btn-outline-primary btn-sm font-bold shadow-sm d-flex align-items-center gap-1.5" data-bs-toggle="modal" data-bs-target="#assignSubModal">
                <span>➕</span>
                <span>{{ __('تعيين / تجديد اشتراك فندق') }}</span>
            </button>
            <button type="button" class="btn btn-primary btn-sm font-bold shadow-sm d-flex align-items-center gap-1.5" data-bs-toggle="modal" data-bs-target="#newLeadModal">
                <span>🎯</span>
                <span>{{ __('إضافة عميل محتمل للمبيعات') }}</span>
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show mb-4 shadow-sm" role="alert">
            <div class="d-flex align-items-center gap-2">
                <span class="fs-5">✓</span>
                <div>{{ __(session('success')) }}</div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show mb-4 shadow-sm" role="alert">
            <div class="d-flex align-items-center gap-2">
                <span class="fs-5">✕</span>
                <div>{{ __(session('error')) }}</div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show mb-4 shadow-sm" role="alert">
            <div class="font-bold mb-1">{{ __('يرجى تصحيح الأخطاء التالية:') }}</div>
            <ul class="mb-0 text-sm list-disc ps-5">
                @foreach($errors->all() as $error)
                    <li>{{ __($error) }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif


    {{-- Top SaaS & CRM Financial Metrics Bar --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 mb-6">
        {{-- MRR USD --}}
        <div class="card p-3 shadow-sm border border-slate-200 bg-white rounded-2xl">
            <span class="text-[11px] font-bold text-slate-500 block">{{ __('الإيراد الشهري المتكرر (MRR USD)') }}</span>
            <div class="text-xl font-black text-emerald-600 mt-1">${{ number_format($mrrUSD, 2) }}</div>
            <div class="text-[10px] text-slate-400 mt-0.5">{{ __('ARR التقديري: $') }}{{ number_format($arrUSD, 2) }}</div>
        </div>

        {{-- MRR SYP --}}
        <div class="card p-3 shadow-sm border border-slate-200 bg-white rounded-2xl">
            <span class="text-[11px] font-bold text-slate-500 block">{{ __('الإيراد الشهري المتكرر (MRR ل.س)') }}</span>
            <div class="text-lg font-black text-blue-600 mt-1">{{ number_format($mrrSYP) }} <span class="text-xs">{{ __('ل.س') }}</span></div>
            <div class="text-[10px] text-slate-400 mt-0.5">{{ __('ARR التقديري: :p1 ل.س', ['p1' => number_format($arrSYP)]) }}</div>
        </div>

        {{-- Active Hotels & Subscriptions --}}
        <div class="card p-3 shadow-sm border border-slate-200 bg-white rounded-2xl">
            <span class="text-[11px] font-bold text-slate-500 block">{{ __('الفنادق المشتركة والنشطة') }}</span>
            <div class="text-xl font-black text-slate-800 mt-1">{{ $activeSubscriptionsCount }} {{ __('/ :p1 فندق', ['p1' => $totalHotels]) }}</div>
            <div class="text-[10px] text-amber-600 mt-0.5 font-bold">
                @if(count($expiringSubscriptions) > 0)
                    {{ __('⚠️ :p1 ينتهي خلال 7 أيام!', ['p1' => count($expiringSubscriptions)]) }}
                @else
                    {{ __('كل الاشتراكات الحالية مستقرة') }}
                @endif
            </div>
        </div>

        {{-- Support SLA --}}
        <div class="card p-3 shadow-sm border border-slate-200 bg-white rounded-2xl">
            <span class="text-[11px] font-bold text-slate-500 block">{{ __('تذاكر الدعم الفني المفتوحة') }}</span>
            <div class="text-xl font-black text-indigo-600 mt-1">{{ $openTicketsCount }} {{ __('تذكرة') }}</div>
            <div class="text-[10px] text-rose-600 mt-0.5 font-bold">
                {{ $urgentTicketsCount }} {{ __('تذاكر طارئة بحاجة رد فوري') }}
            </div>
        </div>

        {{-- Sales Pipeline --}}
        <div class="card p-3 shadow-sm border border-slate-200 bg-white rounded-2xl">
            <span class="text-[11px] font-bold text-slate-500 block">{{ __('مسار المبيعات والصفقات (Leads)') }}</span>
            <div class="text-xl font-black text-amber-600 mt-1">{{ $activeLeadsCount }} {{ __('صفقة جارية') }}</div>
            <div class="text-[10px] text-emerald-600 mt-0.5 font-bold">
                {{ $wonLeadsCount }} {{ __('صفقة رابحة تم تحويلها') }}
            </div>
        </div>
    </div>

    {{-- CRM Tabs Header --}}
    <div class="border-b border-slate-200 mb-6 bg-white rounded-2xl p-2 shadow-sm">
        <ul class="nav nav-pills flex flex-wrap gap-1 text-sm font-bold">
            <li class="nav-item">
                <a href="{{ route('platform.crm.index', ['tab' => 'overview']) }}" class="nav-link rounded-xl py-2 px-3.5 {{ $tab === 'overview' ? 'active bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                    {{ __('📊 نظرة عامة وتقارير SaaS') }}
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('platform.crm.index', ['tab' => 'hotels']) }}" class="nav-link rounded-xl py-2 px-3.5 {{ $tab === 'hotels' ? 'active bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                    {{ __('🏨 الفنادق المشتركة والعملاء (:p1)', ['p1' => $totalHotels]) }}
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('platform.crm.index', ['tab' => 'subscriptions']) }}" class="nav-link rounded-xl py-2 px-3.5 {{ $tab === 'subscriptions' ? 'active bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                    {{ __('💳 الباقات والاشتراكات (:p1)', ['p1' => count($plans)]) }}
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('platform.crm.index', ['tab' => 'invoices']) }}" class="nav-link rounded-xl py-2 px-3.5 {{ $tab === 'invoices' ? 'active bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                    {{ __('📄 فواتير المنصة والتحصيل') }}
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('platform.crm.index', ['tab' => 'support']) }}" class="nav-link rounded-xl py-2 px-3.5 {{ $tab === 'support' ? 'active bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                    {{ __('🎧 تذاكر الدعم الفني') }}
                    @if($openTicketsCount > 0)
                        <span class="badge bg-rose-500 text-white ms-1 text-[10px] rounded-full">{{ $openTicketsCount }}</span>
                    @endif
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('platform.crm.index', ['tab' => 'sales']) }}" class="nav-link rounded-xl py-2 px-3.5 {{ $tab === 'sales' ? 'active bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                    {{ __('🎯 المبيعات ومسار الصفقات') }}
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('platform.crm.index', ['tab' => 'team']) }}" class="nav-link rounded-xl py-2 px-3.5 {{ $tab === 'team' ? 'active bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                    {{ __('👥 فريق المنصة (:p1)', ['p1' => count($team)]) }}
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('platform.crm.index', ['tab' => 'marketing']) }}" class="nav-link rounded-xl py-2 px-3.5 {{ $tab === 'marketing' ? 'active bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                    {{ __('📣 التسويق وأكواد الخصم (:p1)', ['p1' => count($campaigns)]) }}
                </a>
            </li>
        </ul>
    </div>

    {{-- TAB 1: OVERVIEW & REPORTS --}}
    @if($tab === 'overview')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Expiring Soon Alert Box --}}
            <div class="lg:col-span-2 card shadow-sm border border-slate-200 bg-white rounded-2xl p-5">
                <div class="flex items-center justify-between mb-4 border-b pb-3">
                    <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                        <span>{{ __('⏰ اشتراكات تقترب من الانتهاء (خلال 7 أيام)') }}</span>
                        <span class="badge bg-amber-100 text-amber-800 border border-amber-300">{{ count($expiringSubscriptions) }}</span>
                    </h3>
                    <span class="text-xs text-slate-400">{{ __('تحتاج تواصل ومتابعة تجديد') }}</span>
                </div>

                @if(count($expiringSubscriptions) > 0)
                    <div class="space-y-3">
                        @foreach($expiringSubscriptions as $expSub)
                            <div class="flex items-center justify-between p-3.5 rounded-xl border border-amber-200 bg-amber-50/50">
                                <div>
                                    <div class="font-bold text-slate-900">{{ $expSub->hotel?->name }}</div>
                                    <div class="text-xs text-slate-500 mt-0.5">
                                        {{ __('الباقة:') }} <strong>{{ $expSub->plan?->name }}</strong> {{ __('· ينتهي بتاريخ:') }} <strong class="text-amber-800">{{ $expSub->expires_at?->format('Y-m-d') }}</strong> {{ __('(متبقي :p1 أيام)', ['p1' => $expSub->days_remaining]) }}
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <button class="btn btn-sm btn-outline-primary font-bold text-xs" data-bs-toggle="modal" data-bs-target="#assignSubModal" onclick="document.getElementById('modal_hotel_id').value = '{{ $expSub->hotel_id }}'; document.getElementById('modal_plan_id').value = '{{ $expSub->plan_id }}';">
                                        {{ __('🔄 تجديد فوري') }}
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-center py-8 text-slate-400">
                        <div class="text-3xl mb-1">🎉</div>
                        <div class="font-bold text-slate-600">{{ __('لا توجد اشتراكات تقترب من الانتهاء خلال هذا الأسبوع.') }}</div>
                    </div>
                @endif
            </div>

            {{-- Platform Revenue Summary --}}
            <div class="card shadow-sm border border-slate-200 bg-white rounded-2xl p-5">
                <h3 class="text-base font-bold text-slate-900 mb-3 border-b pb-3">{{ __('💰 ملخص إيرادات الاشتراكات المحصلة') }}</h3>
                <div class="space-y-4">
                    <div class="p-3 bg-emerald-50 rounded-xl border border-emerald-200">
                        <span class="text-xs text-emerald-800 font-bold block">{{ __('إجمالي التحصيل بالدولار الأمريكي') }}</span>
                        <div class="text-2xl font-black text-emerald-700 mt-1">${{ number_format($totalCollectedUSD, 2) }} USD</div>
                    </div>
                    <div class="p-3 bg-blue-50 rounded-xl border border-blue-200">
                        <span class="text-xs text-blue-800 font-bold block">{{ __('إجمالي التحصيل بالليرة السورية') }}</span>
                        <div class="text-xl font-black text-blue-700 mt-1">{{ number_format($totalCollectedSYP) }} {{ __('ل.س') }}</div>
                    </div>
                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 flex items-center justify-between text-xs">
                        <span>{{ __('فواتير بانتظار السداد:') }}</span>
                        <span class="font-black text-rose-600">{{ $unpaidInvoicesCount }} {{ __('فاتورة') }}</span>
                    </div>
                </div>
            </div>

            {{-- Plans Distribution --}}
            <div class="lg:col-span-3 card shadow-sm border border-slate-200 bg-white rounded-2xl p-5">
                <h3 class="text-base font-bold text-slate-900 mb-4 border-b pb-3">{{ __('📦 توزيع باقات الاشتراك على الفنادق النشطة') }}</h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    @foreach($plans as $p)
                        @php
                            $subsCount = $subscriptions->where('plan_id', $p->id)->where('status', 'active')->count();
                        @endphp
                        <div class="p-4 rounded-xl border border-slate-200 bg-slate-50 flex flex-col justify-between">
                            <div>
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-slate-900">{{ $p->name }}</span>
                                    @if($p->badge)
                                        <span class="badge bg-indigo-100 text-indigo-800 text-[10px]">{{ $p->badge }}</span>
                                    @endif
                                </div>
                                <div class="text-2xl font-black text-indigo-700 mt-2">{{ $subsCount }} {{ __('فندق مشترك') }}</div>
                                <div class="text-xs text-slate-500 mt-1">
                                    {{ $p->price_monthly_usd > 0 ? '$' . $p->price_monthly_usd . __(' USD / شهر') : number_format($p->price_monthly_syp) . __(' ل.س') }}
                                </div>
                            </div>
                            <div class="mt-3 pt-2 border-t border-slate-200 text-[11px] text-slate-400">
                                {{ __('الحد الأقصى للغرف:') }} {{ $p->max_rooms == -1 ? __('غير محدود') : $p->max_rooms }}
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    {{-- TAB 2: HOTELS & CLIENTS --}}
    @if($tab === 'hotels')
        <div class="card shadow-sm border border-slate-200 bg-white rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 bg-slate-50 flex items-center justify-between flex-wrap gap-2">
                <h3 class="text-base font-black text-slate-900 m-0">{{ __('قائمة الفنادق المشتركة والعملاء') }}</h3>
                <button class="btn btn-primary btn-sm font-bold text-xs" data-bs-toggle="modal" data-bs-target="#assignSubModal">
                    {{ __('➕ تعيين اشتراك جديد') }}
                </button>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-sm">
                    <thead class="bg-slate-100 text-slate-700 text-xs font-bold uppercase">
                        <tr>
                            <th class="ps-4">{{ __('الفندق والمدينة') }}</th>
                            <th>{{ __('الاشتراك الحالي') }}</th>
                            <th>{{ __('فترة الصلاحية') }}</th>
                            <th>{{ __('الأيام المتبقية') }}</th>
                            <th>{{ __('حالة الاشتراك') }}</th>
                            <th>{{ __('الغرف والنزلاء') }}</th>
                            <th class="text-end pe-4">{{ __('الإجراءات') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($hotelsWithSubs as $h)
                            @php
                                $sub = $h->currentSubscription;
                            @endphp
                            <tr>
                                <td class="ps-4">
                                    <div class="font-bold text-slate-900">{{ $h->name }}</div>
                                    <div class="text-xs text-slate-500">{{ $h->province ?: __('سوريا') }} · {{ $h->phone ?: '—' }}</div>
                                </td>
                                <td>
                                    @if($sub && $sub->plan)
                                        <span class="badge bg-indigo-50 text-indigo-700 border border-indigo-200 font-bold px-2 py-1">
                                            {{ $sub->plan->name }}
                                        </span>
                                        <div class="text-[11px] text-slate-400 mt-0.5">{{ $sub->billing_cycle === 'yearly' ? __('سنوي') : __('شهري') }} · {{ $sub->currency }}</div>
                                    @else
                                        <span class="badge bg-slate-100 text-slate-500 border">{{ __('بدون باقة محددة') }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if($sub)
                                        <div class="text-xs">
                                            {{ __('من:') }} {{ $sub->starts_at?->format('Y-m-d') }}<br>
                                            {{ __('إلى:') }} <strong class="text-slate-800">{{ $sub->expires_at?->format('Y-m-d') }}</strong>
                                        </div>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if($sub)
                                        @if($sub->is_expired)
                                            <span class="badge bg-rose-100 text-rose-800 border border-rose-300 font-bold">{{ __('منتهي الصلاحية') }}</span>
                                        @elseif($sub->is_expiring_soon)
                                            <span class="badge bg-amber-100 text-amber-800 border border-amber-300 font-bold">{{ __('باقي :p1 أيام ⚠️', ['p1' => $sub->days_remaining]) }}</span>
                                        @else
                                            <span class="badge bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">{{ __('باقي :p1 يوم', ['p1' => $sub->days_remaining]) }}</span>
                                        @endif
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if($sub)
                                        <span class="badge {{ $sub->status_badge_class }}">{{ $sub->status_label }}</span>
                                    @else
                                        <span class="badge bg-secondary">{{ __('غير مسجل') }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="text-xs">
                                        {{ __('الغرف:') }} <strong>{{ $h->rooms_count }}</strong>
                                        @if($sub?->plan && $sub->plan->max_rooms != -1)
                                            / {{ $sub->plan->max_rooms }}
                                        @endif
                                        <br>
                                        {{ __('الحجوزات:') }} {{ $h->bookings_count }}
                                    </div>
                                </td>
                                <td class="text-end pe-4">
                                    <button class="btn btn-outline-primary btn-sm font-bold text-xs" data-bs-toggle="modal" data-bs-target="#assignSubModal" onclick="document.getElementById('modal_hotel_id').value = '{{ $h->id }}';">
                                        {{ __('🔄 ترقية / تجديد') }}
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-8 text-slate-400">{{ __('لا توجد فنادق مسجلة في النظام.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($hotelsWithSubs->hasPages())
                <div class="p-3 border-t bg-slate-50">
                    {{ $hotelsWithSubs->links() }}
                </div>
            @endif
        </div>
    @endif

    {{-- TAB 3: SUBSCRIPTIONS & PLANS --}}
    @if($tab === 'subscriptions')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
            {{-- Plans Cards --}}
            @foreach($plans as $plan)
                <div class="card shadow-sm border border-slate-200 bg-white rounded-2xl p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <h3 class="text-lg font-black text-slate-900 m-0">{{ $plan->name }}</h3>
                            @if($plan->badge)
                                <span class="badge bg-indigo-100 text-indigo-800 font-bold">{{ $plan->badge }}</span>
                            @endif
                        </div>
                        <p class="text-xs text-slate-500 min-h-[36px]">{{ $plan->description }}</p>

                        <div class="my-4 p-3 bg-slate-50 rounded-xl border border-slate-200">
                            <div class="flex items-baseline justify-between mb-1">
                                <span class="text-xs text-slate-500 font-bold">{{ __('الاشتراك الشهري:') }}</span>
                                <span class="font-black text-slate-900">${{ $plan->price_monthly_usd }} USD <span class="text-xs text-slate-400">{{ __('(:p1 ل.س)', ['p1' => number_format($plan->price_monthly_syp)]) }}</span></span>
                            </div>
                            <div class="flex items-baseline justify-between">
                                <span class="text-xs text-slate-500 font-bold">{{ __('الاشتراك السنوي:') }}</span>
                                <span class="font-black text-emerald-700">${{ $plan->price_yearly_usd }} USD <span class="text-xs text-slate-400">{{ __('(:p1 ل.س)', ['p1' => number_format($plan->price_yearly_syp)]) }}</span></span>
                            </div>
                        </div>

                        <div class="text-xs font-bold text-slate-700 mb-2">{{ __('المزايا والحدود:') }}</div>
                        <ul class="text-xs text-slate-600 space-y-1.5 mb-4">
                            <li class="flex items-center gap-1.5">
                                <span class="text-emerald-500">✓</span>
                                <span>{{ __('عدد الغرف:') }} <strong>{{ $plan->max_rooms == -1 ? __('غير محدود') : $plan->max_rooms . __(' غرفة') }}</strong></span>
                            </li>
                            <li class="flex items-center gap-1.5">
                                <span class="text-emerald-500">✓</span>
                                <span>{{ __('حسابات المستخدمين:') }} <strong>{{ $plan->max_users == -1 ? __('غير محدود') : $plan->max_users . __(' مستخدم') }}</strong></span>
                            </li>
                            @foreach($plan->features_list as $feat)
                                <li class="flex items-center gap-1.5">
                                    <span class="text-emerald-500">✓</span>
                                    <span>{{ $feat }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="pt-3 border-t flex items-center justify-between text-xs flex-wrap gap-2">
                        <span class="badge {{ $plan->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
                            {{ $plan->is_active ? __('باقة نشطة ومتاحة') : __('معطلة') }}
                        </span>
                        <div class="flex items-center gap-1.5">
                            <button type="button" class="btn btn-sm btn-outline-primary font-bold text-xs" onclick='openEditPlanModal(@json($plan))'>
                                {{ __('✏️ تعديل') }}
                            </button>
                            <form action="{{ route('platform.crm.plans.destroy', $plan) }}" method="POST" class="d-inline" onsubmit="return confirm(@js(__('هل أنت متأكد من حذف هذه الباقة؟')))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger font-bold text-xs" title="{{ __('حذف الباقة') }}">
                                    🗑️
                                </button>
                            </form>
                            <button class="btn btn-sm btn-outline-secondary font-bold text-xs" data-bs-toggle="modal" data-bs-target="#assignSubModal" onclick="document.getElementById('modal_plan_id').value = '{{ $plan->id }}';">
                                {{ __('تعيين ➕') }}
                            </button>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Add New Plan Form Button --}}
        <div class="text-center mb-8">
            <button class="btn btn-outline-primary font-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#newPlanModal">
                {{ __('➕ إنشاء باقة اشتراك جديدة في النظام') }}
            </button>
        </div>

        {{-- Promo Codes & Discount Coupons Section in Subscriptions Tab --}}
        <div class="card shadow-sm border border-slate-200 bg-white rounded-2xl overflow-hidden mt-6">
            <div class="px-5 py-4 border-b border-slate-200 bg-slate-50 flex items-center justify-between flex-wrap gap-2">
                <div>
                    <h3 class="text-base font-black text-slate-900 m-0">{{ __('🏷️ أكواد الخصم والترويج لاشتراكات الفنادق') }}</h3>
                    <p class="text-xs text-slate-500 m-0 mt-0.5">{{ __('يمكنك إنشاء وتعديل أكواد الخصم التي يقدمها مندوبو المبيعات أو يدخلها الفندق عند الاشتراك') }}</p>
                </div>
                <button class="btn btn-primary btn-sm font-bold text-xs d-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#newCampaignModal" onclick="document.getElementById('campaign_redirect_tab').value = 'subscriptions';">
                    <span>➕</span>
                    <span>{{ __('إضافة كود خصم جديد') }}</span>
                </button>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-sm">
                    <thead class="bg-slate-100 text-slate-700 text-xs font-bold uppercase">
                        <tr>
                            <th class="ps-4">{{ __('اسم الحملة / الكود') }}</th>
                            <th>{{ __('كود الخصم (Promo Code)') }}</th>
                            <th>{{ __('قيمة / نسبة الخصم') }}</th>
                            <th>{{ __('مرات الاستخدام') }}</th>
                            <th>{{ __('فترة الصلاحية') }}</th>
                            <th>{{ __('الحالة') }}</th>
                            <th class="text-end pe-4">{{ __('الإجراءات') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($campaigns as $camp)
                            <tr>
                                <td class="ps-4">
                                    <div class="font-bold text-slate-900">{{ $camp->title }}</div>
                                    <div class="text-xs text-slate-500">{{ $camp->description ?: '—' }}</div>
                                </td>
                                <td>
                                    <span class="font-mono font-bold bg-indigo-50 border border-indigo-200 px-2.5 py-1 rounded text-indigo-700">{{ $camp->code }}</span>
                                </td>
                                <td>
                                    @if($camp->discount_percent > 0)
                                        <span class="font-black text-emerald-700">{{ $camp->discount_percent }}{{ __('% خصم') }}</span>
                                    @elseif($camp->discount_fixed > 0)
                                        <span class="font-black text-emerald-700">${{ $camp->discount_fixed }} {{ $camp->currency }}</span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="text-xs font-bold">{{ $camp->used_count }} / {{ $camp->max_uses == -1 ? __('غير محدود') : $camp->max_uses }}</span>
                                </td>
                                <td class="text-xs text-slate-500">
                                    {{ $camp->starts_at?->format('Y-m-d') }} ⬅️ {{ $camp->ends_at?->format('Y-m-d') ?: __('مستمرة دائماً') }}
                                </td>
                                <td>
                                    <span class="badge {{ $camp->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
                                        {{ $camp->is_active ? __('فعالة') : __('معطلة') }}
                                    </span>
                                </td>
                                <td class="text-end pe-4">
                                    <div class="inline-flex items-center gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-primary font-bold text-xs" onclick='openEditCampaignModal(@json($camp), "subscriptions")'>
                                            {{ __('✏️ تعديل') }}
                                        </button>
                                        <form action="{{ route('platform.crm.campaigns.toggle', $camp) }}" method="POST" class="d-inline">
                                            @csrf
                                            <input type="hidden" name="redirect_tab" value="subscriptions">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary font-bold text-xs">
                                                {{ $camp->is_active ? __('تعطيل') : __('تفعيل') }}
                                            </button>
                                        </form>
                                        <form action="{{ route('platform.crm.campaigns.destroy', $camp) }}" method="POST" class="d-inline" onsubmit="return confirm(@js(__('هل أنت متأكد من حذف كود الخصم هذا؟')))">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="redirect_tab" value="subscriptions">
                                            <button type="submit" class="btn btn-sm btn-outline-danger font-bold text-xs" title="{{ __('حذف الكود') }}">
                                                🗑️
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-6 text-slate-400">{{ __('لا توجد أكواد خصم مسجلة حالياً. اضغط "إضافة كود خصم جديد" بالأعلى لإنشاء أول كود.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- TAB 4: PLATFORM INVOICES & BILLING --}}
    @if($tab === 'invoices')
        <div class="card shadow-sm border border-slate-200 bg-white rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 bg-slate-50 flex items-center justify-between flex-wrap gap-2">
                <h3 class="text-base font-black text-slate-900 m-0">{{ __('سجل فواتير الاشتراكات والتحصيل المالي للمنصة') }}</h3>
                <button class="btn btn-primary btn-sm font-bold text-xs" data-bs-toggle="modal" data-bs-target="#newInvoiceModal">
                    {{ __('➕ إصدار فاتورة اشتراك جديدة') }}
                </button>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-sm">
                    <thead class="bg-slate-100 text-slate-700 text-xs font-bold uppercase">
                        <tr>
                            <th class="ps-4">{{ __('رقم الفاتورة') }}</th>
                            <th>{{ __('الفندق') }}</th>
                            <th>{{ __('الباقة') }}</th>
                            <th>{{ __('المبلغ والعملة') }}</th>
                            <th>{{ __('طريقة الدفع') }}</th>
                            <th>{{ __('الحالة') }}</th>
                            <th>{{ __('تاريخ التحصيل') }}</th>
                            <th class="text-end pe-4">{{ __('الإجراءات') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($invoices as $inv)
                            <tr>
                                <td class="ps-4 font-mono font-bold text-slate-900">{{ $inv->invoice_number }}</td>
                                <td>{{ $inv->hotel?->name }}</td>
                                <td>{{ $inv->plan?->name }}</td>
                                <td>
                                    @if($inv->currency === 'USD')
                                        <span class="font-bold text-slate-900">${{ number_format($inv->amount, 2) }} USD</span>
                                    @else
                                        <span class="font-bold text-slate-900">{{ number_format($inv->amount) }} {{ __('ل.س') }}</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge bg-slate-100 text-slate-700 border">{{ $inv->payment_method }}</span>
                                </td>
                                <td>
                                    @if($inv->status === 'paid')
                                        <span class="badge bg-emerald-100 text-emerald-800 border border-emerald-300 font-bold">{{ __('مسددة ✔') }}</span>
                                    @else
                                        <span class="badge bg-rose-100 text-rose-800 border border-rose-300 font-bold">{{ __('غير مسددة') }}</span>
                                    @endif
                                </td>
                                <td class="text-xs text-slate-500">
                                    {{ $inv->paid_at ? $inv->paid_at->format('Y-m-d H:i') : '—' }}
                                </td>
                                <td class="text-end pe-4">
                                    @if($inv->status === 'unpaid')
                                        <form action="{{ route('platform.crm.invoices.pay', $inv) }}" method="POST" class="d-inline" onsubmit="return confirm(@js(__('تأكيد تحصيل وسداد هذه الفاتورة؟')));">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success font-bold text-xs">
                                                {{ __('✔ تأكيد التحصيل') }}
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs text-emerald-600 font-bold">{{ __('محصلة') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-8 text-slate-400">{{ __('لا توجد فواتير اشتراك مسجلة حتى الآن.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($invoices->hasPages())
                <div class="p-3 border-t bg-slate-50">
                    {{ $invoices->links() }}
                </div>
            @endif
        </div>
    @endif

    {{-- TAB 5: SUPPORT TICKETS --}}
    @if($tab === 'support')
        <div class="card shadow-sm border border-slate-200 bg-white rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 bg-slate-50 flex items-center justify-between flex-wrap gap-2">
                <h3 class="text-base font-black text-slate-900 m-0">{{ __('صندوق تذاكر الدعم الفني للمنصة') }}</h3>
                <div class="flex items-center gap-2">
                    <a href="{{ route('platform.crm.index', ['tab' => 'support', 'ticket_status' => 'open']) }}" class="btn btn-outline-danger btn-sm font-bold text-xs">
                        {{ __('المفتوحة فقط') }}
                    </a>
                    <a href="{{ route('platform.crm.index', ['tab' => 'support']) }}" class="btn btn-outline-secondary btn-sm font-bold text-xs">
                        {{ __('الكل') }}
                    </a>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-sm">
                    <thead class="bg-slate-100 text-slate-700 text-xs font-bold uppercase">
                        <tr>
                            <th class="ps-4">{{ __('رقم التذكرة') }}</th>
                            <th>{{ __('الفندق والعميل') }}</th>
                            <th>{{ __('الموضوع والبيان') }}</th>
                            <th>{{ __('القسم') }}</th>
                            <th>{{ __('الأولوية') }}</th>
                            <th>{{ __('الحالة') }}</th>
                            <th>{{ __('آخر رد') }}</th>
                            <th class="text-end pe-4">{{ __('الإجراءات') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($tickets as $tck)
                            <tr>
                                <td class="ps-4 font-mono font-bold text-indigo-700">{{ $tck->ticket_number }}</td>
                                <td>
                                    <div class="font-bold text-slate-900">{{ $tck->hotel?->name }}</div>
                                    <div class="text-xs text-slate-500">{{ $tck->creator?->name }}</div>
                                </td>
                                <td>
                                    <div class="font-bold text-slate-800">{{ $tck->subject }}</div>
                                    <div class="text-xs text-slate-500 truncate max-w-xs">{{ $tck->latestMessage?->message }}</div>
                                </td>
                                <td>
                                    <span class="badge bg-slate-100 text-slate-700 border">{{ $tck->department_label }}</span>
                                </td>
                                <td>
                                    <span class="badge {{ $tck->priority_badge_class }}">{{ $tck->priority_label }}</span>
                                </td>
                                <td>
                                    <span class="badge {{ $tck->status_badge_class }}">{{ $tck->status_label }}</span>
                                </td>
                                <td class="text-xs text-slate-500">
                                    {{ $tck->last_reply_at ? $tck->last_reply_at->diffForHumans() : '—' }}
                                </td>
                                <td class="text-end pe-4">
                                    <a href="{{ route('platform.crm.tickets.show', $tck) }}" class="btn btn-primary btn-sm font-bold text-xs">
                                        {{ __('💬 فتح والمحادثة') }}
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-8 text-slate-400">{{ __('لا توجد تذاكر دعم فني في هذا القسم.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($tickets->hasPages())
                <div class="p-3 border-t bg-slate-50">
                    {{ $tickets->links() }}
                </div>
            @endif
        </div>
    @endif

    {{-- TAB 6: SALES PIPELINE & LEADS --}}
    @if($tab === 'sales')
        <div class="card shadow-sm border border-slate-200 bg-white rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 bg-slate-50 flex items-center justify-between flex-wrap gap-2">
                <h3 class="text-base font-black text-slate-900 m-0">{{ __('مسار المبيعات والعملاء المحتملين (Sales Pipeline)') }}</h3>
                <button class="btn btn-primary btn-sm font-bold text-xs" data-bs-toggle="modal" data-bs-target="#newLeadModal">
                    {{ __('➕ إضافة عميل محتمل') }}
                </button>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-sm">
                    <thead class="bg-slate-100 text-slate-700 text-xs font-bold uppercase">
                        <tr>
                            <th class="ps-4">{{ __('اسم الفندق / العميل') }}</th>
                            <th>{{ __('بيانات الاتصال') }}</th>
                            <th>{{ __('المصدر والمحافظة') }}</th>
                            <th>{{ __('الإيراد المتوقع') }}</th>
                            <th>{{ __('المسؤول من الفريق') }}</th>
                            <th>{{ __('مرحلة الصفقة') }}</th>
                            <th class="text-end pe-4">{{ __('تحديث المرحلة') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($leads as $lead)
                            <tr>
                                <td class="ps-4">
                                    <div class="font-bold text-slate-900">{{ $lead->hotel_name }}</div>
                                    <div class="text-xs text-slate-500">{{ __('المسؤول:') }} {{ $lead->name }}</div>
                                </td>
                                <td>
                                    <div class="text-xs">
                                        <div>📞 {{ $lead->phone ?: '—' }}</div>
                                        <div class="text-slate-400">✉️ {{ $lead->email ?: '—' }}</div>
                                    </div>
                                </td>
                                <td>
                                    <div class="text-xs">
                                        <span class="badge bg-slate-100 text-slate-700 border">{{ $lead->source }}</span>
                                        <div class="text-slate-500 mt-0.5">{{ $lead->province }}</div>
                                    </div>
                                </td>
                                <td>
                                    <span class="font-bold text-slate-900">${{ number_format($lead->expected_revenue) }} {{ $lead->currency }}</span>
                                </td>
                                <td class="text-xs text-slate-700 font-medium">
                                    {{ $lead->assignedAgent?->name ?? __('غير معين') }}
                                </td>
                                <td>
                                    <span class="badge {{ $lead->status_badge_class }}">{{ $lead->status_label }}</span>
                                </td>
                                <td class="text-end pe-4">
                                    <form action="{{ route('platform.crm.leads.status', $lead) }}" method="POST" class="d-inline-flex align-items-center gap-1">
                                        @csrf
                                        @method('PUT')
                                        <select name="status" class="form-select form-select-sm text-xs py-1" onchange="this.form.submit()">
                                            <option value="new" {{ $lead->status === 'new' ? 'selected' : '' }}>{{ __('جديد') }}</option>
                                            <option value="contacted" {{ $lead->status === 'contacted' ? 'selected' : '' }}>{{ __('تم التواصل') }}</option>
                                            <option value="demo_scheduled" {{ $lead->status === 'demo_scheduled' ? 'selected' : '' }}>{{ __('جدولة Demo') }}</option>
                                            <option value="proposal_sent" {{ $lead->status === 'proposal_sent' ? 'selected' : '' }}>{{ __('إرسال العرض') }}</option>
                                            <option value="won_converted" {{ $lead->status === 'won_converted' ? 'selected' : '' }}>{{ __('تمت الصفقة 🎉') }}</option>
                                            <option value="lost" {{ $lead->status === 'lost' ? 'selected' : '' }}>{{ __('خاسرة') }}</option>
                                        </select>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-8 text-slate-400">{{ __('لا يوجد عملاء محتملون في مسار المبيعات حالياً.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($leads->hasPages())
                <div class="p-3 border-t bg-slate-50">
                    {{ $leads->links() }}
                </div>
            @endif
        </div>
    @endif

    {{-- TAB 7: TEAM --}}
    @if($tab === 'team')
        <div class="card shadow-sm border border-slate-200 bg-white rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 bg-slate-50 flex items-center justify-between flex-wrap gap-2">
                <h3 class="text-base font-black text-slate-900 m-0">{{ __('فريق إدارة وتشغيل المنصة والدعم') }}</h3>
                <a href="{{ route('platform.admins.create') }}" class="btn btn-primary btn-sm font-bold text-xs">
                    {{ __('➕ إضافة عضو جديد للفريق') }}
                </a>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-sm">
                    <thead class="bg-slate-100 text-slate-700 text-xs font-bold uppercase">
                        <tr>
                            <th class="ps-4">{{ __('العضو') }}</th>
                            <th>{{ __('البريد الإلكتروني') }}</th>
                            <th>{{ __('الدور والصلاحية') }}</th>
                            <th>{{ __('الهاتف') }}</th>
                            <th>{{ __('حالة الحساب') }}</th>
                            <th class="text-end pe-4">{{ __('الإجراءات') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($team as $member)
                            <tr>
                                <td class="ps-4">
                                    <div class="font-bold text-slate-900">{{ $member->name }}</div>
                                    <div class="text-xs text-slate-400">{{ $member->job_title ?: __('طاقم المنصة') }}</div>
                                </td>
                                <td>{{ $member->email }}</td>
                                <td>
                                    <span class="badge bg-indigo-50 text-indigo-700 border border-indigo-200 font-bold">
                                        {{ $member->role }}
                                    </span>
                                </td>
                                <td>{{ $member->phone ?: '—' }}</td>
                                <td>
                                    <span class="badge bg-emerald-100 text-emerald-800 border border-emerald-300">{{ __('نشط') }}</span>
                                </td>
                                <td class="text-end pe-4">
                                    <a href="{{ route('platform.admins.edit', $member) }}" class="btn btn-outline-secondary btn-sm text-xs font-bold">
                                        {{ __('✏️ تعديل') }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- TAB 8: MARKETING & CAMPAIGNS --}}
    @if($tab === 'marketing')
        <div class="card shadow-sm border border-slate-200 bg-white rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 bg-slate-50 flex items-center justify-between flex-wrap gap-2">
                <h3 class="text-base font-black text-slate-900 m-0">{{ __('الحملات التسويقية وأكواد الخصم والترويج') }}</h3>
                <button class="btn btn-primary btn-sm font-bold text-xs" data-bs-toggle="modal" data-bs-target="#newCampaignModal">
                    {{ __('➕ إنشاء كود خصم / حملة') }}
                </button>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-sm">
                    <thead class="bg-slate-100 text-slate-700 text-xs font-bold uppercase">
                        <tr>
                            <th class="ps-4">{{ __('اسم الحملة') }}</th>
                            <th>{{ __('كود الخصم (Promo Code)') }}</th>
                            <th>{{ __('نسبة / قيمة الخصم') }}</th>
                            <th>{{ __('الاستخدامات') }}</th>
                            <th>{{ __('فترة الصلاحية') }}</th>
                            <th>{{ __('الحالة') }}</th>
                            <th class="text-end pe-4">{{ __('الإجراءات') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($campaigns as $camp)
                            <tr>
                                <td class="ps-4">
                                    <div class="font-bold text-slate-900">{{ $camp->title }}</div>
                                    <div class="text-xs text-slate-500">{{ $camp->description }}</div>
                                </td>
                                <td>
                                    <span class="font-mono font-bold bg-slate-100 border px-2 py-1 rounded text-indigo-700">{{ $camp->code }}</span>
                                </td>
                                <td>
                                    @if($camp->discount_percent > 0)
                                        <span class="font-black text-emerald-700">{{ $camp->discount_percent }}{{ __('% خصم') }}</span>
                                    @else
                                        <span class="font-black text-emerald-700">${{ $camp->discount_fixed }} {{ $camp->currency }}</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="text-xs font-bold">{{ $camp->used_count }} / {{ $camp->max_uses == -1 ? __('غير محدود') : $camp->max_uses }}</span>
                                </td>
                                <td class="text-xs text-slate-500">
                                    {{ $camp->starts_at?->format('Y-m-d') }} ⬅️ {{ $camp->ends_at?->format('Y-m-d') ?: __('مستمرة') }}
                                </td>
                                <td>
                                    <span class="badge {{ $camp->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
                                        {{ $camp->is_active ? __('فعالة') : __('معطلة') }}
                                    </span>
                                </td>
                                <td class="text-end pe-4">
                                    <div class="inline-flex items-center gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-primary font-bold text-xs" onclick='openEditCampaignModal(@json($camp), "marketing")'>
                                            {{ __('✏️ تعديل') }}
                                        </button>
                                        <form action="{{ route('platform.crm.campaigns.toggle', $camp) }}" method="POST" class="d-inline">
                                            @csrf
                                            <input type="hidden" name="redirect_tab" value="marketing">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary font-bold text-xs">
                                                {{ $camp->is_active ? __('تعطيل') : __('تفعيل') }}
                                            </button>
                                        </form>
                                        <form action="{{ route('platform.crm.campaigns.destroy', $camp) }}" method="POST" class="d-inline" onsubmit="return confirm(@js(__('هل أنت متأكد من حذف كود الخصم هذا؟')))">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="redirect_tab" value="marketing">
                                            <button type="submit" class="btn btn-sm btn-outline-danger font-bold text-xs" title="{{ __('حذف الكود') }}">
                                                🗑️
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-8 text-slate-400">{{ __('لا توجد حملات تسويقية مسجلة حالياً.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

{{-- MODAL: Assign / Renew Subscription --}}
<div class="modal fade" id="assignSubModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-2xl shadow-lg border-0">
            <form action="{{ route('platform.crm.subscriptions.assign') }}" method="POST">
                @csrf
                <div class="modal-header border-b px-6 py-4">
                    <h5 class="modal-title font-bold text-slate-900">{{ __('تعيين أو تجديد اشتراك لفندق') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-6 space-y-4">
                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('الفندق المشترك *') }}</label>
                        <select name="hotel_id" id="modal_hotel_id" class="form-select rounded-xl" required>
                            <option value="">{{ __('-- اختر الفندق --') }}</option>
                            @foreach(\App\Models\Hotel::orderBy('name')->get() as $ht)
                                <option value="{{ $ht->id }}">{{ $ht->name }} ({{ $ht->province }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('باقة الاشتراك *') }}</label>
                        <select name="plan_id" id="modal_plan_id" class="form-select rounded-xl" required>
                            @foreach($plans as $pl)
                                <option value="{{ $pl->id }}">{{ $pl->name }} {{ __('($:p1 / شهر)', ['p1' => $pl->price_monthly_usd]) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('دورة السداد *') }}</label>
                            <select name="billing_cycle" class="form-select rounded-xl" required>
                                <option value="monthly">{{ __('شهري') }}</option>
                                <option value="yearly">{{ __('سنوي') }}</option>
                                <option value="lifetime">{{ __('دائم / مدى الحياة') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('المدة (أشهر) *') }}</label>
                            <input type="number" name="duration_months" value="1" min="1" max="120" class="form-control rounded-xl" required>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('المبلغ المسدد *') }}</label>
                            <input type="number" step="any" name="price_paid" value="65" class="form-control rounded-xl" required>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('العملة *') }}</label>
                            <select name="currency" class="form-select rounded-xl" required>
                                <option value="USD">$ USD</option>
                                <option value="SYP">{{ __('ل.س (سوري)') }}</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('حالة الاشتراك *') }}</label>
                        <select name="status" class="form-select rounded-xl" required>
                            <option value="active">{{ __('نشط وساري (Active)') }}</option>
                            <option value="trial">{{ __('فترة تجريبية (Trial)') }}</option>
                            <option value="grace_period">{{ __('فترة سماح (Grace)') }}</option>
                        </select>
                    </div>

                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="create_invoice" value="1" id="createInvCheck" checked>
                        <label class="form-check-label text-xs font-bold text-slate-700" for="createInvCheck">
                            {{ __('إصدار فاتورة اشتراك رسمية مسددة فوراً') }}
                        </label>
                    </div>

                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('ملاحظات داخلية') }}</label>
                        <textarea name="notes" class="form-control rounded-xl text-xs" rows="2" placeholder="{{ __('أي تفاصيل أو بنود خاصة بالاتفاقية...') }}"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-t px-6 py-3">
                    <button type="button" class="btn btn-light btn-sm font-bold" data-bs-dismiss="modal">{{ __('إلغاء') }}</button>
                    <button type="submit" class="btn btn-primary btn-sm font-bold">{{ __('تأكيد تفعيل الاشتراك') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL: Add New Lead --}}
<div class="modal fade" id="newLeadModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-2xl shadow-lg border-0">
            <form action="{{ route('platform.crm.leads.store') }}" method="POST">
                @csrf
                <div class="modal-header border-b px-6 py-4">
                    <h5 class="modal-title font-bold text-slate-900">{{ __('إضافة عميل محتمل لمسار المبيعات') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-6 space-y-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('اسم الفندق / المنشأة *') }}</label>
                            <input type="text" name="hotel_name" class="form-control rounded-xl" required placeholder="{{ __('فندق الشام بالاس') }}">
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('اسم المدير / المسؤول *') }}</label>
                            <input type="text" name="name" class="form-control rounded-xl" required placeholder="{{ __('أحمد الخطيب') }}">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('رقم الهاتف *') }}</label>
                            <input type="text" name="phone" class="form-control rounded-xl" placeholder="0944112233">
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('البريد الإلكتروني') }}</label>
                            <input type="email" name="email" class="form-control rounded-xl" placeholder="manager@hotel.com">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('المحافظة') }}</label>
                            <input type="text" name="province" class="form-control rounded-xl" placeholder="{{ __('دمشق') }}">
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('مصدر العميل') }}</label>
                            <select name="source" class="form-select rounded-xl">
                                <option value="website">{{ __('تسجيل عبر الموقع') }}</option>
                                <option value="phone">{{ __('اتصال هاتفي مباشر') }}</option>
                                <option value="referral">{{ __('توصية من فندق آخر') }}</option>
                                <option value="visit">{{ __('زيارة ميدانية') }}</option>
                                <option value="social_media">{{ __('وسائل التواصل') }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('المرحلة الحالية') }}</label>
                            <select name="status" class="form-select rounded-xl">
                                <option value="new">{{ __('عميل جديد') }}</option>
                                <option value="contacted">{{ __('تم التواصل') }}</option>
                                <option value="demo_scheduled">{{ __('جدولة Demo') }}</option>
                                <option value="proposal_sent">{{ __('إرسال عرض مالي') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('الإيراد المتوقع ($)') }}</label>
                            <input type="number" name="expected_revenue" value="650" class="form-control rounded-xl">
                        </div>
                    </div>

                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('ملاحظات واحتياجات الفندق') }}</label>
                        <textarea name="notes" class="form-control rounded-xl text-xs" rows="2" placeholder="{{ __('عدد الغرف، الأنظمة الحالية، موعد المتابعة...') }}"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-t px-6 py-3">
                    <button type="button" class="btn btn-light btn-sm font-bold" data-bs-dismiss="modal">{{ __('إلغاء') }}</button>
                    <button type="submit" class="btn btn-primary btn-sm font-bold">{{ __('إضافة لمسار المبيعات') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL: New Plan --}}
<div class="modal fade" id="newPlanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-2xl shadow-lg border-0">
            <form action="{{ route('platform.crm.plans.store') }}" method="POST">
                @csrf
                <div class="modal-header border-b px-6 py-4">
                    <h5 class="modal-title font-bold text-slate-900">{{ __('إنشاء باقة اشتراك جديدة') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-6 space-y-4">
                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('اسم الباقة *') }}</label>
                        <input type="text" name="name" class="form-control rounded-xl" required placeholder="{{ __('الباقة الماسية') }}">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('السعر الشهري ($ USD) *') }}</label>
                            <input type="number" step="any" name="price_monthly_usd" value="80" class="form-control rounded-xl" required>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('السعر السنوي ($ USD) *') }}</label>
                            <input type="number" step="any" name="price_yearly_usd" value="800" class="form-control rounded-xl" required>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('السعر الشهري (ل.س) *') }}</label>
                            <input type="number" step="any" name="price_monthly_syp" value="1200000" class="form-control rounded-xl" required>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('السعر السنوي (ل.س) *') }}</label>
                            <input type="number" step="any" name="price_yearly_syp" value="12000000" class="form-control rounded-xl" required>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('الحد الأقصى للغرف (-1 = غير محدود)') }}</label>
                            <input type="number" name="max_rooms" value="70" class="form-control rounded-xl" required>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('الحد الأقصى للمستخدمين') }}</label>
                            <input type="number" name="max_users" value="15" class="form-control rounded-xl" required>
                        </div>
                    </div>

                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('قائمة المزايا (بند في كل سطر)') }}</label>
                        <textarea name="features" class="form-control rounded-xl text-xs" rows="3" placeholder="{!! __('أتمتة شاملة للحجوزات&#10;تطبيق سطح المكتب والموبايل&#10;دعم VIP') !!}"></textarea>
                    </div>

                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="planActiveCheck" checked>
                        <label class="form-check-label text-xs font-bold text-slate-700" for="planActiveCheck">
                            {{ __('تفعيل الباقة وإتاحتها للاشتراك فوراً') }}
                        </label>
                    </div>
                </div>
                <div class="modal-footer border-t px-6 py-3">
                    <button type="button" class="btn btn-light btn-sm font-bold" data-bs-dismiss="modal">{{ __('إلغاء') }}</button>
                    <button type="submit" class="btn btn-primary btn-sm font-bold">{{ __('حفظ الباقة') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL: New Campaign --}}
<div class="modal fade" id="newCampaignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-2xl shadow-lg border-0">
            <form action="{{ route('platform.crm.campaigns.store') }}" method="POST">
                @csrf
                <input type="hidden" name="redirect_tab" id="campaign_redirect_tab" value="{{ $tab }}">
                <div class="modal-header border-b px-6 py-4">
                    <h5 class="modal-title font-bold text-slate-900">{{ __('إنشاء كود خصم / حملة تسويقية') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-6 space-y-4">
                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('عنوان الحملة / كود الخصم *') }}</label>
                        <input type="text" name="title" class="form-control rounded-xl" required placeholder="{{ __('مثال: خصم الصيف للفنادق الجديدة') }}">
                    </div>

                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('كود الخصم (Promo Code) *') }}</label>
                        <input type="text" name="code" class="form-control rounded-xl font-mono uppercase" required placeholder="SUMMER20">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('نسبة الخصم (%)') }}</label>
                            <input type="number" step="any" min="0" max="100" name="discount_percent" value="20" class="form-control rounded-xl" placeholder="{{ __('مثال: 20') }}">
                            <span class="text-[11px] text-slate-400">{{ __('اتركها 0 إذا كان الخصم مبلغاً ثابتاً') }}</span>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('أو خصم بمبلغ ثابت') }}</label>
                            <input type="number" step="any" min="0" name="discount_fixed" value="0" class="form-control rounded-xl" placeholder="{{ __('مثال: 15') }}">
                            <span class="text-[11px] text-slate-400">{{ __('إذا رغبت بخصم قيمة نقدية محددة') }}</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('عملة الخصم') }}</label>
                            <select name="currency" class="form-select rounded-xl">
                                <option value="USD" selected>{{ __('الدولار الأمريكي ($ USD)') }}</option>
                                <option value="SYP">{{ __('الليرة السورية (ل.س SYP)') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('الحد الأقصى لمرات الاستخدام') }}</label>
                            <input type="number" name="max_uses" value="50" class="form-control rounded-xl" placeholder="{{ __('-1 = غير محدود') }}">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('تاريخ البداية') }}</label>
                            <input type="date" name="starts_at" value="{{ now()->toDateString() }}" class="form-control rounded-xl">
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('تاريخ الانتهاء (اختياري)') }}</label>
                            <input type="date" name="ends_at" class="form-control rounded-xl" placeholder="{{ __('اتركه فارغاً لصلاحية مفتوحة') }}">
                        </div>
                    </div>

                    <input type="hidden" name="type" value="discount_coupon">
                </div>
                <div class="modal-footer border-t px-6 py-3">
                    <button type="button" class="btn btn-light btn-sm font-bold" data-bs-dismiss="modal">{{ __('إلغاء') }}</button>
                    <button type="submit" class="btn btn-primary btn-sm font-bold">{{ __('إطلاق وحفظ كود الخصم') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL: New Subscription Invoice --}}
<div class="modal fade" id="newInvoiceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-2xl shadow-lg border-0">
            <form action="{{ route('platform.crm.invoices.store') }}" method="POST">
                @csrf
                <div class="modal-header border-b px-6 py-4">
                    <h5 class="modal-title font-bold text-slate-900">{{ __('إصدار فاتورة اشتراك جديدة') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-6 space-y-4">
                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('الفندق *') }}</label>
                        <select name="hotel_id" class="form-select rounded-xl" required>
                            @foreach(\App\Models\Hotel::orderBy('name')->get() as $ht)
                                <option value="{{ $ht->id }}">{{ $ht->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('الباقة *') }}</label>
                        <select name="plan_id" class="form-select rounded-xl" required>
                            @foreach($plans as $pl)
                                <option value="{{ $pl->id }}">{{ $pl->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('المبلغ *') }}</label>
                            <input type="number" step="any" name="amount" value="65" class="form-control rounded-xl" required>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('العملة *') }}</label>
                            <select name="currency" class="form-select rounded-xl" required>
                                <option value="USD">$ USD</option>
                                <option value="SYP">{{ __('ل.س (سوري)') }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('طريقة الدفع *') }}</label>
                            <select name="payment_method" class="form-select rounded-xl" required>
                                <option value="bank_transfer">{{ __('حوالة بنكية') }}</option>
                                <option value="cash">{{ __('نقداً (كاش)') }}</option>
                                <option value="online">{{ __('بطاقة / دفع إلكتروني') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('حالة الفاتورة *') }}</label>
                            <select name="status" class="form-select rounded-xl" required>
                                <option value="paid">{{ __('مسددة فوراً ✔') }}</option>
                                <option value="unpaid">{{ __('غير مسددة (بانتظار التحصيل)') }}</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-t px-6 py-3">
                    <button type="button" class="btn btn-light btn-sm font-bold" data-bs-dismiss="modal">{{ __('إلغاء') }}</button>
                    <button type="submit" class="btn btn-primary btn-sm font-bold">{{ __('إصدار الفاتورة') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL: Edit Subscription Plan --}}
<div class="modal fade" id="editPlanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-2xl shadow-lg border-0">
            <form id="editPlanForm" action="" method="POST">
                @csrf
                @method('PUT')
                <div class="modal-header border-b px-6 py-4">
                    <h5 class="modal-title font-bold text-slate-900">{{ __('تعديل باقة الاشتراك الفندقية') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-6 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('اسم الباقة *') }}</label>
                            <input type="text" name="name" id="edit_plan_name" class="form-control rounded-xl" required>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('شارة مميزة (Badge)') }}</label>
                            <input type="text" name="badge" id="edit_plan_badge" class="form-control rounded-xl" placeholder="{{ __('مثال: الأكثر طلباً ⭐') }}">
                        </div>
                    </div>

                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('وصف الباقة') }}</label>
                        <input type="text" name="description" id="edit_plan_description" class="form-control rounded-xl">
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 bg-slate-50 p-3 rounded-xl border border-slate-200">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('شهري USD *') }}</label>
                            <input type="number" step="any" min="0" name="price_monthly_usd" id="edit_plan_price_monthly_usd" class="form-control rounded-xl" required>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('سنوي USD *') }}</label>
                            <input type="number" step="any" min="0" name="price_yearly_usd" id="edit_plan_price_yearly_usd" class="form-control rounded-xl" required>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('شهري ل.س *') }}</label>
                            <input type="number" min="0" name="price_monthly_syp" id="edit_plan_price_monthly_syp" class="form-control rounded-xl" required>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('سنوي ل.س *') }}</label>
                            <input type="number" min="0" name="price_yearly_syp" id="edit_plan_price_yearly_syp" class="form-control rounded-xl" required>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('الحد الأقصى للغرف (-1 = غير محدود)') }}</label>
                            <input type="number" name="max_rooms" id="edit_plan_max_rooms" class="form-control rounded-xl" required>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('الحد الأقصى للمستخدمين (-1 = غير محدود)') }}</label>
                            <input type="number" name="max_users" id="edit_plan_max_users" class="form-control rounded-xl" required>
                        </div>
                    </div>

                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('قائمة المزايا (بند في كل سطر)') }}</label>
                        <textarea name="features" id="edit_plan_features" class="form-control rounded-xl text-xs" rows="4"></textarea>
                    </div>

                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="edit_plan_is_active">
                        <label class="form-check-label text-xs font-bold text-slate-700" for="edit_plan_is_active">
                            {{ __('تفعيل الباقة وإتاحتها للاشتراك') }}
                        </label>
                    </div>
                </div>
                <div class="modal-footer border-t px-6 py-3">
                    <button type="button" class="btn btn-light btn-sm font-bold" data-bs-dismiss="modal">{{ __('إلغاء') }}</button>
                    <button type="submit" class="btn btn-primary btn-sm font-bold">{{ __('حفظ تعديلات الباقة') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL: Edit Campaign / Coupon --}}
<div class="modal fade" id="editCampaignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-2xl shadow-lg border-0">
            <form id="editCampaignForm" action="" method="POST">
                @csrf
                @method('PUT')
                <input type="hidden" name="redirect_tab" id="edit_campaign_redirect_tab" value="{{ $tab }}">
                <div class="modal-header border-b px-6 py-4">
                    <h5 class="modal-title font-bold text-slate-900">{{ __('تعديل كود الخصم / الحملة') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-6 space-y-4">
                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('عنوان الحملة / كود الخصم *') }}</label>
                        <input type="text" name="title" id="edit_campaign_title" class="form-control rounded-xl" required>
                    </div>

                    <div>
                        <label class="form-label text-xs font-bold text-slate-700">{{ __('كود الخصم (Promo Code) *') }}</label>
                        <input type="text" name="code" id="edit_campaign_code" class="form-control rounded-xl font-mono uppercase" required>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('نسبة الخصم (%)') }}</label>
                            <input type="number" step="any" min="0" max="100" name="discount_percent" id="edit_campaign_discount_percent" class="form-control rounded-xl">
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('أو خصم بمبلغ ثابت') }}</label>
                            <input type="number" step="any" min="0" name="discount_fixed" id="edit_campaign_discount_fixed" class="form-control rounded-xl">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('عملة الخصم') }}</label>
                            <select name="currency" id="edit_campaign_currency" class="form-select rounded-xl">
                                <option value="USD">{{ __('الدولار الأمريكي ($ USD)') }}</option>
                                <option value="SYP">{{ __('الليرة السورية (ل.س SYP)') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('الحد الأقصى للاستخدام (-1 = مفتوح)') }}</label>
                            <input type="number" name="max_uses" id="edit_campaign_max_uses" class="form-control rounded-xl">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('تاريخ البداية') }}</label>
                            <input type="date" name="starts_at" id="edit_campaign_starts_at" class="form-control rounded-xl">
                        </div>
                        <div>
                            <label class="form-label text-xs font-bold text-slate-700">{{ __('تاريخ الانتهاء') }}</label>
                            <input type="date" name="ends_at" id="edit_campaign_ends_at" class="form-control rounded-xl">
                        </div>
                    </div>

                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="edit_campaign_is_active">
                        <label class="form-check-label text-xs font-bold text-slate-700" for="edit_campaign_is_active">
                            {{ __('الكود نشط ومفعل للاستخدام') }}
                        </label>
                    </div>
                </div>
                <div class="modal-footer border-t px-6 py-3">
                    <button type="button" class="btn btn-light btn-sm font-bold" data-bs-dismiss="modal">{{ __('إلغاء') }}</button>
                    <button type="submit" class="btn btn-primary btn-sm font-bold">{{ __('حفظ التعديلات') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openEditPlanModal(plan) {
    var form = document.getElementById('editPlanForm');
    form.action = '/platform/crm/plans/' + plan.id;

    document.getElementById('edit_plan_name').value = plan.name || '';
    document.getElementById('edit_plan_badge').value = plan.badge || '';
    document.getElementById('edit_plan_description').value = plan.description || '';
    document.getElementById('edit_plan_price_monthly_usd').value = plan.price_monthly_usd || 0;
    document.getElementById('edit_plan_price_yearly_usd').value = plan.price_yearly_usd || 0;
    document.getElementById('edit_plan_price_monthly_syp').value = plan.price_monthly_syp || 0;
    document.getElementById('edit_plan_price_yearly_syp').value = plan.price_yearly_syp || 0;
    document.getElementById('edit_plan_max_rooms').value = (plan.max_rooms !== undefined && plan.max_rooms !== null) ? plan.max_rooms : -1;
    document.getElementById('edit_plan_max_users').value = (plan.max_users !== undefined && plan.max_users !== null) ? plan.max_users : -1;

    var features = '';
    if (Array.isArray(plan.features)) {
        features = plan.features.join('\n');
    } else if (typeof plan.features === 'string') {
        try {
            var parsed = JSON.parse(plan.features);
            features = Array.isArray(parsed) ? parsed.join('\n') : plan.features;
        } catch(e) {
            features = plan.features;
        }
    }
    document.getElementById('edit_plan_features').value = features;
    document.getElementById('edit_plan_is_active').checked = !!plan.is_active;

    var modal = new bootstrap.Modal(document.getElementById('editPlanModal'));
    modal.show();
}

function openEditCampaignModal(camp, redirectTab) {
    var form = document.getElementById('editCampaignForm');
    form.action = '/platform/crm/campaigns/' + camp.id;

    document.getElementById('edit_campaign_redirect_tab').value = redirectTab || 'subscriptions';
    document.getElementById('edit_campaign_title').value = camp.title || '';
    document.getElementById('edit_campaign_code').value = camp.code || '';
    document.getElementById('edit_campaign_discount_percent').value = camp.discount_percent || 0;
    document.getElementById('edit_campaign_discount_fixed').value = camp.discount_fixed || 0;
    document.getElementById('edit_campaign_currency').value = camp.currency || 'USD';
    document.getElementById('edit_campaign_max_uses').value = (camp.max_uses !== undefined && camp.max_uses !== null) ? camp.max_uses : -1;

    if (camp.starts_at) {
        document.getElementById('edit_campaign_starts_at').value = camp.starts_at.substring(0, 10);
    } else {
        document.getElementById('edit_campaign_starts_at').value = '';
    }

    if (camp.ends_at) {
        document.getElementById('edit_campaign_ends_at').value = camp.ends_at.substring(0, 10);
    } else {
        document.getElementById('edit_campaign_ends_at').value = '';
    }

    document.getElementById('edit_campaign_is_active').checked = !!camp.is_active;

    var modal = new bootstrap.Modal(document.getElementById('editCampaignModal'));
    modal.show();
}
</script>

@endsection

