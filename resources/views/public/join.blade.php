@extends('layouts.app')

@section('title', "اشترك في كارت ولاء {$merchant->name}")
@section('body_class', 'bg-slate-950 text-white min-h-screen flex items-center justify-center p-4')

@section('content')
<div class="w-full max-w-md mx-auto space-y-5">
    {{-- Live Card Preview Header --}}
    <div class="rounded-3xl p-6 shadow-2xl border border-white/10 relative overflow-hidden"
         style="background: {{ $program->bg_color ?: '#1E1B4B' }}; color: {{ $program->fg_color ?: '#FFFFFF' }}">
        <div class="flex items-center justify-between gap-3 mb-5">
            <div class="flex items-center gap-3">
                @if($merchant->logo_path)
                    <img src="{{ asset('storage/' . $merchant->logo_path) }}" alt="{{ $merchant->name }}" class="w-12 h-12 rounded-2xl object-cover bg-white/10 p-1">
                @else
                    <div class="w-12 h-12 rounded-2xl bg-white/15 flex items-center justify-center text-2xl font-bold">
                        {{ mb_substr($merchant->name, 0, 1) }}
                    </div>
                @endif
                <div>
                    <h1 class="text-xl font-extrabold">{{ $merchant->name }}</h1>
                    <p class="text-xs opacity-80">{{ $program->name }} • {{ $program->typeLabel() }}</p>
                </div>
            </div>
            <span class="px-3 py-1 rounded-full text-xs font-bold bg-white/15">بدون تطبيق</span>
        </div>

        <div class="rounded-2xl bg-black/20 p-4 backdrop-blur-sm">
            <div class="text-xs opacity-75 mb-1">مكافأتك القادمة</div>
            <div class="text-lg font-extrabold">{{ $program->reward_title }}</div>
            @if($program->type === 'stamps')
                <div class="flex flex-wrap items-center gap-1.5 mt-3 text-lg">
                    @for($i = 0; $i < $program->stamps_required; $i++)
                        <x-stamp-seal :filled="$i === 0" class="w-8">
                            <span class="text-sm">{{ $i === 0 ? $program->stampEmoji() : '○' }}</span>
                        </x-stamp-seal>
                    @endfor
                </div>
            @elseif($program->type === 'cashback')
                <p class="text-xs mt-2 opacity-90">استرداد {{ $program->cashback_percent }}% كاش باك على كل فاتورة</p>
            @elseif($program->type === 'points')
                <p class="text-xs mt-2 opacity-90">اكسب {{ $program->points_per_unit }} نقطة لكل {{ $program->currency_unit }} جنيه</p>
            @endif
        </div>
    </div>

    @if($referralCode)
        <div class="rounded-2xl bg-emerald-500/15 border border-emerald-400/30 p-3.5 text-sm text-emerald-200 flex items-center gap-2.5">
            <span class="text-xl">🎁</span>
            <div>
                <div class="font-bold">تمت دعوتك عبر صديق!</div>
                <div class="text-xs opacity-85">سجّل الآن وزُر المحل لتحصل أنت وصديقك على مكافأة إضافية تلقائياً.</div>
            </div>
        </div>
    @endif

    {{-- 10-Second Registration Form --}}
    <div class="rounded-3xl bg-slate-900 border border-slate-800 p-6 shadow-xl">
        <h2 class="text-lg font-extrabold mb-1">احفظ كارتك في محفظة موبايلك</h2>
        <p class="text-xs text-slate-400 mb-5">سجّلي بياناتك لإصدار كارتك فوراً. نستخدم بريدك لإرسال رمز آمن يعرض لك كروتك لاحقاً.</p>

        @if($errors->any())
            <div class="mb-4 rounded-xl bg-rose-500/15 border border-rose-500/30 p-3 text-xs text-rose-200 space-y-1">
                @foreach($errors->all() as $error)
                    <div>• {{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('public.join.store', $merchant->slug) }}" class="space-y-4">
            @csrf
            <input type="hidden" name="referral_code" value="{{ old('referral_code', $referralCode) }}">

            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1.5">الاسم بالكامل *</label>
                <input type="text" name="name" value="{{ old('name') }}" required placeholder="مثال: سارة أحمد"
                       class="w-full rounded-xl bg-slate-800 border border-slate-700 px-4 py-3 text-sm text-white placeholder-slate-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 outline-none">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1.5">رقم الموبايل *</label>
                <input type="tel" name="phone" value="{{ old('phone') }}" required placeholder="01012345678"
                       class="w-full rounded-xl bg-slate-800 border border-slate-700 px-4 py-3 text-sm text-white placeholder-slate-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 outline-none" dir="ltr">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1.5">البريد الإلكتروني *</label>
                <input type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email" placeholder="name@example.com"
                       class="w-full rounded-xl bg-slate-800 border border-slate-700 px-4 py-3 text-sm text-white placeholder-slate-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 outline-none" dir="ltr">
                <p class="mt-1 text-[11px] text-slate-500">سيُستخدم لتأكيد دخولك واستعادة روابط كروتك.</p>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1.5">تاريخ الميلاد <span class="text-amber-400">(لهدية عيد ميلادك 🎂)</span></label>
                <input type="date" name="birthday" value="{{ old('birthday') }}"
                       class="w-full rounded-xl bg-slate-800 border border-slate-700 px-4 py-3 text-sm text-white focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30 outline-none">
            </div>

            <button type="submit"
                    class="w-full rounded-xl bg-indigo-600 hover:bg-indigo-500 active:scale-[0.99] transition py-3.5 font-extrabold text-sm shadow-lg shadow-indigo-600/30">
                إصدار كارت الولاء الآن ✨
            </button>
        </form>

        @if($branches->isNotEmpty())
            <div class="mt-5 pt-4 border-t border-slate-800">
                <div class="text-xs font-bold text-slate-400 mb-2">الفروع المفعّل بها تنبيهات القرب:</div>
                <div class="flex flex-wrap gap-1.5">
                    @foreach($branches as $branch)
                        <span class="text-[11px] px-2.5 py-1 rounded-lg bg-slate-800 text-slate-300">📍 {{ $branch->name }}</span>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
