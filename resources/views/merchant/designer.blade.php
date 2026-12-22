@extends('layouts.merchant')

@section('title', "مصمم الكارت التفاعلي - {$merchant->name}")

@section('merchant_content')
<div class="flex items-center justify-between">
    <div>
        <h1 class="text-2xl font-black">مصمم الكارت التفاعلي (Live Card Designer)</h1>
        <p class="text-sm text-slate-500">صمّم كارت الولاء وشاهد المعاينة الحية على iPhone و Android قبل النشر</p>
    </div>
</div>

<div class="grid lg:grid-cols-12 gap-6"
     x-data="{
        platform: 'apple',
        type: @js(old('type', $program->type)),
        name: @js(old('name', $program->name)),
        stampsRequired: {{ (int) old('stamps_required', $program->stamps_required) }},
        stampIcon: @js(old('stamp_icon', $program->stamp_icon)),
        rewardTitle: @js(old('reward_title', $program->reward_title)),
        bgColor: @js(old('bg_color', $program->bg_color ?: '#1E1B4B')),
        fgColor: @js(old('fg_color', $program->fg_color ?: '#FFFFFF')),
        labelColor: @js(old('label_color', $program->label_color ?: '#C7D2FE')),
        promoHeadline: @js(old('promo_headline', $program->promo_headline)),
        tiers: @js(old('tiers', $program->defaultTiers())),
        emoji() {
            const map = { coffee: '☕', burger: '🍔', pizza: '🍕', scissors: '✂️', star: '⭐', gift: '🎁' };
            return map[this.stampIcon] || '✨';
        }
     }">

    {{-- Form --}}
    <form method="POST" action="{{ route('merchant.designer.update') }}" enctype="multipart/form-data"
          class="lg:col-span-7 rounded-2xl bg-white border border-slate-200 p-6 space-y-5">
        @csrf

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">اسم برنامج الولاء</label>
                <input type="text" name="name" x-model="name" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">نوع النظام</label>
                <select name="type" x-model="type" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                    <option value="stamps">كارت أختام (Stamps)</option>
                    <option value="points">كارت نقاط (Points)</option>
                    <option value="cashback">كاش باك (Cashback)</option>
                    <option value="membership">عضوية ومستويات (VIP Tiers)</option>
                </select>
            </div>
        </div>

        <div class="grid sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">المكافأة الأساسية</label>
                <input type="text" name="reward_title" x-model="rewardTitle" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">عدد الأختام المطلوبة</label>
                <select name="stamps_required" x-model="stampsRequired" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                    <option value="5">5 أختام</option>
                    <option value="6">6 أختام</option>
                    <option value="10">10 أختام</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">أيقونة الختم</label>
                <div class="flex items-center gap-2">
                    <select name="stamp_icon" x-model="stampIcon" class="min-w-0 flex-1 rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
                        <option value="coffee">كوب قهوة</option>
                        <option value="burger">برجر</option>
                        <option value="pizza">بيتزا</option>
                        <option value="scissors">صالون</option>
                        <option value="star">نجمة</option>
                        <option value="gift">هدية</option>
                    </select>
                    <x-stamp-seal class="h-10 w-10">
                        <span class="text-sm" x-text="emoji()"></span>
                    </x-stamp-seal>
                </div>
            </div>
        </div>

        <div class="grid sm:grid-cols-3 gap-4 pt-2 border-t border-slate-100">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">وحدة العملة للنقاط</label>
                <input type="number" step="0.5" name="currency_unit" value="{{ old('currency_unit', $program->currency_unit) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">نقاط لكل وحدة</label>
                <input type="number" name="points_per_unit" value="{{ old('points_per_unit', $program->points_per_unit) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">نقاط استبدال المكافأة</label>
                <input type="number" name="reward_points_cost" value="{{ old('reward_points_cost', $program->reward_points_cost) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>

        <div class="grid sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">نسبة الكاش باك (%)</label>
                <input type="number" step="0.5" name="cashback_percent" value="{{ old('cashback_percent', $program->cashback_percent) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">أقل مبلغ لاستبدال الكاش باك</label>
                <input type="number" step="1" name="min_redeem_amount" value="{{ old('min_redeem_amount', $program->min_redeem_amount) }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">انتهاء النقاط (أيام - اختياري)</label>
                <input type="number" name="points_expiry_days" value="{{ old('points_expiry_days', $program->points_expiry_days) }}" placeholder="مثال: 90" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>

        {{-- Membership Tiers --}}
        <div x-show="type === 'membership'" x-cloak class="rounded-xl border border-indigo-200 bg-indigo-50/50 p-4 space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-extrabold text-indigo-900">مستويات العضوية (VIP Tiers)</span>
                <button type="button" @click="tiers.push({ name: 'مستوى جديد', min_points: 2000, perk: '' })" class="rounded-lg bg-indigo-600 px-2.5 py-1 text-[11px] font-bold text-white">
                    + إضافة مستوى
                </button>
            </div>
            <div class="space-y-2">
                <template x-for="(tier, idx) in tiers" :key="idx">
                    <div class="grid sm:grid-cols-12 gap-2 items-center">
                        <input type="text" :name="`tiers[${idx}][name]`" x-model="tier.name" placeholder="اسم المستوى" class="sm:col-span-4 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                        <input type="number" min="0" :name="`tiers[${idx}][min_points]`" x-model.number="tier.min_points" placeholder="أقل نقاط" class="sm:col-span-3 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs" dir="ltr">
                        <input type="text" :name="`tiers[${idx}][perk]`" x-model="tier.perk" placeholder="الميزة" class="sm:col-span-4 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                        <button type="button" x-show="tiers.length > 1" @click="tiers.splice(idx, 1)" class="sm:col-span-1 text-xs font-bold text-rose-600">✕</button>
                    </div>
                </template>
            </div>
        </div>

        {{-- Colors & Uploads --}}
        <div class="grid grid-cols-3 gap-4 pt-2 border-t border-slate-100">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">لون الخلفية</label>
                <input type="color" name="bg_color" x-model="bgColor" class="w-full h-10 rounded-lg border border-slate-300 cursor-pointer">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">لون النص</label>
                <input type="color" name="fg_color" x-model="fgColor" class="w-full h-10 rounded-lg border border-slate-300 cursor-pointer">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">لون العناوين</label>
                <input type="color" name="label_color" x-model="labelColor" class="w-full h-10 rounded-lg border border-slate-300 cursor-pointer">
            </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">لوجو المحل (Logo)</label>
                <input type="file" name="logo" accept="image/*" class="w-full text-xs">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">صورة الغلاف (Strip Image)</label>
                <input type="file" name="strip_image" accept="image/*" class="w-full text-xs">
            </div>
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">الرسالة الترحيبية على الكارت</label>
            <input type="text" name="promo_headline" x-model="promoHeadline" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm">
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-600 mb-1">الشروط والأحكام (تظهر في خلف الكارت)</label>
            <textarea name="terms_text" rows="2" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">{{ old('terms_text', $program->terms_text) }}</textarea>
        </div>

        {{-- Referral & Google Review --}}
        <div class="rounded-xl bg-slate-50 p-4 space-y-3 border border-slate-200">
            <div class="flex items-center justify-between">
                <label class="flex items-center gap-2 text-xs font-bold">
                    <input type="checkbox" name="referral_enabled" value="1" @checked(old('referral_enabled', $program->referral_enabled)) class="rounded">
                    <span>تفعيل نظام ترشيح الأصدقاء (Referral Loop)</span>
                </label>
                <label class="flex items-center gap-2 text-xs font-bold">
                    <input type="checkbox" name="show_google_review" value="1" @checked(old('show_google_review', $program->show_google_review)) class="rounded">
                    <span>إظهار رابط تقييم Google Maps</span>
                </label>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 mb-1">مكافأة الداعي</label>
                    <input type="number" name="referral_referrer_bonus" value="{{ old('referral_referrer_bonus', $program->referral_referrer_bonus) }}" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 mb-1">مكافأة الصديق الجديد</label>
                    <input type="number" name="referral_friend_bonus" value="{{ old('referral_friend_bonus', $program->referral_friend_bonus) }}" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                </div>
            </div>
        </div>

        <button type="submit" class="w-full py-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-extrabold text-sm">
            حفظ وتحديث جميع الكروت 💾
        </button>
    </form>

    {{-- Live iPhone / Android Preview --}}
    <div class="lg:col-span-5 space-y-4">
        <div class="flex items-center justify-center gap-2 bg-white p-1.5 rounded-2xl border border-slate-200">
            <button type="button" @click="platform = 'apple'" :class="platform === 'apple' ? 'bg-slate-900 text-white' : 'text-slate-600'" class="flex-1 py-2 rounded-xl text-xs font-bold transition">
                 Apple Wallet (iOS)
            </button>
            <button type="button" @click="platform = 'google'" :class="platform === 'google' ? 'bg-indigo-600 text-white' : 'text-slate-600'" class="flex-1 py-2 rounded-xl text-xs font-bold transition">
                G Google Wallet (Android)
            </button>
        </div>

        <div class="mx-auto max-w-[340px] rounded-[42px] bg-slate-950 p-3.5 shadow-2xl border-4 border-slate-800">
            <div class="w-24 h-5 bg-black rounded-full mx-auto mb-3"></div>
            <div class="p-5 transition-all space-y-4"
                 :class="platform === 'apple' ? 'rounded-2xl' : 'rounded-3xl'"
                 :style="`background: ${bgColor}; color: ${fgColor};`">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        @if($merchant->logo_path)
                            <img src="{{ asset('storage/' . $merchant->logo_path) }}" alt="{{ $merchant->name }}" class="w-9 h-9 rounded-xl object-cover bg-white p-1">
                        @else
                            <div class="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center font-black">{{ mb_substr($merchant->name, 0, 1) }}</div>
                        @endif
                        <div>
                            <div class="font-extrabold text-sm">{{ $merchant->name }}</div>
                            <div class="text-[10px] opacity-75" x-text="name"></div>
                        </div>
                    </div>
                    <div class="text-left">
                        <div class="text-[10px]" :style="`color: ${labelColor}`">المكافآت</div>
                        <div class="font-black text-sm">1 🎁</div>
                    </div>
                </div>

                <div class="rounded-2xl bg-black/25 p-3.5">
                    <template x-if="type === 'stamps'">
                        <div>
                            <div class="text-[11px] mb-2" :style="`color: ${labelColor}`" x-text="`الأختام (3 / ${stampsRequired})`"></div>
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="i in Number(stampsRequired)" :key="i">
                                    <x-stamp-seal dynamic class="w-7 h-7"
                                                  x-bind:class="i <= 3 ? 'border border-amber-100/70 bg-linear-to-br from-amber-200 via-amber-400 to-yellow-500 text-amber-950 shadow-md shadow-black/15' : 'border border-white/15 bg-white/10 text-white/40'">
                                        <span class="text-[11px]" x-text="i <= 3 ? emoji() : '○'"></span>
                                    </x-stamp-seal>
                                </template>
                            </div>
                        </div>
                    </template>
                    <template x-if="type === 'points'">
                        <div>
                            <div class="text-[11px]" :style="`color: ${labelColor}`">رصيد النقاط</div>
                            <div class="text-2xl font-black">240 نقطة</div>
                        </div>
                    </template>
                    <template x-if="type === 'cashback'">
                        <div>
                            <div class="text-[11px]" :style="`color: ${labelColor}`">رصيد الكاش باك</div>
                            <div class="text-2xl font-black">45.00 ج.م</div>
                        </div>
                    </template>
                    <template x-if="type === 'membership'">
                        <div>
                            <div class="text-[11px]" :style="`color: ${labelColor}`">مستوى العضوية</div>
                            <div class="text-xl font-black">ذهبي (1,620 نقطة)</div>
                        </div>
                    </template>
                </div>

                <div class="grid grid-cols-2 gap-2 text-xs">
                    <div>
                        <div class="text-[10px]" :style="`color: ${labelColor}`">العميل</div>
                        <div class="font-bold">سارة أحمد</div>
                    </div>
                    <div>
                        <div class="text-[10px]" :style="`color: ${labelColor}`">المكافأة</div>
                        <div class="font-bold truncate" x-text="rewardTitle"></div>
                    </div>
                </div>

                <div class="text-[11px] rounded-xl bg-white/10 px-3 py-2" x-show="promoHeadline" x-text="`🔔 ${promoHeadline}`"></div>

                <div class="bg-white rounded-xl p-3 text-center text-slate-900">
                    <div class="w-24 h-24 mx-auto bg-slate-100 rounded-lg flex items-center justify-center text-xs font-mono text-slate-500">[QR CODE]</div>
                    <div class="text-[10px] font-mono mt-1 text-slate-500">WP-DEMO-2026</div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
