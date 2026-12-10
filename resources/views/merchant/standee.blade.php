@extends('layouts.app')

@section('title', "بوستر QR للطباعة - {$merchant->name}")
@section('body_class', 'bg-slate-200 min-h-screen py-8 px-4 print:bg-white print:p-0')

@section('content')
<div class="max-w-lg mx-auto space-y-4">
    <div class="flex justify-between items-center print:hidden">
        <a href="{{ route('merchant.dashboard') }}" class="px-4 py-2 rounded-xl bg-white text-slate-700 text-xs font-bold shadow-sm">← العودة للوحة التحكم</a>
        <button onclick="window.print()" class="px-5 py-2.5 rounded-xl bg-indigo-600 text-white text-xs font-bold shadow">طباعة البوستر 🖨️</button>
    </div>

    <div class="rounded-[32px] bg-white shadow-2xl overflow-hidden border border-slate-200 print:shadow-none print:border-0">
        <div class="p-8 text-center text-white space-y-2" style="background: {{ $program->bg_color ?: '#1E1B4B' }}">
            <div class="text-3xl">{{ $program->stampEmoji() }}</div>
            <h1 class="text-3xl font-black">{{ $merchant->name }}</h1>
            <p class="text-sm opacity-90">{{ $program->name }} • بدون تحميل أي تطبيق!</p>
        </div>

        <div class="p-8 text-center space-y-5">
            <div class="inline-block px-4 py-1.5 rounded-full bg-amber-100 text-amber-900 text-sm font-extrabold">
                🎁 مكافأتك: {{ $program->reward_title }}
            </div>

            <div class="w-64 h-64 mx-auto p-3 rounded-3xl border-4 border-slate-900 [&>svg]:w-full [&>svg]:h-full">
                {!! $joinQrSvg !!}
            </div>

            <div class="space-y-1">
                <div class="text-lg font-black text-slate-900">امسح الكود بكاميرا موبايلك الآن</div>
                <p class="text-xs text-slate-500">احفظ الكارت في Apple Wallet أو Google Wallet خلال 15 ثانية فقط</p>
            </div>

            <div class="flex items-center justify-center gap-3 pt-2">
                <span class="px-3.5 py-1.5 rounded-xl bg-black text-white text-xs font-bold"> Apple Wallet</span>
                <span class="px-3.5 py-1.5 rounded-xl bg-indigo-600 text-white text-xs font-bold">G Google Wallet</span>
            </div>
        </div>
    </div>
</div>
@endsection
