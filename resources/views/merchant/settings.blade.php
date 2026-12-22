@extends('layouts.merchant')

@section('title', "إعدادات المحفظة والشهادات - {$merchant->name}")

@section('merchant_content')
<div class="max-w-3xl space-y-6">
    <div>
        <h1 class="text-2xl font-black">إعدادات المتجر وشهادات Apple & Google Wallet</h1>
        <p class="text-sm text-slate-500">وضع Sandbox للمعاينة فقط: لا يضيف كروتاً حقيقية ولا يرسل إشعارات للمحافظ. للتفعيل الفعلي، أكملي إعدادات كل محفظة ثم اختاري Production.</p>
    </div>

    <form method="POST" action="{{ route('merchant.settings.update') }}" enctype="multipart/form-data"
          class="rounded-2xl bg-white border border-slate-200 p-6 space-y-6">
        @csrf

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">اسم المتجر</label>
                <input type="text" name="name" value="{{ old('name', $merchant->name) }}" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">وضع التشغيل (Wallet Mode)</label>
                <select name="wallet_mode" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-bold">
                    <option value="sandbox" @selected($merchant->wallet_mode === 'sandbox')>Sandbox (معاينة فقط، بدون حفظ أو إشعارات فعلية)</option>
                    <option value="production" @selected($merchant->wallet_mode === 'production')>Production (توقيع فعلي بشهادات Apple/Google)</option>
                </select>
            </div>
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">رابط تقييم Google Maps للمحل</label>
            <input type="url" name="google_review_url" value="{{ old('google_review_url', $merchant->google_review_url) }}" dir="ltr"
                   placeholder="https://g.page/r/..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
        </div>

        {{-- Apple Wallet --}}
        @php
            $appleIssues = $merchant->appleReadinessIssues();
            $googleIssues = $merchant->googleReadinessIssues();
            $googleSaEmail = $merchant->googleServiceAccountEmail();
        @endphp
        <div class="rounded-2xl bg-slate-50 border border-slate-200 p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-extrabold text-sm"> إعدادات Apple Wallet (.pkpass & APNs)</h2>
                <span class="text-xs font-bold {{ $merchant->hasAppleProductionCredentials() ? 'text-emerald-600' : 'text-amber-600' }}">
                    {{ $merchant->hasAppleProductionCredentials() ? '✓ الشهادات مكتملة ومفعّلة' : ($merchant->wallet_mode === 'sandbox' ? 'وضع Sandbox' : 'الإعداد غير مكتمل') }}
                </span>
            </div>
            <div class="grid sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 mb-1">Pass Type Identifier</label>
                    <input type="text" name="apple_pass_type_id" value="{{ old('apple_pass_type_id', $merchant->apple_pass_type_id) }}" placeholder="pass.com.yourshop.loyalty" dir="ltr" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 mb-1">Apple Team ID</label>
                    <input type="text" name="apple_team_id" value="{{ old('apple_team_id', $merchant->apple_team_id) }}" placeholder="AB12CD34EF" dir="ltr" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 mb-1">كلمة مرور شهادة .p12</label>
                    <input type="password" name="apple_cert_password" placeholder="••••••" dir="ltr" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                </div>
            </div>
            <div class="grid sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 mb-1">
                        ملف الشهادة (.p12)
                        @if($merchant->resolvedAppleCertPath()) <span class="text-emerald-600">(مرفوع ✓)</span> @endif
                    </label>
                    <input type="file" name="apple_cert" accept=".p12,.pfx" class="w-full text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 mb-1">
                        ملف Apple WWDR CA (.pem أو .cer)
                        @if($merchant->resolvedAppleWwdrPath()) <span class="text-emerald-600">(مرفوع ✓)</span> @endif
                    </label>
                    <input type="file" name="apple_wwdr" accept=".pem,.cer,.crt" class="w-full text-xs">
                </div>
            </div>
            @if($appleIssues !== [])
                <ul class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 space-y-1">
                    @foreach($appleIssues as $issue)
                        <li>• {{ $issue }}</li>
                    @endforeach
                </ul>
            @endif
            <p class="text-xs leading-relaxed text-slate-500">لاستقبال تحديثات Apple Wallet، يجب أن يكون الكارت موقّعاً بشهادة Pass Type ID وملف AppleWWDRCAG4 على نطاق HTTPS؛ بعدها يسجل iPhone نفسه لاستقبال تحديثات APNs.</p>
        </div>

        {{-- Google Wallet --}}
        <div class="rounded-2xl bg-slate-50 border border-slate-200 p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-extrabold text-sm">G إعدادات Google Wallet API</h2>
                <span class="text-xs font-bold {{ $merchant->hasGoogleProductionCredentials() ? 'text-emerald-600' : 'text-amber-600' }}">
                    {{ $merchant->hasGoogleProductionCredentials() ? '✓ جاهز للتوقيع الفعلي' : ($merchant->wallet_mode === 'sandbox' ? 'وضع Sandbox' : 'الإعداد غير مكتمل') }}
                </span>
            </div>
            <div class="grid sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 mb-1">Google Issuer ID</label>
                    <input type="text" name="google_issuer_id" value="{{ old('google_issuer_id', $merchant->google_issuer_id) }}" placeholder="3388000000022..." dir="ltr" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 mb-1">Class ID (اختياري)</label>
                    <input type="text" name="google_class_id" value="{{ old('google_class_id', $merchant->google_class_id) }}" placeholder="loyalty_class_1" dir="ltr" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                </div>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 mb-1">
                    ملف Google Service Account (.json)
                    @if($merchant->resolvedGoogleServiceAccountPath()) <span class="text-emerald-600">(مرفوع ✓)</span> @endif
                </label>
                <input type="file" name="google_sa_json" accept=".json,application/json" class="w-full text-xs">
                @if($googleSaEmail)
                    <p class="mt-1.5 text-[11px] text-slate-600">
                        أضيفي هذا البريد في <strong>Google Pay &amp; Wallet Console → Users</strong> بصلاحية Developer/Admin:
                        <code dir="ltr" class="rounded bg-slate-200 px-1.5 py-0.5 font-mono text-slate-900">{{ $googleSaEmail }}</code>
                    </p>
                @endif
            </div>
            @if($googleIssues !== [])
                <ul class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 space-y-1">
                    @foreach($googleIssues as $issue)
                        <li>• {{ $issue }}</li>
                    @endforeach
                </ul>
            @endif
            <p class="text-xs leading-relaxed text-slate-500">يتطلب Google Wallet تفعيل Google Wallet API، ومنح صلاحية لحساب الخدمة داخل Google Wallet Console، والحصول على Publishing Access لظهور الكارت لكل العملاء (بدون وضع Demo).</p>
        </div>

        <button type="submit" class="px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-sm">
            حفظ الإعدادات
        </button>
    </form>
</div>
@endsection
