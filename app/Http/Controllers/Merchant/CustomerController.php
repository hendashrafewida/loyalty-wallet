<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $merchant = $request->user()->merchant()->firstOrFail();
        $search = trim((string) $request->query('q', ''));

        $customers = Customer::with(['passes.program', 'passes.customer'])
            ->withCount('referrals')
            ->where('merchant_id', $merchant->id)
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhereHas('passes', fn ($p) => $p->where('serial_number', 'like', "%{$search}%"));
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

        return response()->streamDownload(function () use ($merchant): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['الاسم', 'الموبايل', 'البريد الإلكتروني', 'تاريخ الميلاد', 'الزيارات', 'إجمالي الإنفاق', 'كود الدعوة', 'منصة المحفظة']);

            foreach (Customer::with('passes')->where('merchant_id', $merchant->id)->orderBy('id')->cursor() as $c) {
                $pass = $c->passes->first();
                fputcsv($handle, [
                    $this->sanitizeCsvCell((string) $c->name),
                    $this->sanitizeCsvCell((string) $c->phone),
                    $this->sanitizeCsvCell((string) ($c->email ?? '')),
                    $c->birthday?->format('Y-m-d') ?? '',
                    $c->total_visits,
                    $c->total_spent,
                    $this->sanitizeCsvCell((string) $c->referral_code),
                    $pass?->wallet_platform ?? 'web',
                ]);
            }
            fclose($handle);
        }, "customers-{$merchant->slug}.csv");
    }

    private function sanitizeCsvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    public function updateEmail(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($customer->merchant_id === $request->user()->merchant_id, 404);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);
        $email = mb_strtolower(trim($validated['email']));
        $emailChanged = mb_strtolower((string) $customer->email) !== $email;

        $customer->update([
            'email' => $email,
            'email_verified_at' => $emailChanged ? null : $customer->email_verified_at,
        ]);

        return back()->with(
            'success',
            $emailChanged
                ? 'تم تحديث بريد العميل. سيحتاج إلى تأكيده برمز قبل استعادة كروته.'
                : 'لم يتغير البريد الإلكتروني، وما زال تأكيده صالحًا.'
        );
    }
}
