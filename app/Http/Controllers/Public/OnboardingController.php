<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Merchant;
use App\Services\Loyalty\CustomerLimitReachedException;
use App\Services\Loyalty\LoyaltyEngineService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function __construct(private LoyaltyEngineService $loyaltyEngine) {}

    public function show(Request $request, Merchant $merchant): View
    {
        $merchant->enforceExpiredSubscription();
        abort_unless($merchant->is_active, 404);
        $program = $merchant->activeProgram()->firstOrFail();
        $branches = $merchant->branches()->where('is_active', true)->get();
        $referralCode = $request->query('ref');

        return view('public.join', [
            'merchant' => $merchant,
            'program' => $program,
            'branches' => $branches,
            'referralCode' => $referralCode,
        ]);
    }

    public function store(Request $request, Merchant $merchant): RedirectResponse
    {
        $merchant->enforceExpiredSubscription();
        abort_unless($merchant->is_active, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'min:8', 'max:30'],
            'email' => ['required', 'email', 'max:255'],
            'birthday' => ['nullable', 'date', 'before:today'],
            'referral_code' => ['nullable', 'string', 'max:24'],
        ], [
            'name.required' => 'يرجى إدخال الاسم.',
            'phone.required' => 'يرجى إدخال رقم الموبايل.',
            'birthday.before' => 'تاريخ الميلاد يجب أن يكون في الماضي.',
        ]);

        $existingCustomer = Customer::query()
            ->where('merchant_id', $merchant->id)
            ->whereIn('phone', $this->loyaltyEngine->phoneVariants($validated['phone']))
            ->first();

        if ($existingCustomer) {
            if (! $existingCustomer->email) {
                return back()->withInput()->withErrors([
                    'phone' => 'هذا الرقم مسجّل بالفعل بدون بريد إلكتروني. يرجى التواصل مع المتجر لتحديث بريدك واستعادة كارتك.',
                ]);
            }

            return redirect()->route('customer.login')
                ->with('status', 'هذا الرقم مسجّل بالفعل. سجّلي الدخول بالبريد المرتبط بحسابك لاستعادة كارتك.');
        }

        try {
            $pass = $this->loyaltyEngine->registerCustomerAndIssuePass(
                $merchant,
                $validated,
                $validated['referral_code'] ?? $request->query('ref')
            );
        } catch (CustomerLimitReachedException $exception) {
            return back()->withInput()->withErrors(['limit' => $exception->getMessage()]);
        }

        return redirect()->away($pass->publicCardUrl())
            ->with('just_registered', true);
    }
}
