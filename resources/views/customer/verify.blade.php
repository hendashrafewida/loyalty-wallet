@extends('layouts.app')

@section('title', 'تأكيد البريد الإلكتروني - WalaaPass')
@section('body_class', 'bg-slate-950 text-white min-h-screen flex items-center justify-center p-4')

@section('content')
<main class="w-full max-w-md rounded-3xl border border-slate-800 bg-slate-900 p-7 shadow-2xl">
    <div class="mb-6 text-center">
        <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-600 text-2xl">✉</div>
        <h1 class="text-2xl font-black">تحققي من بريدك</h1>
        <p class="mt-2 text-sm text-slate-400">أدخلي الرمز المكوّن من 6 أرقام. تنتهي صلاحيته بعد 10 دقائق.</p>
        @if(session('status'))
            <p role="status" class="mt-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3 text-xs text-emerald-200">
                {{ session('status') }}
            </p>
        @endif
    </div>

    @if($errors->any())
        <div role="alert" class="mb-4 rounded-xl border border-rose-500/30 bg-rose-500/10 p-3 text-sm text-rose-200">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('customer.verify.post') }}" class="space-y-4">
        @csrf
        <div>
            <label for="code" class="mb-1.5 block text-sm font-bold text-slate-300">رمز التحقق</label>
            <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                   required autocomplete="one-time-code" dir="ltr" autofocus
                   class="w-full rounded-xl border border-slate-700 bg-slate-800 px-4 py-4 text-center font-mono text-2xl font-black tracking-[0.5em] text-white outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/30">
        </div>
        <button type="submit" class="w-full rounded-xl bg-emerald-600 py-3.5 text-sm font-extrabold transition hover:bg-emerald-500">
            تأكيد الدخول وعرض كروتي
        </button>
    </form>
    @if(session('pending_customer_email'))
        <form method="POST" action="{{ route('customer.login.code') }}" class="mt-4 text-center">
            @csrf
            <input type="hidden" name="email" value="{{ session('pending_customer_email') }}">
            <button type="submit" class="text-xs font-bold text-indigo-300 hover:underline">إعادة إرسال رمز جديد</button>
        </form>
    @endif
    <form method="GET" action="{{ route('customer.login') }}" class="mt-3 text-center">
        <button type="submit" class="text-xs font-bold text-slate-400 hover:text-white">استخدام بريد إلكتروني آخر</button>
    </form>
</main>
@endsection