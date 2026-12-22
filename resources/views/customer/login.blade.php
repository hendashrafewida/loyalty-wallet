@extends('layouts.app')

@section('title', 'دخول العميل - WalaaPass')
@section('body_class', 'bg-slate-950 text-white min-h-screen flex items-center justify-center p-4')

@section('content')
<main class="w-full max-w-md rounded-3xl border border-slate-800 bg-slate-900 p-7 shadow-2xl">
    <div class="mb-6 text-center">
        <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-indigo-600 text-2xl font-black">W</div>
        <h1 class="text-2xl font-black">كروت الولاء الخاصة بك</h1>
        <p class="mt-2 text-sm text-slate-400">أدخلي بريدك الإلكتروني لنرسل لك رمز دخول آمنًا.</p>
    </div>

    @if(session('status'))
        <p role="status" class="mb-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-200">
            {{ session('status') }}
        </p>
    @endif

    @if($errors->any())
        <div role="alert" class="mb-4 rounded-xl border border-rose-500/30 bg-rose-500/10 p-3 text-sm text-rose-200">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('customer.login.code') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="mb-1.5 block text-sm font-bold text-slate-300">البريد الإلكتروني</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="255"
                   autocomplete="email" dir="ltr"
                   class="w-full rounded-xl border border-slate-700 bg-slate-800 px-4 py-3 text-sm text-white outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/30">
        </div>
        <button type="submit" class="w-full rounded-xl bg-indigo-600 py-3.5 text-sm font-extrabold transition hover:bg-indigo-500">
            إرسال رمز الدخول
        </button>
    </form>

    <p class="mt-5 text-center text-xs leading-relaxed text-slate-500">
        لا تملكين كارتًا بعد؟
        <a href="{{ route('home') }}" class="font-bold text-indigo-300 hover:underline">اختاري متجرًا وابدئي التسجيل</a>
    </p>
</main>
@endsection