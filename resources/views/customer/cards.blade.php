@extends('layouts.app')

@section('title', 'كروت الولاء الخاصة بك')
@section('body_class', 'bg-slate-950 text-white min-h-screen py-8 px-4')

@section('content')
<main class="mx-auto max-w-3xl space-y-6">
    <header class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-slate-800 bg-slate-900 p-6">
        <div>
            <p class="text-xs font-bold uppercase tracking-widest text-indigo-300">WalaaPass</p>
            <h1 class="mt-1 text-2xl font-black">كروت الولاء الخاصة بك</h1>
            <p class="mt-2 text-sm text-slate-400">روابطك الشخصية آمنة، ويمكنك حفظ أي كارت في محفظة هاتفك.</p>
        </div>
        <form method="POST" action="{{ route('customer.logout') }}">
            @csrf
            <button type="submit" class="rounded-xl border border-slate-700 px-4 py-2.5 text-xs font-bold text-slate-300 transition hover:border-rose-500 hover:text-rose-300">
                تسجيل الخروج
            </button>
        </form>
    </header>

    @forelse($cardLinks as $cardLink)
        @php($pass = $cardLink['pass'])
        <article class="rounded-3xl border border-slate-800 bg-slate-900 p-6 shadow-xl">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-extrabold">{{ $pass->customer->name }}</h2>
                    <p class="mt-1 text-sm text-slate-400">{{ $pass->merchant->name }} · {{ $pass->program->name }}</p>
                </div>
                <span class="rounded-full bg-indigo-500/15 px-3 py-1 text-xs font-bold text-indigo-200">
                    {{ $pass->balanceLabel() }}
                </span>
            </div>
            <div class="mt-5 rounded-xl border border-slate-800 bg-slate-950 p-3">
                <p class="mb-1 text-[11px] font-bold text-slate-500">رابط الكارت الشخصي</p>
                <a href="{{ $cardLink['url'] }}" dir="ltr" class="block break-all text-sm font-semibold text-indigo-300 hover:underline">
                    {{ $cardLink['url'] }}
                </a>
            </div>
            <a href="{{ $cardLink['url'] }}" class="mt-4 inline-flex rounded-xl bg-indigo-600 px-5 py-3 text-sm font-extrabold transition hover:bg-indigo-500">
                فتح كارت {{ $pass->customer->name }}
            </a>
        </article>
    @empty
        <section class="rounded-3xl border border-slate-800 bg-slate-900 p-8 text-center">
            <h2 class="text-lg font-extrabold">لا توجد كروت مرتبطة بهذا البريد</h2>
            <p class="mt-2 text-sm text-slate-400">تأكدي من البريد المستخدم عند التسجيل، أو تواصلي مع المتجر لتحديث بيانات حسابك.</p>
        </section>
    @endforelse
</main>
@endsection