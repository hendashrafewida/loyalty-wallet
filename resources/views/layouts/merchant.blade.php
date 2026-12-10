@extends('layouts.app')

@section('body_class', 'bg-slate-100 text-slate-900 min-h-screen')

@section('content')
@php
    $merchant = auth()->user()->merchant;
@endphp
<div class="min-h-screen flex flex-col md:flex-row">
    {{-- Sidebar --}}
    <aside class="w-full md:w-64 bg-slate-950 text-white shrink-0 flex flex-col justify-between p-5">
        <div class="space-y-6">
            <div class="flex items-center justify-between">
                <a href="{{ route('merchant.dashboard') }}" class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-indigo-600 flex items-center justify-center font-black">W</div>
                    <div>
                        <div class="font-extrabold text-sm leading-tight">{{ $merchant->name }}</div>
                        <div class="text-[11px] text-slate-400">{{ $merchant->plan?->name }} • {{ $merchant->wallet_mode === 'production' ? 'Live' : 'Sandbox' }}</div>
                    </div>
                </a>
            </div>

            <nav class="space-y-1 text-sm">
                <a href="{{ route('merchant.dashboard') }}" class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl {{ request()->routeIs('merchant.dashboard') ? 'bg-indigo-600 text-white font-bold' : 'text-slate-300 hover:bg-slate-900' }}">
                    <span>📊</span><span>نظرة عامة والتحليلات</span>
                </a>
                <a href="{{ route('merchant.designer.edit') }}" class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl {{ request()->routeIs('merchant.designer.*') ? 'bg-indigo-600 text-white font-bold' : 'text-slate-300 hover:bg-slate-900' }}">
                    <span>🎨</span><span>مصمم الكارت التفاعلي</span>
                </a>
                <a href="{{ route('merchant.branches.index') }}" class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl {{ request()->routeIs('merchant.branches.*') ? 'bg-indigo-600 text-white font-bold' : 'text-slate-300 hover:bg-slate-900' }}">
                    <span>📍</span><span>الفروع و Geofencing</span>
                </a>
                <a href="{{ route('merchant.automations.index') }}" class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl {{ request()->routeIs('merchant.automations.*') ? 'bg-indigo-600 text-white font-bold' : 'text-slate-300 hover:bg-slate-900' }}">
                    <span>🔔</span><span>الأتمتة والإشعارات</span>
                </a>
                <a href="{{ route('merchant.customers.index') }}" class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl {{ request()->routeIs('merchant.customers.*') ? 'bg-indigo-600 text-white font-bold' : 'text-slate-300 hover:bg-slate-900' }}">
                    <span>👥</span><span>العملاء والولاء</span>
                </a>
                <a href="{{ route('merchant.staff.index') }}" class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl {{ request()->routeIs('merchant.staff.*') ? 'bg-indigo-600 text-white font-bold' : 'text-slate-300 hover:bg-slate-900' }}">
                    <span>🧾</span><span>الكاشير وسجل العمليات</span>
                </a>
                <a href="{{ route('merchant.standee') }}" class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl {{ request()->routeIs('merchant.standee') ? 'bg-indigo-600 text-white font-bold' : 'text-slate-300 hover:bg-slate-900' }}">
                    <span>🖨️</span><span>بوستر QR للطباعة</span>
                </a>
                <a href="{{ route('merchant.settings.edit') }}" class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl {{ request()->routeIs('merchant.settings.*') ? 'bg-indigo-600 text-white font-bold' : 'text-slate-300 hover:bg-slate-900' }}">
                    <span>⚙️</span><span>شهادات Apple و Google</span>
                </a>
            </nav>

            <div class="pt-4 border-t border-slate-800 space-y-2">
                <a href="{{ route('cashier.index', $merchant->slug) }}" target="_blank" class="block text-center py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 font-bold text-xs">
                    📱 فتح شاشة الكاشير
                </a>
                <a href="{{ route('public.join', $merchant->slug) }}" target="_blank" class="block text-center py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 font-bold text-xs">
                    🔗 رابط تسجيل العميل (QR)
                </a>
            </div>
        </div>

        <form method="POST" action="{{ route('logout') }}" class="pt-4">
            @csrf
            <button type="submit" class="w-full text-center py-2 rounded-xl bg-slate-900 hover:bg-rose-600/20 text-slate-400 hover:text-rose-300 text-xs font-bold">
                تسجيل الخروج
            </button>
        </form>
    </aside>

    {{-- Content --}}
    <main class="flex-1 p-5 md:p-8 space-y-6 overflow-x-hidden">
        @if(session('success'))
            <div class="rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 text-sm font-bold">
                ✓ {{ session('success') }}
            </div>
        @endif

        @if(session('warning'))
            <div role="status" class="rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 px-4 py-3 text-sm font-bold">
                ⚠ {{ session('warning') }}
            </div>
        @endif

        @if($errors->any())
            <div class="rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 text-sm space-y-1">
                @foreach($errors->all() as $error)
                    <div>• {{ $error }}</div>
                @endforeach
            </div>
        @endif

        @yield('merchant_content')
    </main>
</div>
@endsection
