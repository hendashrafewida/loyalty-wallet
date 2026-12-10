@extends('layouts.merchant')

@section('title', "العملاء والولاء - {$merchant->name}")

@section('merchant_content')
<div class="flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-2xl font-black">قاعدة بيانات العملاء (CRM)</h1>
        <p class="text-sm text-slate-500">إدارة المشتركين، أرصدة الكروت، الزيارات، والإحالات</p>
    </div>
    <a href="{{ route('merchant.customers.export') }}" class="px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold">
        تصدير CSV 📥
    </a>
</div>

<div class="rounded-2xl bg-white border border-slate-200 p-5 space-y-4">
    <form method="GET" class="flex gap-2">
        <input type="text" name="q" value="{{ $search }}" placeholder="ابحث بالاسم أو رقم الموبايل..."
               class="flex-1 rounded-xl border border-slate-300 px-4 py-2.5 text-sm">
        <button class="px-5 py-2.5 rounded-xl bg-indigo-600 text-white text-xs font-bold">بحث</button>
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-xs text-right">
            <thead class="bg-slate-50 text-slate-500">
                <tr>
                    <th class="p-3">العميل</th>
                    <th class="p-3">الموبايل</th>
                    <th class="p-3">عيد الميلاد</th>
                    <th class="p-3">الرصيد الحالي</th>
                    <th class="p-3">الزيارات</th>
                    <th class="p-3">المحفظة</th>
                    <th class="p-3">الإحالات</th>
                    <th class="p-3">الكارت</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($customers as $customer)
                    @php $pass = $customer->passes->first(); @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="p-3 font-bold">{{ $customer->name }}</td>
                        <td class="p-3 font-mono" dir="ltr">{{ $customer->phone }}</td>
                        <td class="p-3">{{ $customer->birthday?->format('Y-m-d') ?? '—' }}</td>
                        <td class="p-3 font-bold text-indigo-700">{{ $pass?->balanceLabel() ?? '—' }}</td>
                        <td class="p-3">{{ $customer->total_visits }}</td>
                        <td class="p-3 uppercase font-mono">{{ $pass?->wallet_platform ?? 'web' }}</td>
                        <td class="p-3">{{ $customer->referrals_count }}</td>
                        <td class="p-3">
                            @if($pass)
                                <a href="{{ route('public.card.show', $pass->public_token) }}" target="_blank" class="text-indigo-600 font-bold hover:underline">عرض الكارت</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="p-8 text-center text-slate-400">لا يوجد عملاء مسجلون بعد.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $customers->links() }}</div>
</div>
@endsection
