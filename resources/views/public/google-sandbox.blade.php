@extends('layouts.app')

@section('title', "معاينة Google Wallet - {$merchant->name}")
@section('body_class', 'bg-slate-950 text-white min-h-screen py-8 px-4')

@section('content')
<div class="max-w-2xl mx-auto space-y-5">
    <div class="flex items-center justify-between">
        <div>
            <span class="px-3 py-1 rounded-full text-xs font-bold bg-amber-500/20 text-amber-300">Google Wallet Sandbox Preview</span>
            <h1 class="text-xl font-extrabold mt-2">معاينة كارت Google Wallet والـ JWT الموقّع</h1>
        </div>
        <a href="{{ route('public.card.show', $pass->public_token) }}" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs font-bold">
            العودة للكارت ←
        </a>
    </div>

    <div class="rounded-2xl bg-slate-900 border border-slate-800 p-5 space-y-3 text-xs">
        <p class="text-slate-300 leading-relaxed">
            يعمل هذا المتجر حالياً في وضع <strong>Sandbox</strong>. عند رفع ملف <code>service-account.json</code> وإدخال <code>Issuer ID</code> في إعدادات التاجر، سيتم التوجيه مباشرة إلى رابط Google Wallet الرسمي:
        </p>
        <div class="p-3 rounded-xl bg-slate-950 border border-slate-800 font-mono text-[11px] break-all text-emerald-300" dir="ltr">
            {{ $googleSave['save_url'] }}
        </div>
    </div>

    <div class="grid md:grid-cols-2 gap-4">
        <div class="rounded-2xl bg-slate-900 border border-slate-800 p-4">
            <div class="text-xs font-bold text-indigo-300 mb-2">LoyaltyClass Payload</div>
            <pre class="text-[11px] font-mono text-slate-300 overflow-x-auto" dir="ltr">{{ json_encode($classPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
        </div>
        <div class="rounded-2xl bg-slate-900 border border-slate-800 p-4">
            <div class="text-xs font-bold text-emerald-300 mb-2">LoyaltyObject Payload</div>
            <pre class="text-[11px] font-mono text-slate-300 overflow-x-auto" dir="ltr">{{ json_encode($objectPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
        </div>
    </div>
</div>
@endsection
