@extends('layouts.merchant')

@section('title', "الكاشير وسجل العمليات - {$merchant->name}")

@section('merchant_content')
<div class="flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-2xl font-black">فريق الكاشير والرقابة (Anti-Fraud)</h1>
        <p class="text-sm text-slate-500">كل كاشير يمتلك رمز PIN خاص لتسجيل الأختام وصرف المكافآت مع تسجيل كامل لكل عملية</p>
    </div>
    <a href="{{ route('cashier.index', $merchant->slug) }}" target="_blank" class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold">
        فتح تطبيق الكاشير 📱
    </a>
</div>

<div class="grid lg:grid-cols-12 gap-6">
    <form method="POST" action="{{ route('merchant.staff.store') }}" class="lg:col-span-4 rounded-2xl bg-white border border-slate-200 p-6 space-y-4 h-fit">
        @csrf
        <h2 class="font-extrabold text-base">إضافة كاشير جديد</h2>
        <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">اسم الموظف</label>
            <input type="text" name="name" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
        </div>
        <div class="grid sm:grid-cols-2 gap-2">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">اسم المستخدم</label>
                <input type="text" name="username" required minlength="4" maxlength="100" autocomplete="off" dir="ltr" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">كلمة المرور</label>
                <input type="password" name="password" required minlength="8" maxlength="100" autocomplete="new-password" dir="ltr" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
            </div>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">تأكيد كلمة المرور</label>
            <input type="password" name="password_confirmation" required minlength="8" maxlength="100" autocomplete="new-password" dir="ltr" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">رمز الدخول (PIN من 4–6 أرقام)</label>
            <input type="text" name="pin" required minlength="4" maxlength="10" dir="ltr" placeholder="5678" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-mono">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">الفرع</label>
            <select name="branch_id" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                <option value="">كل الفروع</option>
                @foreach($branches as $b)
                    <option value="{{ $b->id }}">{{ $b->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">الصلاحية</label>
            <select name="role" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                <option value="cashier">كاشير</option>
                <option value="supervisor">مشرف</option>
            </select>
        </div>
        <button class="w-full py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-sm">إضافة الموظف</button>
    </form>

    <div class="lg:col-span-8 space-y-6">
        <div class="rounded-2xl bg-white border border-slate-200 p-5 space-y-3">
            <h2 class="font-extrabold text-base">الموظفون المسجلون</h2>
            <div class="divide-y divide-slate-100">
                @foreach($staffMembers as $s)
                    <div class="py-4 space-y-3 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <div class="font-extrabold text-sm">{{ $s->name }} <span class="text-slate-400 font-normal">({{ $s->role }})</span></div>
                                <div class="text-slate-500">الفرع: {{ $s->branch?->name ?? 'كل الفروع' }} • آخر نشاط: {{ $s->last_active_at?->diffForHumans() ?? 'لم يسجل دخول' }}</div>
                            </div>
                            <form method="POST" action="{{ route('merchant.staff.toggle', $s) }}">
                                @csrf
                                <button class="px-3 py-1.5 rounded-lg font-bold {{ $s->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
                                    {{ $s->is_active ? 'نشط (تعطيل)' : 'معطّل (تفعيل)' }}
                                </button>
                            </form>
                        </div>

                        @if($s->must_change_password)
                            <p role="alert" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-amber-800">
                                كلمة المرور الافتراضية لهذا الحساب غير آمنة. حدّثيها قبل السماح للكاشير بتسجيل الدخول.
                            </p>
                        @elseif(! $s->username || ! $s->password_hash)
                            <p role="alert" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-amber-800">
                                هذا الحساب يعمل برمز PIN فقط. يرجى تعيين اسم مستخدم وكلمة مرور له أدناه لتفادي تعطّله مع الموظفين الجدد.
                            </p>
                        @endif
                        <form method="POST" action="{{ route('merchant.staff.credentials.update', $s) }}" class="grid sm:grid-cols-3 items-end gap-2 rounded-xl bg-slate-50 p-3">
                            @csrf
                            @method('PUT')
                            <div>
                                <label class="mb-1 block text-[11px] font-bold text-slate-500">اسم المستخدم</label>
                                <input type="text" name="username" required minlength="4" maxlength="100" value="{{ $s->username }}" autocomplete="username" dir="ltr" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-bold text-slate-500">كلمة مرور جديدة</label>
                                <input type="password" name="password" required minlength="8" maxlength="100" autocomplete="new-password" dir="ltr" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                            </div>
                            <div class="flex gap-2">
                                <input type="password" name="password_confirmation" required minlength="8" maxlength="100" autocomplete="new-password" dir="ltr" aria-label="تأكيد كلمة المرور" class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2" placeholder="تأكيد كلمة المرور">
                                <button type="submit" class="rounded-lg bg-indigo-600 px-3 py-2 font-bold text-white">تحديث الدخول</button>
                            </div>
                        </form>

                        <form method="POST" action="{{ route('merchant.staff.pin.update', $s) }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            @method('PUT')
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">رمز دخول جديد</label>
                                <input type="password" name="pin" required minlength="4" maxlength="10" autocomplete="new-password" class="w-40 rounded-lg border border-slate-300 px-3 py-2 font-mono" placeholder="4–10 أحرف">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">تأكيد الرمز</label>
                                <input type="password" name="pin_confirmation" required minlength="4" maxlength="10" autocomplete="new-password" class="w-40 rounded-lg border border-slate-300 px-3 py-2 font-mono" placeholder="أعيدي كتابة الرمز">
                            </div>
                            <button type="submit" class="px-3 py-2 rounded-lg bg-indigo-50 text-indigo-700 hover:bg-indigo-100 font-bold">تغيير الرمز</button>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="rounded-2xl bg-white border border-slate-200 p-5 space-y-3">
            <h2 class="font-extrabold text-base">سجل حركات الكاشير (Audit Log)</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-right">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="p-2.5">العملية</th>
                            <th class="p-2.5">العميل</th>
                            <th class="p-2.5">الكاشير</th>
                            <th class="p-2.5">الفرع</th>
                            <th class="p-2.5">التغيير</th>
                            <th class="p-2.5">الوقت</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($transactions as $tx)
                            <tr>
                                <td class="p-2.5 font-bold">{{ $tx->typeLabel() }}</td>
                                <td class="p-2.5">{{ $tx->pass?->customer?->name ?? '—' }}</td>
                                <td class="p-2.5">{{ $tx->staff?->name ?? 'أتمتة النظام' }}</td>
                                <td class="p-2.5">{{ $tx->branch?->name ?? '—' }}</td>
                                <td class="p-2.5 font-mono" dir="ltr">
                                    @if($tx->stamps_delta) {{ $tx->stamps_delta > 0 ? '+' : '' }}{{ $tx->stamps_delta }} stamps @endif
                                    @if($tx->points_delta) {{ $tx->points_delta > 0 ? '+' : '' }}{{ $tx->points_delta }} pts @endif
                                    @if((float)$tx->cashback_delta != 0) {{ $tx->cashback_delta }} EGP @endif
                                </td>
                                <td class="p-2.5 text-slate-400">{{ $tx->created_at->diffForHumans() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-6 text-center text-slate-400">لا توجد عمليات مسجلة بعد.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
