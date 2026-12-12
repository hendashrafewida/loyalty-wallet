@extends('layouts.app')

@section('title', "تطبيق الكاشير - {$merchant->name}")
@section('body_class', 'bg-slate-950 text-white min-h-screen py-6 px-4')

@push('head')
    @if($staff)
        <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    @endif
@endpush

@section('content')
<div class="max-w-xl mx-auto space-y-5">
    {{-- Header --}}
    <div class="flex items-center justify-between rounded-2xl bg-slate-900 border border-slate-800 px-5 py-4">
        <div>
            <h1 class="font-extrabold text-lg">{{ $merchant->name }}</h1>
            <p class="text-xs text-slate-400">
                @if($staff)
                    الكاشير: <strong class="text-emerald-400">{{ $staff->name }}</strong>
                    @if($staff->branch) • {{ $staff->branch->name }} @endif
                @else
                    بوابة الكاشير السريعة
                @endif
            </p>
        </div>
        @if($staff)
            <form method="POST" action="{{ route('cashier.logout', $merchant->slug) }}">
                @csrf
                <button class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-rose-600/30 text-xs font-bold">قفل الشاشة 🔒</button>
            </form>
        @endif
    </div>

    @if(! $staff)
        {{-- PIN Login Screen --}}
        <div class="rounded-3xl bg-slate-900 border border-slate-800 p-7 space-y-5 text-center">
            <div class="text-4xl">🔐</div>
            <div>
                <h2 class="text-xl font-extrabold">أدخل رمز PIN للكاشير</h2>
                <p class="text-xs text-slate-400 mt-1">مطلوب للتحقق ومنع التلاعب بالأختام والنقاط (للتجربة: 1234)</p>
            </div>
            @if($errors->any())
                <div class="rounded-xl bg-rose-500/15 border border-rose-500/30 p-3 text-xs text-rose-200">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ route('cashier.pin', $merchant->slug) }}" class="space-y-4">
                @csrf
                @if($requiresStaffCredentials)
                    <input type="text" name="username" required autocomplete="username" maxlength="100" dir="ltr" placeholder="اسم المستخدم"
                           value="{{ old('username') }}"
                           class="w-full rounded-xl bg-slate-800 border border-slate-700 px-4 py-3 text-sm text-white">
                    <input type="password" name="password" required autocomplete="current-password" maxlength="100" dir="ltr" placeholder="كلمة المرور"
                           class="w-full rounded-xl bg-slate-800 border border-slate-700 px-4 py-3 text-sm text-white">
                @endif
                <input type="password" name="pin" required autofocus maxlength="10" dir="ltr" placeholder="••••"
                       class="w-full text-center tracking-[0.6em] text-2xl font-black rounded-2xl bg-slate-800 border border-slate-700 py-4 text-white">
                <button type="submit" class="w-full py-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 font-extrabold text-sm">
                    دخول لشاشة المسح
                </button>
            </form>
        </div>
    @else
        {{-- Cashier Scanner Console --}}
        <div x-data="cashierConsole()" class="space-y-5">
            {{-- Camera + Manual Search --}}
            <div class="rounded-3xl bg-slate-900 border border-slate-800 p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="font-extrabold text-sm">📷 مسح QR كارت العميل أو البحث برقم الموبايل</h2>
                    <button type="button" @click="toggleCamera()"
                            class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition"
                            :class="cameraOpen ? 'bg-rose-600 text-white' : 'bg-indigo-600 text-white'">
                        <span x-text="cameraOpen ? 'إيقاف الكاميرا' : 'فتح الكاميرا'"></span>
                    </button>
                </div>

                <div x-show="cameraOpen" x-cloak id="qr-reader" class="rounded-2xl overflow-hidden bg-black"></div>

                <form @submit.prevent="lookup()" class="flex gap-2">
                    <input type="text" x-model="query" dir="ltr" placeholder="رابط QR أو رقم الكارت أو موبايل العميل"
                           class="flex-1 rounded-xl bg-slate-800 border border-slate-700 px-4 py-3 text-sm text-white">
                    <button type="submit" class="px-5 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 font-bold text-sm">بحث</button>
                </form>

                <template x-if="feedback">
                    <div class="rounded-xl p-3 text-xs font-bold"
                         :class="feedbackOk ? 'bg-emerald-500/20 text-emerald-200 border border-emerald-500/30' : 'bg-rose-500/20 text-rose-200 border border-rose-500/30'"
                         x-text="feedback"></div>
                </template>
            </div>

            {{-- Found Pass Card --}}
            <template x-if="pass">
                <div class="rounded-3xl bg-slate-900 border border-indigo-500/40 p-6 space-y-5 shadow-2xl">
                    <div class="flex items-center justify-between">
                        <div>
                            <div class="text-xl font-black" x-text="pass.customer_name"></div>
                            <div class="text-xs text-slate-400 font-mono" dir="ltr" x-text="`${pass.customer_phone} • ${pass.serial_number}`"></div>
                        </div>
                        <div class="text-left">
                            <div class="text-[11px] text-slate-400">المكافآت المتاحة</div>
                            <div class="text-2xl font-black text-amber-400" x-text="`${pass.available_rewards} 🎁`"></div>
                        </div>
                    </div>

                    <div class="rounded-2xl bg-slate-950 border border-slate-800 p-4 flex items-center justify-between">
                        <div>
                            <div class="text-xs text-slate-400">الرصيد الحالي</div>
                            <div class="text-xl font-black text-emerald-400" x-text="pass.balance_label"></div>
                        </div>
                        <div class="text-xs text-slate-400">
                            الزيارات: <strong class="text-white" x-text="pass.total_visits"></strong>
                        </div>
                    </div>

                    @if($branches->isNotEmpty())
                        <div>
                            <label class="block text-xs font-bold text-slate-400 mb-1">الفرع</label>
                            @if($staff->branch_id)
                                <div class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm text-emerald-300">
                                    {{ $branches->first()?->name ?? 'الفرع الحالي' }}
                                </div>
                            @else
                            <select x-model="branchId" class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm">
                                @foreach($branches as $b)
                                    <option value="{{ $b->id }}">{{ $b->name }}</option>
                                @endforeach
                            </select>
                            @endif
                        </div>
                    @endif

                    <div class="grid sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-400 mb-1">قيمة الفاتورة (ج.م)</label>
                            <input type="number" step="0.5" min="0" x-model="purchaseAmount" dir="ltr"
                                   class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-400 mb-1">عدد الأختام (لبرامج الأختام)</label>
                            <input type="number" min="1" max="20" x-model="stampsCount" dir="ltr"
                                   class="w-full rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-sm">
                        </div>
                    </div>

                    <div class="grid sm:grid-cols-2 gap-3">
                        <button type="button" @click="earn()" :disabled="busy"
                                class="py-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 font-extrabold text-sm shadow-lg shadow-emerald-600/20 disabled:opacity-50">
                            ✅ تسجيل زيارة وإضافة رصيد
                        </button>
                        <button type="button" @click="redeem()" :disabled="busy"
                                class="py-3.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-extrabold text-sm disabled:opacity-50">
                            🎁 صرف المكافأة (<span x-text="pass.reward_title"></span>)
                        </button>
                    </div>
                </div>
            </template>

            {{-- Recent Transactions --}}
            <div class="rounded-3xl bg-slate-900 border border-slate-800 p-5 space-y-3">
                <h3 class="text-sm font-extrabold">آخر العمليات</h3>
                <div class="space-y-2 text-xs">
                    @forelse($recentTransactions as $tx)
                        <div class="flex items-center justify-between bg-slate-950 rounded-xl px-3.5 py-2.5 border border-slate-800">
                            <div>
                                <span class="font-bold">{{ $tx->pass?->customer?->name }}</span>
                                <span class="text-slate-400">— {{ $tx->typeLabel() }}</span>
                            </div>
                            <span class="text-slate-500">{{ $tx->created_at->diffForHumans() }}</span>
                        </div>
                    @empty
                        <p class="text-slate-500">لا توجد عمليات مسجلة بعد.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endif
</div>
@endsection

@if($staff)
@push('scripts')
<script>
function cashierConsole() {
    return {
        query: '',
        pass: null,
        branchId: '{{ $staff->branch_id ?? $branches->first()?->id ?? '' }}',
        purchaseAmount: 100,
        stampsCount: 1,
        busy: false,
        feedback: '',
        feedbackOk: true,
        cameraOpen: false,
        scanner: null,
        csrf: document.querySelector('meta[name="csrf-token"]').content,

        async toggleCamera() {
            if (this.cameraOpen) {
                if (this.scanner) await this.scanner.stop().catch(() => {});
                this.cameraOpen = false;
                return;
            }
            this.cameraOpen = true;
            this.$nextTick(() => {
                this.scanner = new Html5Qrcode("qr-reader");
                this.scanner.start(
                    { facingMode: "environment" },
                    { fps: 10, qrbox: 220 },
                    (decodedText) => {
                        this.query = decodedText;
                        this.toggleCamera();
                        this.lookup();
                    }
                ).catch(() => {
                    this.feedback = 'تعذر فتح الكاميرا. يمكنك البحث يدوياً برقم الموبايل أو السيريال.';
                    this.feedbackOk = false;
                    this.cameraOpen = false;
                });
            });
        },

        async lookup() {
            this.feedback = '';
            const res = await fetch('{{ route('cashier.lookup', $merchant->slug) }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrf, 'Accept': 'application/json' },
                body: JSON.stringify({ query: this.query })
            });
            const data = await res.json();
            if (!res.ok) {
                this.pass = null;
                this.feedback = data.message || 'حدث خطأ';
                this.feedbackOk = false;
                return;
            }
            this.pass = data.pass;
        },

        async earn() {
            if (!this.pass) return;
            this.busy = true;
            const res = await fetch('{{ route('cashier.earn', $merchant->slug) }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrf, 'Accept': 'application/json' },
                body: JSON.stringify({
                    serial_number: this.pass.serial_number,
                    purchase_amount: this.purchaseAmount,
                    stamps_count: this.stampsCount,
                    branch_id: this.branchId || null,
                })
            });
            const data = await res.json();
            this.busy = false;
            this.feedbackOk = res.ok;
            this.feedback = data.message + (data.referral_triggered ? ' (تم تفعيل مكافأة ترشيح الصديق 🎁)' : '');
            if (res.ok && data.pass) {
                Object.assign(this.pass, data.pass);
            }
        },

        async redeem() {
            if (!this.pass) return;
            this.busy = true;
            const res = await fetch('{{ route('cashier.redeem', $merchant->slug) }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrf, 'Accept': 'application/json' },
                body: JSON.stringify({
                    serial_number: this.pass.serial_number,
                    branch_id: this.branchId || null,
                })
            });
            const data = await res.json();
            this.busy = false;
            this.feedbackOk = res.ok;
            this.feedback = data.message;
            if (res.ok && data.pass) {
                Object.assign(this.pass, data.pass);
            }
        }
    };
}
</script>
@endpush
@endif
