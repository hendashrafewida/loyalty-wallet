@extends('layouts.merchant')

@section('title', "الأتمتة والإشعارات - {$merchant->name}")

@section('merchant_content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-black">محرك الأتمتة وإشعارات المحفظة</h1>
        <p class="text-sm text-slate-500">أرسل إشعارات أسبوعية مجدولة، تهنئة وهدايا عيد الميلاد، حملات استرجاع الغائبين، وتذكير المكافآت عبر Apple APNs و Google Wallet</p>
    </div>

    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
        <div class="font-bold">مكافأة عيد الميلاد تُرسل تلقائياً مرة واحدة سنوياً لكل عميل.</div>
        <p class="mt-1">الأختام والنقاط والكاش باك تضاف لرصيد العميل مباشرة. الهدية والخصم يظهران في الإشعار، ويتولى الكاشير تطبيقهما عند الشراء.</p>
    </div>

    <div class="grid lg:grid-cols-12 gap-6">
        {{-- Instant Broadcast --}}
        <form method="POST" action="{{ route('merchant.broadcast') }}" class="lg:col-span-5 rounded-2xl bg-slate-900 text-white p-6 space-y-4">
            @csrf
            <div class="flex items-center justify-between">
                <h2 class="font-extrabold text-base">📢 إرسال إشعار فوري لجميع العملاء</h2>
                <span class="text-[11px] px-2.5 py-0.5 rounded-full bg-indigo-500/20 text-indigo-300">Apple + Google + Web</span>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1">عنوان الإشعار</label>
                <input type="text" name="title" value="{{ $merchant->name }}" required class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 mb-1">نص العرض / الرسالة</label>
                <textarea name="message" rows="3" required placeholder="مثال: عرض الويك إند! خصم 20% أو ختم إضافي اليوم فقط حتى الساعة 11 مساءً 🔥"
                          class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm"></textarea>
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 font-bold text-sm">
                إرسال الإشعار الآن لجميع الكروت 🚀
            </button>
        </form>

        {{-- Create Automation Rule --}}
        <form method="POST" action="{{ route('merchant.automations.store') }}"
              x-data="{ triggerType: @js(old('trigger_type', $birthdayAutomation ? 'birthday' : 'weekly_schedule')) }"
              class="lg:col-span-7 rounded-2xl bg-white border border-slate-200 p-6 space-y-4">
            @csrf
            <h2 class="font-extrabold text-base">⚙️ {{ $birthdayAutomation ? 'إعدادات الأتمتة ومكافأة عيد الميلاد' : 'إضافة قاعدة أتمتة ذكية جديدة' }}</h2>
            @if($birthdayAutomation)
                <p class="text-xs text-indigo-700 bg-indigo-50 rounded-xl p-3">توجد قاعدة عيد ميلاد بالفعل؛ عند اختيار «إشعار وهدية عيد الميلاد» سيتم تحديثها، بينما باقي الأنواع تنشئ قاعدة جديدة.</p>
            @endif

            <div class="grid sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">اسم القاعدة</label>
                    <input type="text" name="name" value="{{ old('name', $birthdayAutomation?->name) }}" required placeholder="تهنئة عيد الميلاد" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">نوع التشغيل</label>
                    <select name="trigger_type" x-model="triggerType" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
                        <option value="weekly_schedule">إشعار أسبوعي مجدول</option>
                        <option value="birthday">إشعار وهدية عيد الميلاد 🎂</option>
                        <option value="win_back">استرجاع الغائبين (Win-Back)</option>
                        <option value="near_reward">تذكير بالاقتراب من المكافأة</option>
                        <option value="points_expiring">تنبيه قبل انتهاء النقاط</option>
                    </select>
                </div>
            </div>

            <div class="grid sm:grid-cols-3 gap-3">
                <div x-show="triggerType === 'weekly_schedule'" x-cloak>
                    <label class="block text-xs font-bold text-slate-600 mb-1">اليوم (للأسبوعي)</label>
                    <select name="day_of_week" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        <option value="4" {{ (string) old('day_of_week', $birthdayAutomation?->day_of_week ?? 4) === '4' ? 'selected' : '' }}>الخميس</option>
                        <option value="5" {{ (string) old('day_of_week', $birthdayAutomation?->day_of_week ?? 4) === '5' ? 'selected' : '' }}>الجمعة</option>
                        <option value="6" {{ (string) old('day_of_week', $birthdayAutomation?->day_of_week ?? 4) === '6' ? 'selected' : '' }}>السبت</option>
                        <option value="0" {{ (string) old('day_of_week', $birthdayAutomation?->day_of_week ?? 4) === '0' ? 'selected' : '' }}>الأحد</option>
                        <option value="1" {{ (string) old('day_of_week', $birthdayAutomation?->day_of_week ?? 4) === '1' ? 'selected' : '' }}>الاثنين</option>
                        <option value="2" {{ (string) old('day_of_week', $birthdayAutomation?->day_of_week ?? 4) === '2' ? 'selected' : '' }}>الثلاثاء</option>
                        <option value="3" {{ (string) old('day_of_week', $birthdayAutomation?->day_of_week ?? 4) === '3' ? 'selected' : '' }}>الأربعاء</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">ساعة الإرسال (0-23)</label>
                    <input type="number" name="send_hour" value="{{ old('send_hour', $birthdayAutomation?->send_hour ?? 16) }}" min="0" max="23" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">الإزاحة (أيام)</label>
                    <input type="number" name="days_offset" value="{{ old('days_offset', $birthdayAutomation?->days_offset ?? 0) }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" title="0 ليوم الميلاد، -3 قبلها بـ 3 أيام، 30 لغياب 30 يوماً">
                </div>
            </div>

            <div x-show="triggerType === 'birthday'" x-cloak class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                <h3 class="text-sm font-extrabold">اختيار مكافأة عيد الميلاد</h3>
                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">نوع المكافأة</label>
                        <select name="birthday_reward_type" :disabled="triggerType !== 'birthday'" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
                            @php($selectedBirthdayReward = old('birthday_reward_type', $birthdayAutomation?->birthday_reward_type ?? 'gift'))
                            <option value="gift" {{ $selectedBirthdayReward === 'gift' ? 'selected' : '' }}>هدية</option>
                            <option value="percentage_discount" {{ $selectedBirthdayReward === 'percentage_discount' ? 'selected' : '' }}>خصم بالنسبة المئوية</option>
                            <option value="fixed_discount" {{ $selectedBirthdayReward === 'fixed_discount' ? 'selected' : '' }}>خصم بمبلغ ثابت</option>
                            <option value="stamps" {{ $selectedBirthdayReward === 'stamps' ? 'selected' : '' }}>أختام إضافية</option>
                            <option value="points" {{ $selectedBirthdayReward === 'points' ? 'selected' : '' }}>نقاط إضافية</option>
                            <option value="cashback" {{ $selectedBirthdayReward === 'cashback' ? 'selected' : '' }}>كاش باك</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">القيمة (لا تلزم مع الهدية)</label>
                        <input type="number" name="birthday_reward_value" :disabled="triggerType !== 'birthday'" value="{{ old('birthday_reward_value', $birthdayAutomation?->birthday_reward_value) }}" min="0.01" max="5000" step="0.01" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" placeholder="مثال: 10">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">اسم الهدية أو تفاصيل المكافأة (مثل: على منتجات مختارة)</label>
                    <input type="text" name="birthday_reward_details" :disabled="triggerType !== 'birthday'" value="{{ old('birthday_reward_details', $birthdayAutomation?->birthday_reward_details) }}" maxlength="255" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" placeholder="اكتبي اسم الهدية أو شروط العرض">
                </div>
            </div>

            <div x-show="triggerType !== 'birthday'" x-cloak class="grid sm:grid-cols-3 gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">أختام إضافية (اختياري)</label>
                    <input type="number" name="bonus_stamps" min="0" max="10" value="{{ old('bonus_stamps', 0) }}" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">نقاط إضافية (اختياري)</label>
                    <input type="number" name="bonus_points" min="0" max="5000" value="{{ old('bonus_points', 0) }}" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">كاش باك إضافي (اختياري)</label>
                    <input type="number" name="bonus_cashback" min="0" max="5000" step="0.5" value="{{ old('bonus_cashback', 0) }}" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">قالب الرسالة (المتغيرات: <code>{name}</code>, <code>{merchant}</code>, <code>{remaining}</code>, <code>{reward}</code>, <code>{birthday_reward}</code>)</label>
                <textarea name="message_template" rows="2" required placeholder="كل سنة وأنت طيب يا {name}! مكافأتك من {merchant}: {birthday_reward}."
                          class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">{{ old('message_template', $birthdayAutomation?->message_template) }}</textarea>
            </div>

            <button type="submit" class="px-6 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-sm">
                حفظ قاعدة الأتمتة
            </button>
        </form>
    </div>

    {{-- Active Rules --}}
    <div class="rounded-2xl bg-white border border-slate-200 p-6 space-y-4">
        <h2 class="font-extrabold text-base">القواعد المفعّلة ({{ $automations->count() }})</h2>
        <div class="grid md:grid-cols-2 gap-4">
            @foreach($automations as $rule)
                <div class="rounded-2xl border border-slate-200 p-4 space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-extrabold text-sm">{{ $rule->name }}</div>
                            <div class="text-xs text-indigo-600 font-bold">{{ $rule->triggerLabel() }} • الساعة {{ $rule->send_hour }}:00</div>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $rule->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
                            {{ $rule->is_active ? 'نشط' : 'متوقف' }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-600 bg-slate-50 rounded-xl p-3">{{ $rule->message_template }}</p>
                    @if($rule->trigger_type === 'birthday' && $rule->birthdayRewardLabel() !== '')
                        <p class="text-xs font-bold text-emerald-700">مكافأة عيد الميلاد: {{ $rule->birthdayRewardLabel() }}</p>
                    @endif
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs pt-1">
                        <span class="text-slate-400">آخر تشغيل: {{ $rule->last_run_at?->diffForHumans() ?? 'لم يشتغل بعد' }}</span>
                        <div class="flex gap-2">
                            <form method="POST" action="{{ route('merchant.automations.run', $rule) }}">
                                @csrf
                                <button class="px-3 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 hover:bg-indigo-100 font-bold">تشغيل الآن</button>
                            </form>
                            <form method="POST" action="{{ route('merchant.automations.toggle', $rule) }}">
                                @csrf
                                <button class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold">{{ $rule->is_active ? 'إيقاف' : 'تفعيل' }}</button>
                            </form>
                            <form method="POST" action="{{ route('merchant.automations.destroy', $rule) }}">
                                @csrf @method('DELETE')
                                <button class="px-3 py-1.5 rounded-lg text-rose-600 hover:bg-rose-50 font-bold">حذف</button>
                            </form>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Notification Logs --}}
    <div class="rounded-2xl bg-white border border-slate-200 p-6 space-y-3">
        <h2 class="font-extrabold text-base">سجل إرسال الإشعارات (Apple APNs / Google Wallet / Web)</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-right">
                <thead class="bg-slate-50 text-slate-500">
                    <tr>
                        <th class="p-3">القناة</th>
                        <th class="p-3">الرسالة</th>
                        <th class="p-3">الحالة</th>
                        <th class="p-3">الوقت</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($logs as $log)
                        <tr>
                            <td class="p-3 font-mono font-bold">{{ $log->channel }}</td>
                            <td class="p-3">{{ $log->message }}</td>
                            <td class="p-3">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $log->status === 'sent' ? 'bg-emerald-100 text-emerald-700' : ($log->status === 'sandbox' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600') }}">
                                    {{ $log->status }}
                                </span>
                            </td>
                            <td class="p-3 text-slate-400">{{ $log->sent_at?->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-6 text-center text-slate-400">لا توجد إشعارات مرسلة بعد.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
