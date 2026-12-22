<?php

namespace App\Http\Controllers;

use App\Models\Automation;
use App\Models\Branch;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'login:'.Str::lower($credentials['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'تجاوزت عدد محاولات الدخول المسموحة. حاول مرة أخرى بعد دقيقة.',
            ]);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);

            return back()->withErrors(['email' => 'بيانات الدخول غير صحيحة.'])->onlyInput('email');
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $user = $request->user();

        if ($user->isMerchant() && $user->merchant) {
            $user->merchant->enforceExpiredSubscription();
        }

        return redirect()->intended($user->isSuperAdmin() ? route('admin.dashboard') : route('merchant.dashboard'));
    }

    public function showMerchantLogin(Merchant $merchant): View
    {
        abort_unless($merchant->is_active, 404);
        $merchant->enforceExpiredSubscription();
        abort_unless($merchant->is_active, 404);

        return view('auth.login', [
            'merchant' => $merchant,
            'loginAction' => route('merchant.login.post', $merchant->slug),
        ]);
    }

    public function merchantLogin(Request $request, Merchant $merchant): RedirectResponse
    {
        abort_unless($merchant->is_active, 404);
        $merchant->enforceExpiredSubscription();
        abort_unless($merchant->is_active, 404);

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'merchant-login:'.$merchant->id.'|'.Str::lower($credentials['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'تجاوزت عدد محاولات الدخول المسموحة. حاول مرة أخرى بعد دقيقة.',
            ]);
        }

        $attempt = Auth::attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
            'merchant_id' => $merchant->id,
        ], $request->boolean('remember'));

        if (! $attempt) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'email' => 'بيانات الدخول غير صحيحة لهذا المكان.',
            ]);
        }

        $request->session()->regenerate();
        $user = $request->user();
        if (! $user->isMerchant() || $user->merchant_id !== $merchant->id) {
            Auth::logout();
            throw ValidationException::withMessages([
                'email' => 'هذا الحساب ليس مالكًا أو مديرًا لهذا المكان.',
            ]);
        }

        RateLimiter::clear($key);

        return redirect()->route('tenant.dashboard', $merchant->slug);
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'owner_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'merchant_name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'in:cafe,restaurant,retail,salon,other'],
            'phone' => ['required', 'string', 'max:30'],
            'program_type' => ['required', 'in:stamps,points,cashback,membership'],
        ]);

        $user = DB::transaction(function () use ($data) {
            $trialPlan = Plan::where('is_active', true)->orderBy('price_monthly')->firstOrFail();
            $reservedSlugs = ['admin', 'merchant', 'customer', 'login', 'register', 'logout', 'join', 'cashier', 'card', 'api', 'storage', 'up', 'wallet'];
            $baseSlug = Str::slug($data['merchant_name']) ?: 'shop';
            if (in_array($baseSlug, $reservedSlugs, true)) {
                $baseSlug .= '-shop';
            }
            $slug = $baseSlug;
            $counter = 1;
            while (in_array($slug, $reservedSlugs, true) || Merchant::where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-{$counter}";
                $counter++;
            }

            $merchant = Merchant::create([
                'plan_id' => $trialPlan->id,
                'name' => $data['merchant_name'],
                'slug' => $slug,
                'category' => $data['category'],
                'phone' => $data['phone'],
                'email' => $data['email'],
                'subscription_status' => 'trial',
                'trial_ends_at' => now()->addDays(14),
                'subscription_started_at' => now(),
                'subscription_renews_at' => now()->addDays(14),
                'wallet_mode' => 'sandbox',
                'is_active' => true,
            ]);

            Branch::create([
                'merchant_id' => $merchant->id,
                'name' => 'الفرع الرئيسي',
                'address' => 'العنوان الرئيسي',
                'phone' => $data['phone'],
                'latitude' => 30.0444000,
                'longitude' => 31.2357000,
                'geofence_radius' => 150,
                'relevant_text' => "أنت قريب من {$merchant->name}! اعرض كارتك واجمع مكافآتك 🎁",
                'is_active' => true,
            ]);

            LoyaltyProgram::create([
                'merchant_id' => $merchant->id,
                'name' => "برنامج ولاء {$merchant->name}",
                'type' => $data['program_type'],
                'stamps_required' => 6,
                'stamp_icon' => $data['category'] === 'restaurant' ? 'burger' : 'coffee',
                'reward_title' => $data['category'] === 'restaurant' ? 'وجبة / طلب مجاني' : 'مشروب مجاني',
                'promo_headline' => "أهلاً بك في عائلة {$merchant->name}!",
            ]);

            Automation::create([
                'merchant_id' => $merchant->id,
                'name' => 'هدية عيد الميلاد التلقائية',
                'trigger_type' => 'birthday',
                'days_offset' => 0,
                'send_hour' => 10,
                'message_template' => 'كل سنة وأنت طيب يا {name}! 🎉 أضفنا لك هدية خاصة من {merchant}.',
                'bonus_stamps' => 1,
                'bonus_points' => 25,
                'bonus_cashback' => 15,
            ]);

            return User::create([
                'name' => $data['owner_name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => 'merchant_owner',
                'merchant_id' => $merchant->id,
                'phone' => $data['phone'],
            ]);
        });

        return redirect()->route('merchant.login', $user->merchant->slug)
            ->withInput(['email' => $user->email])
            ->with('success', 'تم إنشاء حساب متجرك وبدأت تجربتك المجانية لمدة 14 يومًا. بعد الدخول، أضيفي حسابات الكاشير من لوحة الفريق.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
