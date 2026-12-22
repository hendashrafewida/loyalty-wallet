<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerPass;
use App\Services\CustomerEmailOtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerAccessController extends Controller
{
    public function login(Request $request): View|RedirectResponse
    {
        $email = $request->session()->get('customer_email');
        if (is_string($email) && Customer::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
            ->whereNotNull('email_verified_at')
            ->whereHas('passes')
            ->exists()) {
            return redirect()->route('customer.cards');
        }

        $request->session()->forget('customer_email');

        return view('customer.login');
    }

    public function sendCode(Request $request, CustomerEmailOtpService $otpService): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);
        $email = mb_strtolower(trim($validated['email']));
        $key = 'customer-email-login:'.hash('sha256', $email.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw ValidationException::withMessages([
                'email' => 'تم طلب رموز كثيرة لهذا البريد. حاولي مرة أخرى بعد 10 دقائق.',
            ]);
        }

        RateLimiter::hit($key, 600);
        $otpService->sendCode($email);
        $request->session()->put('pending_customer_email', $email);

        return redirect()->route('customer.verify')
            ->with('status', 'إذا كان البريد مرتبطًا بكارت ولاء، سيصلك رمز تحقق صالح لمدة 10 دقائق.');
    }

    public function verifyCode(Request $request, CustomerEmailOtpService $otpService): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'regex:/^\d{6}$/'],
        ]);
        $email = $request->session()->get('pending_customer_email');

        if (! is_string($email)) {
            return redirect()->route('customer.login');
        }

        $key = 'customer-email-verify:'.hash('sha256', $email.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'code' => 'تجاوزت عدد المحاولات المسموح بها. اطلبي رمزًا جديدًا.',
            ]);
        }

        if (! $otpService->verifyCode($email, $validated['code'])) {
            RateLimiter::hit($key, 600);

            return back()->withErrors([
                'code' => 'الرمز غير صحيح أو انتهت صلاحيته. تأكدي من الرمز أو اطلبي رمزًا جديدًا.',
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->forget('pending_customer_email');
        $request->session()->put('customer_email', $email);

        return redirect()->route('customer.cards');
    }

    public function cards(Request $request): View
    {
        $email = (string) $request->session()->get('customer_email');
        $customers = Customer::query()
            ->with(['passes.merchant', 'passes.program'])
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
            ->whereNotNull('email_verified_at')
            ->get();

        $passes = $customers->flatMap(fn (Customer $customer) => $customer->passes);
        $cardLinks = $passes->map(fn (CustomerPass $pass): array => [
            'pass' => $pass,
            'url' => $pass->publicCardUrl(),
        ]);

        return view('customer.cards', compact('cardLinks'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(['customer_email', 'pending_customer_email']);
        $request->session()->regenerateToken();

        return redirect()->route('customer.login');
    }
}
