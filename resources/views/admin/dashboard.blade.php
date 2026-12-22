@extends('layouts.app')

@section('title', 'لوحة إدارة المنصة - Super Admin')
@section('body_class', 'bg-slate-100 text-slate-900 min-h-screen')

@section('content')
<header class="bg-slate-950 text-white px-6 py-4 flex items-center justify-between">
    <div class="flex items-center gap-3">
        <div class="w-9 h-9 rounded-xl bg-indigo-600 flex items-center justify-center font-black">W</div>
        <div>
            <div class="font-extrabold text-base">WalaaPass Super Admin</div>
            <div class="text-[11px] text-slate-400">إدارة التُجار، الباقات، والاشتراكات</div>
        </div>
    </div>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-rose-600 text-xs font-bold">خروج</button>
    </form>
</header>

<main class="max-w-7xl mx-auto p-6 space-y-6">
    @if(session('success'))
        <div class="rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 text-sm font-bold">
            ✓ {{ session('success') }}
        </div>
    @endif
    @if($errors->any())
        <div class="rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 text-sm">
            @foreach($errors->all() as $error)
                <div>• {{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl bg-white border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-bold">التُجار المسجلون</div>
            <div class="text-3xl font-black mt-1">{{ $merchants->count() }}</div>
            <div class="text-[11px] text-slate-400 mt-1">{{ $newMerchantsToday }} تاجر جديد اليوم</div>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-bold">العائد الشهري (MRR)</div>
            <div class="text-3xl font-black text-emerald-600 mt-1">{{ number_format($mrr, 0) }} <span class="text-xs">EGP</span></div>
            <div class="text-[11px] text-slate-400 mt-1">{{ $activeMerchants }} اشتراك نشط</div>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-bold">إجمالي العملاء بالمنصة</div>
            <div class="text-3xl font-black text-indigo-600 mt-1">{{ number_format($totalCustomers) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">{{ $newCustomersToday }} عميل جديد اليوم</div>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-bold">إجمالي الإشعارات المرسلة</div>
            <div class="text-3xl font-black text-amber-600 mt-1">{{ number_format($totalNotifications) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">{{ number_format($totalVisits) }} زيارة مسجلة</div>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-bold">تجارب مجانية</div>
            <div class="text-3xl font-black text-violet-600 mt-1">{{ $trialMerchants }}</div>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-bold">اشتراكات موقوفة</div>
            <div class="text-3xl font-black text-rose-600 mt-1">{{ $suspendedMerchants }}</div>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-bold">تجديد خلال 7 أيام</div>
            <div class="text-3xl font-black text-orange-600 mt-1">{{ $expiringMerchants }}</div>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-5">
            <div class="text-xs text-slate-500 font-bold">كروت الولاء الصادرة</div>
            <div class="text-3xl font-black text-cyan-600 mt-1">{{ number_format($totalPasses) }}</div>
        </div>
    </div>

    <details class="rounded-2xl bg-white border border-slate-200 p-5">
        <summary class="cursor-pointer font-extrabold">＋ إضافة عميل جديد وإنشاء نظام الولاء له</summary>
        <form method="POST" action="{{ route('admin.merchants.store') }}" enctype="multipart/form-data" class="mt-5 grid md:grid-cols-2 xl:grid-cols-3 gap-4">
            @csrf
            <label class="text-xs font-bold">اسم النشاط
                <input name="merchant_name" value="{{ old('merchant_name') }}" required maxlength="120" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="text-xs font-bold">نوع النشاط
                <select name="category" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <option value="cafe" @selected(old('category') === 'cafe')>كافيه</option>
                    <option value="restaurant" @selected(old('category') === 'restaurant')>مطعم</option>
                    <option value="retail" @selected(old('category') === 'retail')>متجر</option>
                    <option value="salon" @selected(old('category') === 'salon')>صالون</option>
                    <option value="other" @selected(old('category') === 'other')>نشاط آخر</option>
                </select>
            </label>
            <label class="text-xs font-bold">الباقة
                <select name="plan_id" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    @foreach($plans->where('is_active', true) as $plan)
                        <option value="{{ $plan->id }}" @selected(old('plan_id') == $plan->id)>{{ $plan->name }} — {{ number_format((float) $plan->price_monthly, 0) }} {{ $plan->currency }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-xs font-bold">اسم صاحب النشاط
                <input name="owner_name" value="{{ old('owner_name') }}" required maxlength="120" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="text-xs font-bold">بريد الدخول
                <input type="email" name="email" value="{{ old('email') }}" required maxlength="255" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" dir="ltr">
            </label>
            <label class="text-xs font-bold">كلمة مرور أولية (8 أحرف على الأقل)
                <input type="password" name="password" required minlength="8" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="text-xs font-bold">تأكيد كلمة المرور
                <input type="password" name="password_confirmation" required minlength="8" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="text-xs font-bold">هاتف النشاط
                <input name="phone" value="{{ old('phone') }}" required maxlength="40" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" dir="ltr">
            </label>
            <label class="text-xs font-bold">شعار النشاط (اختياري)
                <input type="file" name="logo" accept="image/*" class="mt-2 block w-full text-xs">
            </label>
            <label class="text-xs font-bold">نوع برنامج الولاء
                <select name="program_type" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <option value="stamps" @selected(old('program_type', 'stamps') === 'stamps')>أختام</option>
                    <option value="points" @selected(old('program_type') === 'points')>نقاط</option>
                    <option value="cashback" @selected(old('program_type') === 'cashback')>كاش باك</option>
                    <option value="membership" @selected(old('program_type') === 'membership')>عضوية ومستويات</option>
                </select>
            </label>
            <label class="text-xs font-bold">وصف المكافأة
                <input name="reward_title" value="{{ old('reward_title', 'مشروب أو طلب مجاني') }}" required maxlength="140" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="text-xs font-bold">الأختام المطلوبة
                <select name="stamps_required" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    <option value="5" @selected(old('stamps_required', 6) == 5)>5 أختام</option>
                    <option value="6" @selected(old('stamps_required', 6) == 6)>6 أختام</option>
                    <option value="10" @selected(old('stamps_required', 6) == 10)>10 أختام</option>
                </select>
            </label>
            <label class="text-xs font-bold">جنيهات لكل وحدة نقاط
                <input type="number" name="currency_unit" value="{{ old('currency_unit', 10) }}" required min="1" step="0.5" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="text-xs font-bold">النقاط المكتسبة لكل وحدة
                <input type="number" name="points_per_unit" value="{{ old('points_per_unit', 1) }}" required min="1" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="text-xs font-bold">تكلفة المكافأة بالنقاط
                <input type="number" name="reward_points_cost" value="{{ old('reward_points_cost', 100) }}" required min="1" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="text-xs font-bold">نسبة الكاش باك %
                <input type="number" name="cashback_percent" value="{{ old('cashback_percent', 5) }}" required min="0.5" max="50" step="0.5" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="text-xs font-bold">اسم الفرع الرئيسي
                <input name="branch_name" value="{{ old('branch_name', 'الفرع الرئيسي') }}" required maxlength="120" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="text-xs font-bold">عنوان الفرع
                <input name="branch_address" value="{{ old('branch_address') }}" required maxlength="255" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="text-xs font-bold">Latitude (من خرائط Google)
                <input type="number" name="latitude" value="{{ old('latitude') }}" required min="-90" max="90" step="0.0000001" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" dir="ltr">
            </label>
            <label class="text-xs font-bold">Longitude (من خرائط Google)
                <input type="number" name="longitude" value="{{ old('longitude') }}" required min="-180" max="180" step="0.0000001" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" dir="ltr">
            </label>
            <label class="text-xs font-bold">نطاق تنبيه الموقع (متر)
                <input type="number" name="geofence_radius" value="{{ old('geofence_radius', 150) }}" required min="50" max="2000" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="text-xs font-bold">رابط تقييم Google (اختياري)
                <input type="url" name="google_review_url" value="{{ old('google_review_url') }}" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" dir="ltr">
            </label>
            <label class="text-xs font-bold md:col-span-2">رسالة تظهر عند الاقتراب من الفرع
                <input name="relevant_text" value="{{ old('relevant_text', 'أهلاً بك! أنت قريب من فرعنا، تفضل واكسب مكافآتك.') }}" required maxlength="255" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </label>
            <p class="md:col-span-2 xl:col-span-3 text-xs text-slate-500">استخدمي إحداثيات موقع الفرع نفسه من خرائط Google، وليس موقع جهازك. يحتاج إشعار القرب إلى موافقة العميل على الموقع والإشعارات، ويعمل حسب دعم جهازه ومحفظته.</p>
            <button type="submit" class="md:col-span-2 xl:col-span-3 py-3 rounded-xl bg-indigo-600 text-white font-bold">إنشاء حساب المتجر وبرنامج الولاء</button>
        </form>
    </details>

    <div class="rounded-2xl bg-white border border-slate-200 p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h2 class="font-extrabold text-base">آخر العملاء المسجلين</h2>
            <span class="text-xs text-slate-500">{{ number_format($totalCustomers) }} عميل إجمالياً</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-right">
                <thead class="bg-slate-50 text-slate-500">
                    <tr>
                        <th class="p-3">اسم العميل</th>
                        <th class="p-3">رقم العميل</th>
                        <th class="p-3">المحل</th>
                        <th class="p-3">الزيارات</th>
                        <th class="p-3">تاريخ التسجيل</th>
                        <th class="p-3">عرض تجريبي</th>
                        <th class="p-3">كارت QR</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($recentCustomers as $customer)
                        @php $pass = $customer->passes->first(); @endphp
                        <tr>
                            <td class="p-3 font-bold">{{ $customer->name }}</td>
                            <td class="p-3 font-mono" dir="ltr">{{ $customer->phone }}</td>
                            <td class="p-3">{{ $customer->merchant?->name ?? '—' }}</td>
                            <td class="p-3">{{ $customer->total_visits }}</td>
                            <td class="p-3">{{ $customer->created_at?->format('Y-m-d') }}</td>
                            <td class="p-3">
                                <form method="POST" action="{{ route('admin.customers.demo-visibility', $customer) }}" class="flex items-center gap-2">
                                    @csrf
                                    <label class="flex items-center gap-1.5">
                                        <input type="checkbox" name="show_in_demo" value="1" @checked($customer->show_in_demo)>
                                        <span>إظهار</span>
                                    </label>
                                    <button class="px-2 py-1 rounded-lg bg-slate-900 text-white text-[11px] font-bold">حفظ</button>
                                </form>
                            </td>
                            <td class="p-3">
                                @if($pass)
                                    <a href="{{ $pass->publicCardUrl() }}" target="_blank" rel="noopener noreferrer" class="text-indigo-600 font-bold hover:underline">فتح الكارت</a>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-8 text-center text-slate-400">لا يوجد عملاء مسجلون بعد.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid lg:grid-cols-12 gap-6">
        {{-- Merchants Table --}}
        <div class="lg:col-span-8 rounded-2xl bg-white border border-slate-200 p-5 space-y-4">
            <h2 class="font-extrabold text-base">المتاجر والمحلات المشتركة</h2>
            <p class="text-xs text-slate-500">الحسابات الجديدة تبدأ بتجربة مجانية؛ فعّلي الباقة المدفوعة من هنا بعد تأكيد التحويل.</p>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-right">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="p-3">المتجر</th>
                            <th class="p-3">النشاط</th>
                            <th class="p-3">العملاء / الفروع</th>
                            <th class="p-3">الباقة والاشتراك</th>
                            <th class="p-3">تواريخ الاشتراك</th>
                            <th class="p-3">روابط</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($merchants as $m)
                            <tr>
                                <td class="p-3">
                                    <div class="font-extrabold">{{ $m->name }}</div>
                                    <div class="text-[11px] text-slate-400 font-mono">{{ $m->slug }}</div>
                                </td>
                                <td class="p-3">{{ $m->categoryLabel() }}</td>
                                <td class="p-3">{{ $m->customers_count }} عميل • {{ $m->branches_count }} فرع</td>
                                <td class="p-3">
                                    <form method="POST" action="{{ route('admin.merchants.update', $m) }}" class="flex flex-wrap items-center gap-1.5">
                                        @csrf @method('PUT')
                                        <select name="plan_id" class="rounded-lg border border-slate-300 px-2 py-1 text-[11px]">
                                            @foreach($plans as $p)
                                                <option value="{{ $p->id }}" @selected($m->plan_id === $p->id)>{{ $p->name }}</option>
                                            @endforeach
                                        </select>
                                        <select name="subscription_status" class="rounded-lg border border-slate-300 px-2 py-1 text-[11px]">
                                            <option value="active" @selected($m->subscription_status === 'active')>نشط</option>
                                            <option value="trial" @selected($m->subscription_status === 'trial')>تجريبي</option>
                                            <option value="suspended" @selected($m->subscription_status === 'suspended')>موقوف</option>
                                        </select>
                                        <input type="date" name="trial_ends_at" value="{{ $m->trial_ends_at?->format('Y-m-d') }}" class="rounded-lg border border-slate-300 px-2 py-1 text-[11px]" title="نهاية التجربة">
                                        <input type="date" name="subscription_renews_at" value="{{ $m->subscription_renews_at?->format('Y-m-d') }}" class="rounded-lg border border-slate-300 px-2 py-1 text-[11px]" title="موعد التجديد">
                                        <label class="flex items-center gap-1 text-[11px]">
                                            <input type="checkbox" name="is_active" value="1" @checked($m->is_active)> مفعّل
                                        </label>
                                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white text-[11px] font-bold">تفعيل / تحديث الباقة</button>
                                    </form>
                                </td>
                                <td class="p-3">
                                    <div>بدء التجربة/الاشتراك:</div>
                                    <div class="font-bold text-slate-700">{{ $m->subscription_started_at?->format('Y-m-d') ?? $m->created_at?->format('Y-m-d') }}</div>
                                    <div class="mt-1">تجديد الاشتراك:</div>
                                    <div class="font-bold {{ $m->subscription_renews_at && $m->subscription_renews_at->lte(now()->addDays(7)) ? 'text-rose-600' : 'text-slate-700' }}">
                                        {{ $m->subscription_renews_at?->format('Y-m-d') ?? 'غير محدد' }}
                                    </div>
                                </td>
                                <td class="p-3">
                                    <a href="{{ route('public.join', $m->slug) }}" target="_blank" class="text-indigo-600 font-bold hover:underline">QR</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Plans Manager --}}
        <div class="lg:col-span-4 rounded-2xl bg-white border border-slate-200 p-5 space-y-4">
            <h2 class="font-extrabold text-base">الباقات والخطط</h2>
            <div class="space-y-2.5">
                @foreach($plans as $plan)
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 text-xs flex items-center justify-between">
                        <div>
                            <div class="font-extrabold">{{ $plan->name }} ({{ number_format((float)$plan->price_monthly, 0) }} {{ $plan->currency }})</div>
                            <div class="text-slate-500">{{ $plan->max_branches }} فروع • {{ number_format($plan->max_customers) }} عميل</div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700 font-bold">{{ $plan->merchants_count }} تاجر</span>
                    </div>
                @endforeach
            </div>

            <form method="POST" action="{{ route('admin.plans.store') }}" class="pt-4 border-t border-slate-200 space-y-3">
                @csrf
                <h3 class="font-bold text-xs text-slate-700">إضافة باقة جديدة</h3>
                <input type="text" name="name" required placeholder="اسم الباقة" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                <div class="grid grid-cols-2 gap-2">
                    <input type="number" name="price_monthly" required placeholder="السعر الشهري" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    <input type="number" name="max_branches" required placeholder="أقصى فروع" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    <input type="number" name="max_customers" required placeholder="أقصى عملاء" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    <input type="number" name="max_monthly_pushes" required placeholder="أقصى إشعارات" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                </div>
                <button class="w-full py-2.5 rounded-xl bg-indigo-600 text-white text-xs font-bold">إضافة الباقة</button>
            </form>
        </div>
    </div>
</main>
@endsection
