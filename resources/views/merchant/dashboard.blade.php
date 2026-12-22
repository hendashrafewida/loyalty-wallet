@extends('layouts.merchant')

@section('title', "لوحة التحكم - {$merchant->name}")

@section('merchant_content')
<div class="flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-black text-slate-900">نظرة عامة والتحليلات</h1>
        <p class="text-sm text-slate-500">أداء برنامج الولاء: {{ $program?->name }} ({{ $program?->typeLabel() }})</p>
    </div>

    @if($merchant->subscription_status === 'trial')
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <div class="font-extrabold">التجربة المجانية</div>
            <div class="mt-1 text-xs">
                تنتهي التجربة في {{ $merchant->trial_ends_at?->format('Y-m-d') ?? 'غير محدد' }}
                @if($merchant->trial_ends_at)
                    — متبقي {{ max(0, now()->startOfDay()->diffInDays($merchant->trial_ends_at->startOfDay(), false)) }} يومًا
                @endif
            </div>
        </div>
    @elseif($merchant->subscription_status === 'suspended')
        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900 space-y-2">
            <div class="font-extrabold">الاشتراك موقوف</div>
            <div class="text-xs">يرجى تجديد الاشتراك لإعادة تفعيل جميع خدمات المحل وشاشة الكاشير.</div>
            <a href="https://wa.me/201027116254?text={{ rawurlencode('مرحباً، أرغب في تجديد اشتراك متجر '.$merchant->name) }}"
               target="_blank" rel="noopener noreferrer"
               class="inline-block rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-500">
                تواصل لتجديد الاشتراك عبر واتساب
            </a>
        </div>
    @else
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
            <div class="font-extrabold">تفاصيل الاشتراك</div>
            <div class="mt-1 text-xs">
                الباقة: {{ $merchant->plan->name }} • التجديد التالي: {{ $merchant->subscription_renews_at?->format('Y-m-d') ?? 'غير محدد' }}
            </div>
        </div>
    @endif

    @if($subscriptionNotifications->isNotEmpty())
        <div class="rounded-2xl border border-indigo-200 bg-indigo-50 p-4 space-y-2">
            <div class="font-extrabold text-sm text-indigo-900">تنبيهات الاشتراك</div>
            @foreach($subscriptionNotifications as $notification)
                <div class="text-xs text-indigo-800">
                    <span class="font-bold">{{ $notification->title }}:</span>
                    {{ $notification->message }}
                </div>
            @endforeach
        </div>
    @endif
    <div class="flex gap-2">
        <a href="{{ route('merchant.standee') }}" class="px-4 py-2.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-xs font-bold">
            🖨️ طباعة QR Standee
        </a>
        <a href="{{ route('merchant.automations.index') }}" class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold">
            🔔 إرسال إشعار للعملاء
        </a>
    </div>
</div>

{{-- KPIs --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="rounded-2xl bg-white border border-slate-200 p-5">
        <div class="text-xs text-slate-500 font-bold">إجمالي العملاء</div>
        <div class="text-3xl font-black mt-1">{{ number_format($totalCustomers) }}</div>
        <div class="text-[11px] text-slate-400 mt-1">الحد: {{ number_format($merchant->plan->max_customers) }}</div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200 p-5">
        <div class="text-xs text-slate-500 font-bold">معدل العودة (Retention)</div>
        <div class="text-3xl font-black text-emerald-600 mt-1">{{ $retentionRate }}%</div>
        <div class="text-[11px] text-slate-400 mt-1">عملاء زاروا المحل مرتين فأكثر</div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200 p-5">
        <div class="text-xs text-slate-500 font-bold">إجمالي الزيارات المسجلة</div>
        <div class="text-3xl font-black text-indigo-600 mt-1">{{ number_format($totalVisits) }}</div>
        <div class="text-[11px] text-slate-400 mt-1">كروت نشطة: {{ number_format($totalPasses) }}</div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200 p-5">
        <div class="text-xs text-slate-500 font-bold">إشعارات المحفظة هذا الشهر</div>
        <div class="text-3xl font-black text-amber-600 mt-1">{{ number_format($pushesThisMonth) }}</div>
        <div class="text-[11px] text-slate-400 mt-1">الحد: {{ number_format($merchant->plan->max_monthly_pushes) }}</div>
    </div>
</div>

<div class="grid lg:grid-cols-3 gap-6">
    {{-- Peak Hours + Branch Stats --}}
    <div class="lg:col-span-2 space-y-6">
        <div class="rounded-2xl bg-white border border-slate-200 p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="font-extrabold text-base">مواعيد الذروة (آخر 30 يوماً)</h2>
                <span class="text-xs text-slate-400">توزيع الزيارات حسب الساعة</span>
            </div>
            @php $maxPeak = max(1, max($peakHours)); @endphp
            <div class="grid grid-cols-12 gap-1.5 items-end h-32 pt-4">
                @foreach(array_chunk($peakHours, 2, true) as $chunk)
                    @php
                        $sum = array_sum($chunk);
                        $firstHour = array_key_first($chunk);
                        $height = max(8, (int) round(($sum / $maxPeak) * 100));
                    @endphp
                    <div class="flex flex-col items-center gap-1 h-full justify-end">
                        <div class="w-full rounded-t-lg bg-indigo-500/80 hover:bg-indigo-600 transition" style="height: {{ $height }}%" title="{{ $sum }} زيارة"></div>
                        <span class="text-[10px] text-slate-400">{{ $firstHour }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="grid md:grid-cols-2 gap-4">
            <div class="rounded-2xl bg-white border border-slate-200 p-5">
                <h3 class="font-extrabold text-sm mb-3">🏆 أكثر العملاء ولاءً</h3>
                <div class="space-y-2.5">
                    @forelse($topCustomers as $tc)
                        <div class="flex items-center justify-between text-xs py-1.5 border-b border-slate-100 last:border-0">
                            <div>
                                <div class="font-bold">{{ $tc->name }}</div>
                                <div class="text-slate-400" dir="ltr">{{ $tc->phone }}</div>
                            </div>
                            <span class="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 font-bold">{{ $tc->total_visits }} زيارة</span>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400">لا يوجد عملاء بعد.</p>
                    @endforelse
                </div>
            </div>

            <div class="rounded-2xl bg-white border border-slate-200 p-5">
                <h3 class="font-extrabold text-sm mb-3">📍 نشاط الفروع</h3>
                <div class="space-y-2.5">
                    @forelse($branchStats as $bs)
                        <div class="flex items-center justify-between text-xs py-1.5 border-b border-slate-100 last:border-0">
                            <span class="font-bold">{{ $bs['name'] }}</span>
                            <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 font-bold">{{ $bs['visits'] }} عملية</span>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400">لم يتم إضافة فروع.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- Merchant Onboarding QR Card --}}
    <div class="rounded-2xl bg-white border border-slate-200 p-6 flex flex-col justify-between space-y-4">
        <div class="space-y-2">
            <h2 class="font-extrabold text-base">QR Code التسجيل في محلك</h2>
            <p class="text-xs text-slate-500">يمسحه العميل بكاميرا الموبايل ليحصل على الكارت فوراً.</p>
        </div>
        <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 text-center">
            <div class="w-44 h-44 mx-auto [&>svg]:w-full [&>svg]:h-full">{!! $joinQrSvg !!}</div>
            <div class="text-[11px] font-mono text-slate-500 mt-2 break-all" dir="ltr">{{ $joinUrl }}</div>
        </div>
        <div class="grid grid-cols-3 gap-2 text-center text-xs">
            <div class="rounded-xl bg-slate-50 p-2.5">
                <div class="text-slate-400 text-[10px]">Apple</div>
                <div class="font-black">{{ $platformBreakdown['apple'] ?? 0 }}</div>
            </div>
            <div class="rounded-xl bg-slate-50 p-2.5">
                <div class="text-slate-400 text-[10px]">Google</div>
                <div class="font-black">{{ $platformBreakdown['google'] ?? 0 }}</div>
            </div>
            <div class="rounded-xl bg-slate-50 p-2.5">
                <div class="text-slate-400 text-[10px]">Web PWA</div>
                <div class="font-black">{{ $platformBreakdown['web'] ?? 0 }}</div>
            </div>
        </div>
        <a href="{{ route('merchant.standee') }}" class="block text-center py-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold">
            فتح بوستر الطباعة 🖨️
        </a>
    </div>
</div>
@endsection
