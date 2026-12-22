@extends('layouts.app')

@section('title', "كارت {$merchant->name} - {$customer->name}")
@section('body_class', 'bg-slate-950 text-white min-h-screen py-6 px-4')

@push('head')
    <link rel="manifest" href="{{ route('public.card.manifest', $pass->public_token) }}">
    <meta name="theme-color" content="{{ $program->bg_color ?: '#1E1B4B' }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
@endpush

@section('content')
<div class="max-w-md mx-auto space-y-5" x-data="{ copied: false, showDebug: false }">
    @if(session('just_registered'))
        <div class="rounded-2xl bg-emerald-500/15 border border-emerald-400/30 p-4 text-sm text-emerald-200 flex items-center gap-3">
            <span class="text-2xl">🎉</span>
            <div>
                <div class="font-extrabold">تم إصدار كارتك بنجاح يا {{ $customer->name }}!</div>
                <div class="text-xs opacity-85">احفظ الكارت في محفظتك، أو فعّل تنبيه الموقع أدناه بموافقتك. تعمل تنبيهات المتصفح أثناء فتح الكارت.</div>
            </div>
        </div>
    @endif

    {{-- Digital Wallet Card (Apple/Google/Web PWA Live Card) --}}
    <div class="rounded-[28px] shadow-2xl overflow-hidden border border-white/15"
         style="background: {{ $program->bg_color ?: '#1E1B4B' }}; color: {{ $program->fg_color ?: '#FFFFFF' }}">
        <div class="p-6 space-y-5">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    @if($merchant->logo_path)
                        <img src="{{ asset('storage/' . $merchant->logo_path) }}" alt="{{ $merchant->name }}" class="w-11 h-11 rounded-xl object-cover bg-white/10 p-1">
                    @else
                        <div class="w-11 h-11 rounded-xl bg-white/15 flex items-center justify-center text-xl font-black">
                            {{ mb_substr($merchant->name, 0, 1) }}
                        </div>
                    @endif
                    <div>
                        <div class="font-extrabold text-lg leading-tight">{{ $merchant->name }}</div>
                        <div class="text-xs opacity-75">{{ $program->name }}</div>
                    </div>
                </div>
                <div class="text-left">
                    <div class="text-[11px] opacity-75">المكافآت الجاهزة</div>
                    <div class="text-xl font-black">{{ $pass->available_rewards }} 🎁</div>
                </div>
            </div>

            {{-- Balance & Visual Stamps --}}
            <div class="rounded-2xl bg-black/25 p-4 space-y-3">
                @if($program->type === 'stamps')
                    <div class="flex items-center justify-between text-xs">
                        <span class="opacity-80">أختامك الحالية</span>
                        <span class="font-extrabold">{{ $pass->stamps_balance }} / {{ $program->stamps_required }}</span>
                    </div>
                    <div class="grid {{ $program->stamps_required === 10 ? 'grid-cols-5' : 'grid-cols-6' }} gap-2">
                        @for($i = 1; $i <= $program->stamps_required; $i++)
                            <x-stamp-seal :filled="$i <= $pass->stamps_balance" class="w-full">
                                <span class="text-lg">{{ $i <= $pass->stamps_balance ? $program->stampEmoji() : '○' }}</span>
                            </x-stamp-seal>
                        @endfor
                    </div>
                @elseif($program->type === 'cashback')
                    <div class="text-xs opacity-80">رصيد الكاش باك المتاح</div>
                    <div class="text-3xl font-black">{{ number_format((float) $pass->cashback_balance, 2) }} <span class="text-sm font-bold">ج.م</span></div>
                @elseif($program->type === 'membership')
                    <div class="flex items-center justify-between">
                        <div>
                            <div class="text-xs opacity-80">مستوى العضوية</div>
                            <div class="text-2xl font-black">{{ $pass->tier_name }}</div>
                        </div>
                        <div class="text-left">
                            <div class="text-xs opacity-80">النقاط</div>
                            <div class="text-xl font-black">{{ $pass->points_balance }}</div>
                        </div>
                    </div>
                @else
                    <div class="flex items-center justify-between">
                        <div>
                            <div class="text-xs opacity-80">رصيد النقاط</div>
                            <div class="text-3xl font-black">{{ $pass->points_balance }}</div>
                        </div>
                        <div class="text-left text-xs opacity-85">
                            المكافأة عند {{ $program->reward_points_cost }} نقطة
                        </div>
                    </div>
                @endif
            </div>

            <div class="grid grid-cols-2 gap-3 text-xs">
                <div class="rounded-xl bg-white/10 p-3">
                    <div class="opacity-70">اسم العميل</div>
                    <div class="font-bold text-sm mt-0.5">{{ $customer->name }}</div>
                </div>
                <div class="rounded-xl bg-white/10 p-3">
                    <div class="opacity-70">المكافأة</div>
                    <div class="font-bold text-sm mt-0.5">{{ $program->reward_title }}</div>
                </div>
            </div>

            @if($pass->latest_message)
                <div class="rounded-xl bg-amber-400/20 border border-amber-300/30 p-3 text-xs">
                    <span class="font-bold">🔔 آخر رسالة:</span> {{ $pass->latest_message }}
                </div>
            @endif

            {{-- Cashier Scannable QR Code --}}
            <div class="bg-white rounded-2xl p-4 text-center text-slate-900">
                <div class="w-44 h-44 mx-auto [&>svg]:w-full [&>svg]:h-full">
                    {!! $qrSvg !!}
                </div>
                <div class="mt-2 font-mono text-xs font-bold tracking-widest text-slate-600">{{ $pass->serial_number }}</div>
                <div class="text-[11px] text-slate-500 mt-0.5">أظهر هذا الكود للكاشير عند كل زيارة</div>
            </div>
        </div>
    </div>

    {{-- Save to Apple Wallet / Google Wallet / Home Screen --}}
    <div class="rounded-3xl bg-slate-900 border border-slate-800 p-5 space-y-3">
        <h2 class="text-sm font-extrabold text-slate-200">أضف الكارت لمحفظة موبايلك (بدون تطبيق)</h2>

        @if(session('wallet_setup_error'))
            <p role="alert" class="rounded-xl border border-amber-400/30 bg-amber-400/10 p-3 text-xs leading-relaxed text-amber-200">
                {{ session('wallet_setup_error') }}
            </p>
        @endif

        <div class="grid grid-cols-1 gap-2.5">
            @if($merchant->hasAppleProductionCredentials())
                <a href="{{ route('public.card.apple', $pass->public_token) }}"
                   class="flex items-center justify-center gap-3 rounded-xl px-4 py-3.5 font-extrabold text-sm transition {{ $deviceHint === 'ios' ? 'bg-white text-slate-950 ring-2 ring-indigo-400' : 'bg-black text-white border border-slate-700 hover:bg-slate-800' }}">
                    <span class="text-lg"></span>
                    <span>Add to Apple Wallet</span>
                </a>
            @else
                <div class="rounded-xl border border-slate-700 bg-slate-950 p-3 text-xs leading-relaxed text-slate-300">
                    Apple Wallet هتبقي متاحة قريباً جداً.
                </div>
            @endif

            <a href="{{ session()->has('customer_email') ? route('customer.cards') : route('customer.login') }}"
               class="block rounded-xl border border-indigo-400/30 bg-indigo-500/10 px-4 py-3 text-center text-xs font-bold text-indigo-200 transition hover:bg-indigo-500/20">
                استعادة كل كروتك من رابط شخصي آمن عبر البريد الإلكتروني
            </a>

            @if($merchant->hasGoogleProductionCredentials())
                <a href="{{ route('public.card.google', $pass->public_token) }}"
                   class="flex items-center justify-center gap-3 rounded-xl px-4 py-3.5 font-extrabold text-sm transition {{ $deviceHint === 'android' ? 'bg-indigo-600 text-white ring-2 ring-emerald-400' : 'bg-slate-800 text-white hover:bg-slate-700' }}">
                    <span class="text-lg">G</span>
                    <span>Add to Google Wallet</span>
                </a>
            @else
                <div class="rounded-xl border border-slate-700 bg-slate-950 p-3 text-xs leading-relaxed text-slate-300">
                    Google Wallet غير مفعّلة بعد. يلزم Issuer ID وحساب خدمة Google Wallet صالح، مع تفعيل وضع Production.
                </div>
            @endif
        </div>

        <p class="text-[11px] text-slate-400 leading-relaxed">
            💡 لو هاتفك لا يدعم Google Wallet، يمكنك حفظ هذه الصفحة مباشرة على الشاشة الرئيسية (Add to Home Screen) وستعمل كـ <strong>Web Wallet Card</strong> بنفس الـ QR Code.
        </p>

        @if($merchant->wallet_mode === 'sandbox')
            <div class="pt-2 border-t border-slate-800">
                <button @click="showDebug = !showDebug" class="text-[11px] text-amber-400 hover:underline">
                    وضع التجربة (Sandbox): معاينة مواقع Apple فقط
                </button>
                <div x-show="showDebug" x-cloak class="mt-2 space-y-2 text-[10px] font-mono bg-slate-950 p-3 rounded-xl overflow-x-auto text-slate-300" dir="ltr">
                    <div class="text-emerald-400 font-bold">Apple Wallet locations ({{ count($applePayload['locations']) }}):</div>
                    <pre>{{ json_encode($applePayload['locations'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                </div>
            </div>
        @endif
    </div>

    @if($branches->contains(fn ($branch) => $branch->latitude !== null && $branch->longitude !== null))
        <section x-data="locationAlerts()" class="rounded-3xl bg-slate-900 border border-slate-800 p-5 space-y-3">
            <h2 class="text-sm font-extrabold">📍 تنبيه عند الاقتراب من الفرع</h2>
            <p class="text-xs text-slate-400">بموافقتك، نستخدم موقع جهازك أثناء فتح هذه الصفحة لإظهار تنبيه عند دخول نطاق الفرع. يمكنك إيقاف مشاركة الموقع في أي وقت من إعدادات المتصفح.</p>
            <div class="grid grid-cols-1 gap-2">
                <button type="button" @click="watching ? disable() : enable()"
                        class="w-full rounded-xl bg-indigo-600 hover:bg-indigo-500 px-4 py-3 text-sm font-extrabold">
                    <span x-text="watching ? 'إيقاف تنبيه الموقع' : 'السماح بتنبيه الموقع'"></span>
                </button>
                <button type="button" @click="testNotification()"
                        class="w-full rounded-xl border border-amber-400/30 bg-amber-400/10 text-amber-300 px-4 py-2.5 text-xs font-bold">
                    تجربة إشعار الآن 🔔
                </button>
            </div>
            <p role="status" aria-live="polite" x-text="status" class="text-xs text-slate-300"></p>
        </section>
    @endif

    {{-- Referral Loop & Google Review --}}
    <div class="grid grid-cols-1 gap-3">
        @if($program->referral_enabled)
            <div class="rounded-3xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-extrabold">🎁 ادعُ أصدقاءك واكسب مكافأة</h3>
                    <span class="text-xs px-2.5 py-0.5 rounded-full bg-indigo-500/20 text-indigo-300">
                        +{{ $program->referral_referrer_bonus }} لك و +{{ $program->referral_friend_bonus }} لصديقك
                    </span>
                </div>
                <div class="flex items-center gap-2">
                    <input type="text" readonly value="{{ $referralUrl }}" dir="ltr"
                           class="flex-1 rounded-xl bg-slate-950 border border-slate-800 px-3 py-2 text-xs text-slate-300">
                    <button type="button"
                            @click="navigator.clipboard.writeText('{{ $referralUrl }}'); copied = true; setTimeout(() => copied = false, 2000)"
                            class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-xs font-bold">
                        <span x-show="!copied">نسخ</span>
                        <span x-show="copied" x-cloak>تم!</span>
                    </button>
                </div>
                <a href="https://wa.me/?text={{ urlencode("سجل في كارت ولاء {$merchant->name} من الرابط ده واحصل على مكافأة ترحيبية 🎁: {$referralUrl}") }}"
                   target="_blank"
                   class="block text-center rounded-xl bg-emerald-600/20 border border-emerald-500/30 hover:bg-emerald-600/30 text-emerald-300 py-2.5 text-xs font-bold">
                    مشاركة الدعوة عبر واتساب 💬
                </a>
            </div>
        @endif

        @if($program->show_google_review && $merchant->google_review_url)
            <a href="{{ $merchant->google_review_url }}" target="_blank"
               class="rounded-2xl bg-amber-500/15 border border-amber-400/30 p-4 flex items-center justify-between hover:bg-amber-500/20 transition">
                <div>
                    <div class="font-extrabold text-sm text-amber-200">⭐ قيّم تجربتك على Google Maps</div>
                    <div class="text-xs text-amber-300/75">رأيك يهمنا ويساعدنا نقدم لك الأفضل دائماً</div>
                </div>
                <span class="text-amber-300 font-bold text-sm">تقييم ←</span>
            </a>
        @endif
    </div>

    {{-- Recent Notifications & Branches --}}
    @if($pass->notificationLogs->isNotEmpty())
        <div class="rounded-3xl bg-slate-900 border border-slate-800 p-5 space-y-3">
            <h3 class="text-sm font-extrabold">🔔 سجل الإشعارات والعروض</h3>
            <div class="space-y-2">
                @foreach($pass->notificationLogs->unique('message')->take(4) as $log)
                    <div class="rounded-xl bg-slate-950 border border-slate-800 p-3 text-xs">
                        <div class="font-bold text-slate-200">{{ $log->message }}</div>
                        <div class="text-[10px] text-slate-500 mt-1">{{ $log->sent_at?->diffForHumans() }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if($branches->isNotEmpty())
        <div class="rounded-3xl bg-slate-900 border border-slate-800 p-5 space-y-2.5">
            <h3 class="text-sm font-extrabold">📍 فروعنا وتنبيهات القرب الجغرافي</h3>
            @foreach($branches as $branch)
                <div class="rounded-xl bg-slate-950 border border-slate-800 p-3 flex items-center justify-between gap-2 text-xs">
                    <div>
                        <div class="font-bold text-white">{{ $branch->name }}</div>
                        <div class="text-slate-400 text-[11px]">{{ $branch->address }}</div>
                        <div class="text-indigo-300 text-[11px] mt-1">💬 "{{ $branch->relevant_text }}"</div>
                    </div>
                    <a href="https://maps.google.com/?q={{ $branch->latitude }},{{ $branch->longitude }}" target="_blank"
                       class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold shrink-0">
                        الخريطة
                    </a>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
function locationAlerts() {
    return {
        watching: false,
        status: '',
        watchId: null,
        registration: null,
        async testNotification() {
            if (!('Notification' in window) || !('serviceWorker' in navigator)) {
                this.status = 'متصفحك لا يدعم إشعارات Web. استخدم Chrome أو Safari بعد نشر الموقع على HTTPS.';
                return;
            }

            const permission = await Notification.requestPermission();
            if (permission !== 'granted') {
                this.status = 'يرجى السماح بالإشعارات من إعدادات المتصفح ثم إعادة المحاولة.';
                return;
            }

            try {
                this.registration = await navigator.serviceWorker.register('/sw.js');
                await this.registration.showNotification(@js($merchant->name), {
                    body: 'جرّبنا الإشعار بنجاح! سيوصلك تنبيه قرب المحل عند دخول نطاق الفرع.',
                    icon: '/favicon.ico',
                    badge: '/favicon.ico',
                    tag: 'walaapass-test-{{ $pass->serial_number }}',
                    data: { url: @js($pass->publicCardUrl()) }
                });
                this.status = 'تم إرسال إشعار التجربة إلى جهازك.';
            } catch (error) {
                this.status = 'تعذر عرض الإشعار. تأكد من السماح بالإشعارات وفتحه على HTTPS.';
            }
        },
        async enable() {
            if (!window.isSecureContext || !navigator.geolocation || !('Notification' in window) || !('serviceWorker' in navigator)) {
                this.status = 'تنبيهات الموقع تحتاج HTTPS أو localhost ومتصفحاً يدعم الموقع والإشعارات.';
                return;
            }

            const permission = await Notification.requestPermission();
            if (permission !== 'granted') {
                this.status = 'لم يتم السماح بالإشعارات. فعّلي إذن الموقع والإشعارات من إعدادات المتصفح ثم حاولي مجدداً.';
                return;
            }

            try {
                this.registration = await navigator.serviceWorker.register('/sw.js');
                const branches = {{ \Illuminate\Support\Js::from($branches->filter(fn ($branch) => $branch->latitude !== null && $branch->longitude !== null)->map(fn ($branch) => ['id' => $branch->id, 'name' => $branch->name, 'latitude' => $branch->latitude, 'longitude' => $branch->longitude, 'radius' => $branch->geofence_radius, 'message' => $branch->relevant_text])->values()->all()) }};
                const notifyNearbyBranches = async (position) => {
                    for (const branch of branches) {
                        const distance = this.distanceInMeters(position.coords.latitude, position.coords.longitude, branch.latitude, branch.longitude);
                        this.status = `الموقع الحالي يبعد ${Math.round(distance)} مترًا عن فرع ${branch.name}.`;
                        if (distance > branch.radius) {
                            continue;
                        }

                        const key = `walaapass-nearby-{{ $pass->serial_number }}-${branch.id}`;
                        const lastSentAt = Number(localStorage.getItem(key) || 0);
                        if (Date.now() - lastSentAt < 4 * 60 * 60 * 1000) {
                            continue;
                        }

                        await this.registration.showNotification(@js($merchant->name), {
                            body: branch.message,
                            icon: '/favicon.ico',
                            tag: key,
                            data: { url: @js($pass->publicCardUrl()) }
                        });
                        localStorage.setItem(key, String(Date.now()));
                    }
                };

                navigator.geolocation.getCurrentPosition(
                    (position) => {
                        notifyNearbyBranches(position).catch(() => {
                            this.status = 'تعذر عرض تنبيه الاقتراب. تحقق من إعدادات الإشعارات.';
                        });
                    },
                    (error) => {
                        this.status = error.code === error.PERMISSION_DENIED
                            ? 'تم رفض إذن الموقع. اسمح للموقع من إعدادات المتصفح وحاول مرة أخرى.'
                            : 'تعذر تحديد موقعك الحالي.';
                    },
                    { enableHighAccuracy: true, maximumAge: 30000, timeout: 15000 }
                );

                this.watchId = navigator.geolocation.watchPosition(
                    (position) => {
                        this.watching = true;
                        notifyNearbyBranches(position).catch(() => {
                            this.status = 'تعذر عرض التنبيه. تحققي من إعدادات الإشعارات في المتصفح.';
                        });
                    },
                    (error) => {
                        this.status = error.code === error.PERMISSION_DENIED
                            ? 'تم رفض إذن الموقع. اسمحي للموقع من إعدادات المتصفح.'
                            : 'تعذر تحديد موقعك. تحققي من تشغيل GPS وحاولي مرة أخرى.';
                    },
                    { enableHighAccuracy: true, maximumAge: 30000, timeout: 15000 }
                );
            } catch (error) {
                this.status = error instanceof Error
                    ? `تعذر تشغيل تنبيه الموقع: ${error.message}`
                    : 'تعذر تشغيل تنبيه الموقع. أعيدي تحميل الصفحة وحاولي مرة أخرى.';
            }
        },
        disable() {
            if (this.watchId !== null) {
                navigator.geolocation.clearWatch(this.watchId);
            }
            this.watchId = null;
            this.watching = false;
            this.status = 'تم إيقاف متابعة الموقع.';
        },
        distanceInMeters(lat1, lon1, lat2, lon2) {
            const radians = (degrees) => degrees * Math.PI / 180;
            const dLat = radians(lat2 - lat1);
            const dLon = radians(lon2 - lon1);
            const a = Math.sin(dLat / 2) ** 2
                + Math.cos(radians(lat1)) * Math.cos(radians(lat2)) * Math.sin(dLon / 2) ** 2;
            return 6371000 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
        }
    };
}
</script>
@endpush
