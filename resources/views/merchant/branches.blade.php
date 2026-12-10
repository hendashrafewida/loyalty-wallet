@extends('layouts.merchant')

@section('title', "الفروع و Geofencing - {$merchant->name}")

@section('merchant_content')
<div class="flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-2xl font-black">الفروع والإشعارات الجغرافية (Geofencing)</h1>
        <p class="text-sm text-slate-500">أدخل إحداثيات الفرع الصحيحة. تنبيه الويب يحتاج إذن الموقع والصفحة مفتوحة؛ وتنبيهات شاشة القفل تتطلب بطاقة Apple/Google أصلية مهيأة بشهادات الإنتاج.</p>
    </div>
    <span class="px-3 py-1.5 rounded-xl bg-white border border-slate-200 text-xs font-bold">
        المستخدم: {{ $branches->count() }} / {{ $merchant->plan->max_branches }} فرع
    </span>
</div>

<div class="grid lg:grid-cols-12 gap-6">
    <form method="POST" action="{{ route('merchant.branches.store') }}" class="lg:col-span-5 rounded-2xl bg-white border border-slate-200 p-6 space-y-4 h-fit">
        @csrf
        <h2 class="font-extrabold text-base">إضافة فرع جديد</h2>

        <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">اسم الفرع</label>
            <input type="text" name="name" required placeholder="مثال: فرع الزمالك" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">العنوان</label>
            <input type="text" name="address" placeholder="شارع 26 يوليو..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">خط العرض (Latitude)</label>
                <input type="number" step="0.0000001" name="latitude" required value="30.0609000" dir="ltr" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">خط الطول (Longitude)</label>
                <input type="number" step="0.0000001" name="longitude" required value="31.2197000" dir="ltr" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">نطاق التنبيه (متر)</label>
                <input type="number" name="geofence_radius" value="150" min="50" max="2000" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">هاتف الفرع</label>
                <input type="text" name="phone" dir="ltr" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">رسالة شاشة القفل عند الاقتراب (relevantText)</label>
            <input type="text" name="relevant_text" required placeholder="أهلاً بك! أنت قريب من فرعنا، مرّر كارتك واكسب ختماً ☕"
                   class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
        </div>

        <button type="submit" class="w-full py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-sm">
            حفظ الفرع وإضافته للكروت 📍
        </button>
    </form>

    <div class="lg:col-span-7 space-y-4">
        @forelse($branches as $branch)
            <div class="rounded-2xl bg-white border border-slate-200 p-5 space-y-3">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="font-extrabold text-base">{{ $branch->name }}</h3>
                            <span class="text-[11px] px-2 py-0.5 rounded-full {{ $branch->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
                                {{ $branch->is_active ? 'مفعّل' : 'متوقف' }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5">{{ $branch->address }} • GPS: <span dir="ltr">{{ $branch->latitude }}, {{ $branch->longitude }}</span> ({{ $branch->geofence_radius }}م)</p>
                    </div>
                    <form method="POST" action="{{ route('merchant.branches.destroy', $branch) }}" onsubmit="return confirm('حذف هذا الفرع؟')">
                        @csrf @method('DELETE')
                        <button class="text-xs text-rose-600 hover:underline font-bold">حذف</button>
                    </form>
                </div>
                <div class="rounded-xl bg-indigo-50 border border-indigo-100 px-3.5 py-2.5 text-xs text-indigo-900">
                    🔔 <strong>رسالة الاقتراب:</strong> {{ $branch->relevant_text }}
                </div>
            </div>
        @empty
            <div class="rounded-2xl bg-white border border-slate-200 p-8 text-center text-sm text-slate-400">
                لا توجد فروع مسجلة حالياً.
            </div>
        @endforelse
    </div>
</div>
@endsection
