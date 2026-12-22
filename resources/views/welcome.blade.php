@extends('layouts.app')

@section('title', 'WalaaPass — نظام كروت الولاء على Apple Wallet و Google Wallet')
@section('body_class', 'bg-slate-950 text-white min-h-screen')

@section('content')
<header class="border-b border-white/10 bg-slate-950/80 backdrop-blur sticky top-0 z-40">
    <div class="max-w-7xl mx-auto px-4 py-4 flex items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-2xl bg-gradient-to-br from-indigo-500 to-violet-600 flex items-center justify-center font-black text-lg shadow-lg shadow-indigo-500/30">W</div>
            <div>
                <div class="font-black text-lg leading-none">WalaaPass</div>
                <div class="text-[11px] text-slate-400">كروت ولاء ذكية بدون تطبيق</div>
            </div>
        </div>
        <div class="flex items-center gap-3 text-sm">
            @auth
                <a href="{{ auth()->user()->isSuperAdmin() ? route('admin.dashboard') : route('merchant.dashboard') }}"
                   class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 font-bold transition">لوحة التحكم</a>
            @else
                <a href="{{ route('customer.login') }}" class="px-4 py-2 rounded-xl text-indigo-300 hover:text-white font-bold">كروتي</a>
                <a href="{{ route('login') }}" class="px-4 py-2 rounded-xl text-slate-300 hover:text-white font-bold">دخول التُجار</a>
                <a href="{{ route('register') }}" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 font-bold shadow-lg shadow-indigo-600/30 transition">ابدأ مجاناً</a>
            @endauth
        </div>
    </div>
</header>

<main class="max-w-7xl mx-auto px-4 py-14 space-y-20">
    {{-- Hero --}}
    <section class="grid lg:grid-cols-2 gap-10 items-center">
        <div class="space-y-6">
            <span class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-indigo-500/15 border border-indigo-400/30 text-indigo-300 text-xs font-bold">
                 Apple Wallet &nbsp;+&nbsp; G Google Wallet &nbsp;+&nbsp; Web PWA
            </span>
            <h1 class="text-4xl md:text-5xl font-black leading-tight">
                حوّل عملاءك إلى زوار دائمين بكارت ولاء داخل <span class="text-transparent bg-clip-text bg-gradient-to-l from-indigo-400 to-emerald-400">محفظة موبايلهم</span>
            </h1>
            <p class="text-slate-300 text-base leading-relaxed">
                بدون تحميل تطبيق خاص! العميل يمسح QR، يسجل ويحفظ كارت الولاء. تنبيهات الاقتراب تحتاج تفعيل الموقع وموافقة العميل؛ وتنبيهات المحفظة الأصلية تتطلب إعداد Apple أو Google على HTTPS.
            </p>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('register') }}" class="px-6 py-3.5 rounded-2xl bg-indigo-600 hover:bg-indigo-500 font-extrabold text-sm shadow-xl shadow-indigo-600/30 transition">
                    أنشئ كارت ولاء لمحلك الآن
                </a>
                @if($demoMerchants->isNotEmpty())
                    <a href="{{ route('public.join', $demoMerchants->first()->slug) }}" class="px-6 py-3.5 rounded-2xl bg-slate-800 hover:bg-slate-700 border border-slate-700 font-bold text-sm transition">
                        جرّب تسجيل العميل بالـ QR ←
                    </a>
                @endif
            </div>
        </div>

        {{-- Live Mockup --}}
        <div class="grid sm:grid-cols-2 gap-4">
            <div class="rounded-[28px] bg-gradient-to-br from-indigo-950 to-slate-900 border border-white/15 p-5 shadow-2xl space-y-4">
                <div class="flex items-center justify-between">
                    <span class="font-extrabold">☕ كافيه أرابيكا</span>
                    <span class="text-xs px-2 py-0.5 rounded-full bg-white/15">Apple Wallet</span>
                </div>
                <div class="rounded-2xl bg-black/30 p-3.5">
                    <div class="text-xs text-indigo-200 mb-2">الأختام (5 / 6)</div>
                    <div class="flex justify-between text-xl">
                        <span>☕</span><span>☕</span><span>☕</span><span>☕</span><span>☕</span><span class="opacity-30">○</span>
                    </div>
                </div>
                <div class="rounded-xl bg-amber-400/20 border border-amber-300/30 p-3 text-xs text-amber-100">
                    📍 <strong>إشعار جغرافي تلقائي:</strong><br>
                    "أهلاً! أنت قريب من فرع الزمالك، باقي لك ختم واحد على قهوتك المجانية!"
                </div>
            </div>

            <div class="rounded-[28px] bg-gradient-to-br from-emerald-950 to-slate-900 border border-white/15 p-5 shadow-2xl space-y-4 sm:mt-8">
                <div class="flex items-center justify-between">
                    <span class="font-extrabold">🍔 برجر ستيشن</span>
                    <span class="text-xs px-2 py-0.5 rounded-full bg-white/15">Google Wallet</span>
                </div>
                <div class="rounded-2xl bg-black/30 p-3.5">
                    <div class="text-xs text-emerald-200 mb-1">رصيد النقاط</div>
                    <div class="text-3xl font-black">340 <span class="text-xs font-normal">نقطة</span></div>
                </div>
                <div class="rounded-xl bg-indigo-400/20 border border-indigo-300/30 p-3 text-xs text-indigo-100">
                    🎂 <strong>أتمتة عيد الميلاد:</strong><br>
                    "كل سنة وأنت طيب يا أحمد! أضفنا لك 50 نقطة هدية في كارتك!"
                </div>
            </div>
        </div>
    </section>

    {{-- Demo Merchants Quick Try --}}
    @if($demoMerchants->isNotEmpty())
        <section class="space-y-6">
            <div class="flex items-center justify-between">
                <h2 class="text-2xl font-black">جرّب المنصة مباشرة (Live Demo)</h2>
                <span class="text-xs text-slate-400">جرّب صفحة العميل + تطبيق الكاشير لكل نشاط</span>
            </div>
            <div class="grid md:grid-cols-3 gap-5">
                @foreach($demoMerchants as $dm)
                    <div class="rounded-3xl bg-slate-900 border border-slate-800 p-6 space-y-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <div class="font-extrabold text-lg">{{ $dm->name }}</div>
                                <div class="text-xs text-slate-400">{{ $dm->categoryLabel() }} • {{ $dm->activeProgram?->typeLabel() }}</div>
                            </div>
                            <span class="text-2xl">{{ $dm->activeProgram?->stampEmoji() ?? '🎁' }}</span>
                        </div>
                        <div class="flex flex-wrap gap-2 pt-2">
                            <a href="{{ route('public.join', $dm->slug) }}" class="flex-1 text-center px-3 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-xs font-bold">
                                صفحة العميل (QR)
                            </a>
                            <a href="{{ route('cashier.index', $dm->slug) }}" class="flex-1 text-center px-3 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs font-bold">
                                شاشة الكاشير (PIN: 1234)
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if($demoCustomers->isNotEmpty())
        <section class="space-y-5">
            <div class="text-center space-y-2">
                <h2 class="text-2xl font-black">نماذج من عملائنا الحقيقين</h2>
                <p class="text-sm text-slate-400">عرض اختياري يتم التحكم فيه من لوحة الإدارة</p>
            </div>
            <div class="grid sm:grid-cols-2 md:grid-cols-3 gap-4">
                @foreach($demoCustomers as $customer)
                    <div class="rounded-2xl bg-slate-900 border border-slate-800 p-5 flex items-center justify-between gap-3">
                        <div>
                            <div class="font-extrabold">{{ $customer->name }}</div>
                            <div class="text-xs text-slate-400">{{ $customer->merchant?->name }}</div>
                        </div>
                        <div class="w-11 h-11 rounded-xl bg-indigo-500/15 text-indigo-300 flex items-center justify-center font-black">
                            {{ mb_substr($customer->name, 0, 1) }}
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Pricing Plans --}}
    @if($plans->isNotEmpty())
        <section class="space-y-6">
            <div class="text-center space-y-2">
                <h2 class="text-2xl md:text-3xl font-black">باقات مرنة لكل نشاط تجاري</h2>
                <p class="text-sm text-slate-400">ابدأ بتجربة مجانية لمدة 14 يوماً. الباقة المدفوعة تتفعل من الإدارة بعد تأكيد التحويل.</p>
            </div>
            <div class="flex justify-center">
                <a href="https://wa.me/201027116254?text={{ rawurlencode('مرحباً، أحتاج مساعدة بخصوص WalaaPass.') }}"
                   target="_blank" rel="noopener noreferrer"
                   class="inline-flex items-center gap-2 rounded-full bg-[#25D366] px-6 py-3 text-sm font-extrabold text-white shadow-lg shadow-emerald-500/30 transition hover:-translate-y-0.5 hover:bg-[#20bd5a] motion-safe:animate-pulse">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M20.1 11.6a8.1 8.1 0 0 1-12 7l-4.2 1.1 1.1-4.1a8.1 8.1 0 1 1 15.1-4Z" />
                        <path d="M8.2 8.1c.1-.4.4-.5.6-.5h.5c.2 0 .3.1.4.3l.7 1.7c.1.2.1.3-.1.5l-.5.6c-.1.1-.2.2-.1.4.4.8 1.1 1.5 2 2 .2.1.3.1.5-.1l.6-.7c.1-.2.3-.2.5-.1l1.6.8c.2.1.3.2.3.4 0 .3-.2 1-.7 1.3-.4.3-.9.4-1.5.2-1.2-.3-2.4-1-3.4-2s-1.7-2.2-1.9-3.3c-.1-.6.1-1.1.5-1.5Z" />
                    </svg>
                    الدعم والتواصل عبر واتساب
                </a>
            </div>
            <div class="grid md:grid-cols-3 gap-6">
                @foreach($plans as $plan)
                    <div class="rounded-3xl bg-slate-900 border {{ $loop->iteration === 2 ? 'border-indigo-500 ring-2 ring-indigo-500/20' : 'border-slate-800' }} p-6 flex flex-col justify-between space-y-5">
                        <div class="space-y-3">
                            <div class="font-extrabold text-xl">{{ $plan->name }}</div>
                            <div class="text-3xl font-black">
                                {{ number_format((float) $plan->price_monthly, 0) }} <span class="text-sm font-bold text-slate-400">{{ $plan->currency }} / شهرياً</span>
                            </div>
                            <ul class="space-y-2 text-xs text-slate-300 pt-2">
                                @if($plan->slug === 'starter')
                                    <li>✓ فرع واحد بإشعارات Geofencing</li>
                                @elseif($plan->slug === 'pro')
                                    <li>✓ من 2 إلى 3 فروع بإشعارات Geofencing</li>
                                @elseif($plan->slug === 'enterprise')
                                    <li>✓ من 4 إلى 10 فروع بإشعارات Geofencing</li>
                                @else
                                    <li>✓ حتى {{ $plan->max_branches }} فروع بإشعارات Geofencing</li>
                                @endif
                                <li>✓ حتى {{ number_format($plan->max_customers) }} عميل نشط</li>
                                <li>✓ {{ number_format($plan->max_monthly_pushes) }} إشعار محفظة شهرياً</li>
                                <li>✓ تطبيق كاشير ويب + نظام ترشيح الأصدقاء</li>
                            </ul>
                        </div>
                        <a href="https://wa.me/201027116254?text={{ rawurlencode('مرحباً، أرغب في الاشتراك في باقة '.$plan->name.' على WalaaPass.') }}"
                           target="_blank" rel="noopener noreferrer"
                           class="block text-center py-3 rounded-xl bg-[#25D366] hover:bg-[#20bd5a] font-bold text-sm text-white">
                            <span aria-hidden="true">☏</span> تواصل للاشتراك في {{ $plan->name }}
                        </a>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</main>
@endsection
