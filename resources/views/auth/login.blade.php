@extends('layouts.app')

@section('title', 'تسجيل الدخول - WalaaPass')
@section('body_class', 'bg-slate-950 text-white min-h-screen flex items-center justify-center p-4')

@section('content')
<div class="w-full max-w-md rounded-3xl bg-slate-900 border border-slate-800 p-7 shadow-2xl space-y-6">
    @isset($merchant)
        <div class="rounded-2xl border border-indigo-400/30 bg-indigo-500/10 p-4 text-center">
            <p class="text-[11px] text-indigo-300">رابط الدخول الخاص بـ</p>
            <h2 class="mt-1 font-black text-lg">{{ $merchant->name }}</h2>
            <p class="mt-1 text-[10px] text-slate-400" dir="ltr">{{ url('/'.$merchant->slug.'/login') }}</p>
        </div>
    @endisset
    <div class="text-center space-y-1">
        <a href="{{ route('home') }}" class="inline-flex w-12 h-12 rounded-2xl bg-indigo-600 items-center justify-center font-black text-xl mb-2">W</a>
        <h1 class="text-2xl font-black">تسجيل الدخول</h1>
        <p class="text-xs text-slate-400">لوحة تحكم التاجر والـ Super Admin</p>
    </div>

    @if($errors->any())
        <div class="rounded-xl bg-rose-500/15 border border-rose-500/30 p-3 text-xs text-rose-200">
            {{ $errors->first() }}
        </div>
    @endif

    @if(session('success'))
        <div class="rounded-xl bg-emerald-500/15 border border-emerald-500/30 p-3 text-xs text-emerald-200">
            {{ session('success') }}
        </div>
    @endif

    <form method="POST" action="{{ $loginAction ?? route('login.post') }}" class="space-y-4">
        @csrf
        <div>
            <label class="block text-xs font-bold text-slate-300 mb-1.5">البريد الإلكتروني</label>
            <input type="email" name="email" value="{{ old('email') }}" required dir="ltr"
                   class="w-full rounded-xl bg-slate-800 border border-slate-700 px-4 py-3 text-sm text-white">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-300 mb-1.5">كلمة المرور</label>
            <input type="password" name="password" required dir="ltr"
                   class="w-full rounded-xl bg-slate-800 border border-slate-700 px-4 py-3 text-sm text-white">
        </div>
        <button type="submit" class="w-full py-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 font-extrabold text-sm">
            دخول
        </button>
    </form>

    <div class="rounded-2xl bg-slate-950 border border-slate-800 p-4 text-[11px] text-slate-400 space-y-1" dir="ltr">
        <div class="font-bold text-slate-300 mb-1">Demo Accounts (password: password):</div>
        <div>Merchant (Cafe): owner@arabica.test</div>
        <div>Merchant (Burger): owner@burgerstation.test</div>
        <div>Super Admin: admin@walaapass.test</div>
    </div>

    <div class="text-center text-xs text-slate-400">
        ليس لديك حساب؟ <a href="{{ route('register') }}" class="text-indigo-400 font-bold hover:underline">سجّل متجرك الآن</a>
    </div>
</div>
@endsection
