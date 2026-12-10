<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $merchant = $request->user()->merchant()->firstOrFail();
        $search = trim((string) $request->query('q', ''));

        $customers = Customer::with(['passes.program'])
            ->withCount('referrals')
            ->where('merchant_id', $merchant->id)
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('merchant.customers', compact('merchant', 'customers', 'search'));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $merchant = $request->user()->merchant()->firstOrFail();
        $customers = Customer::with('passes')->where('merchant_id', $merchant->id)->get();

        return response()->streamDownload(function () use ($customers) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['الاسم', 'الموبايل', 'تاريخ الميلاد', 'الزيارات', 'إجمالي الإنفاق', 'كود الدعوة', 'منصة المحفظة']);

            foreach ($customers as $c) {
                $pass = $c->passes->first();
                fputcsv($handle, [
                    $c->name,
                    $c->phone,
                    $c->birthday?->format('Y-m-d') ?? '',
                    $c->total_visits,
                    $c->total_spent,
                    $c->referral_code,
                    $pass?->wallet_platform ?? 'web',
                ]);
            }
            fclose($handle);
        }, "customers-{$merchant->slug}.csv");
    }
}
