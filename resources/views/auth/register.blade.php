@extends('layouts.app')

@section('title', 'تسجيل متجر جديد - WalaaPass')
@section('body_class', 'bg-slate-950 text-white min-h-screen flex items-center justify-center p-4')

@section('content')
<div class="w-full max-w-lg rounded-3xl bg-slate-900 border border-slate-800 p-7 shadow-2xl space-y-6">
    <div class="text-center space-y-1">
        <h1 class="text-2xl font-black">ابدأ نظام الولاء لمتجرك</h1>
        <p class="text-xs text-slate-400">ابدأ تجربة مجانية لمدة 14 يومًا واحصل على QR Code وكروت Apple و Google Wallet</p>
    </div>

    @if($errors->any())
        <div class="rounded-xl bg-rose-500/15 border border-rose-500/30 p-3 text-xs text-rose-200 space-y-1">
            @foreach($errors->all() as $err)<div>• {{ $err }}</div>@endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('register.post') }}" class="space-y-4">
        @csrf
        <div class="grid sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1">اسم المالك</label>
                <input type="text" name="owner_name" value="{{ old('owner_name') }}" required class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1">اسم المحل / المطعم / الكافيه</label>
                <input type="text" name="merchant_name" value="{{ old('merchant_name') }}" required class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm">
            </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1">نوع النشاط</label>
                <select name="category" class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm">
                    <option value="cafe">كافيه</option>
                    <option value="restaurant">مطعم</option>
                    <option value="retail">متجر / محل</option>
                    <option value="salon">صالون / عناية</option>
                    <option value="other">نشاط آخر</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1">نوع برنامج الولاء</label>
                <select name="program_type" class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm">
                    <option value="stamps">كارت أختام (Stamps)</option>
                    <option value="points">كارت نقاط (Points)</option>
                    <option value="cashback">كاش باك (Cashback)</option>
                    <option value="membership">عضوية VIP</option>
                </select>
            </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1">البريد الإلكتروني</label>
                <input type="email" name="email" value="{{ old('email') }}" required dir="ltr" class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1">رقم الهاتف</label>
                <input type="tel" name="phone" value="{{ old('phone') }}" required dir="ltr" class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm">
            </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1">كلمة المرور (8 أحرف على الأقل)</label>
                <input type="password" name="password" minlength="8" required dir="ltr" class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1">تأكيد كلمة المرور</label>
                <input type="password" name="password_confirmation" minlength="8" required dir="ltr" class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm">
            </div>
        </div>

        <button type="submit" class="w-full py-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 font-extrabold text-sm">
            إنشاء المتجر وبدء التجربة المجانية ✨
        </button>
    </form>

    <div class="text-center text-xs text-slate-400">
        لديك حساب متجر بالفعل؟ <a href="{{ route('login') }}" class="text-indigo-400 font-bold hover:underline">تسجيل الدخول</a>
    </div>
</div>
@endsection
