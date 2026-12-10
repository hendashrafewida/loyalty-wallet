@extends('layouts.app')

@section('title', 'تسجيل متجر جديد - WalaaPass')
@section('body_class', 'bg-slate-950 text-white min-h-screen flex items-center justify-center p-4')

@section('content')
<div class="w-full max-w-lg rounded-3xl bg-slate-900 border border-slate-800 p-7 shadow-2xl space-y-6">
    <div class="text-center space-y-1">
        <h1 class="text-2xl font-black">ابدأ نظام الولاء لمتجرك</h1>
        <p class="text-xs text-slate-400">ابدأ تجربة مجانية لمدة 14 يومًا واحصل على QR Code وكروت Apple و Google Wallet</p>
    </div>

    <div class="rounded-2xl border border-emerald-400/25 bg-emerald-400/10 p-4 text-sm leading-relaxed text-emerald-100">
        التسجيل يمنحك تجربة مجانية فقط؛ لا يتم اختيار أو تفعيل أي باقة مدفوعة من هذا النموذج. للاشتراك بعد التجربة، تواصلي معنا على واتساب وسيتم تفعيل الباقة بعد تأكيد التحويل.
        <a href="https://wa.me/201027116254?text={{ rawurlencode('مرحباً، أرغب في الاستفسار عن الاشتراك في WalaaPass.') }}"
           target="_blank" rel="noopener noreferrer"
           class="mt-3 inline-flex items-center gap-2 rounded-xl bg-[#25D366] px-4 py-2 font-bold text-white hover:bg-[#20bd5a]">
            <svg aria-hidden="true" viewBox="0 0 24 24" class="h-5 w-5 fill-current">
                <path d="M20.52 3.48A11.83 11.83 0 0 0 12.08 0C5.5 0 .15 5.34.15 11.92c0 2.1.55 4.15 1.6 5.96L.05 24l6.27-1.64a11.9 11.9 0 0 0 5.75 1.46h.01c6.57 0 11.92-5.35 11.92-11.92 0-3.18-1.24-6.17-3.48-8.42ZM12.08 21.8h-.01a9.9 9.9 0 0 1-5.04-1.38l-.36-.21-3.72.98.99-3.63-.23-.37a9.88 9.88 0 0 1-1.52-5.27c0-5.46 4.44-9.9 9.9-9.9a9.83 9.83 0 0 1 7 2.9 9.83 9.83 0 0 1 2.9 7c0 5.46-4.44 9.9-9.9 9.9Zm5.43-7.41c-.3-.15-1.77-.87-2.05-.97-.28-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.47-.89-.79-1.49-1.76-1.66-2.06-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.48-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.49s1.07 2.89 1.22 3.09c.15.2 2.1 3.2 5.08 4.49.71.31 1.27.49 1.7.63.72.23 1.37.2 1.89.12.58-.09 1.77-.72 2.02-1.42.25-.7.25-1.3.17-1.42-.08-.13-.28-.2-.58-.35Z"/>
            </svg>
            كلمينا على واتساب: 01027116254
        </a>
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
                <label class="block text-xs font-bold text-slate-300 mb-1">كلمة المرور</label>
                <input type="password" name="password" required dir="ltr" class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1">تأكيد كلمة المرور</label>
                <input type="password" name="password_confirmation" required dir="ltr" class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm">
            </div>
        </div>

        <button type="submit" class="w-full py-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 font-extrabold text-sm">
            إنشاء المتجر وبدء التجربة المجانية ✨
        </button>
    </form>
</div>
@endsection
