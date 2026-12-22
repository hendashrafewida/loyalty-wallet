<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Automation;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerPass;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\NotificationLog;
use App\Models\PassTransaction;
use App\Models\Plan;
use App\Models\StaffMember;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(): View
    {
        $plans = Plan::withCount('merchants')->orderBy('price_monthly')->get();
        $merchants = Merchant::with(['plan', 'activeProgram'])
            ->withCount(['customers', 'branches', 'passes'])
            ->latest()
            ->get();

        $totalCustomers = Customer::count();
        $totalPasses = CustomerPass::count();
        $totalNotifications = NotificationLog::count();
        $mrr = $merchants->where('subscription_status', 'active')->where('is_active', true)->sum(fn ($m) => (float) ($m->plan?->price_monthly ?? 0));
        $trialMerchants = $merchants->where('subscription_status', 'trial')->count();
        $activeMerchants = $merchants->where('subscription_status', 'active')->count();
        $suspendedMerchants = $merchants->where('subscription_status', 'suspended')->count();
        $newMerchantsToday = Merchant::whereDate('created_at', today())->count();
        $newCustomersToday = Customer::whereDate('created_at', today())->count();
        $expiringMerchants = $merchants->filter(fn (Merchant $merchant) => in_array($merchant->subscription_status, ['trial', 'active'], true)
            && $merchant->subscription_renews_at
            && $merchant->subscription_renews_at->isFuture()
            && $merchant->subscription_renews_at->lte(now()->addDays(7))
        )->count();
        $totalVisits = PassTransaction::count();
        $recentCustomers = Customer::with(['merchant', 'passes.program', 'passes.customer'])
            ->latest()
            ->take(20)
            ->get();

        return view('admin.dashboard', compact(
            'plans',
            'merchants',
            'totalCustomers',
            'totalPasses',
            'totalNotifications',
            'mrr',
            'trialMerchants',
            'activeMerchants',
            'suspendedMerchants',
            'newMerchantsToday',
            'newCustomersToday',
            'expiringMerchants',
            'totalVisits',
            'recentCustomers'
        ));
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'max_branches' => ['required', 'integer', 'min:1'],
            'max_customers' => ['required', 'integer', 'min:10'],
            'max_monthly_pushes' => ['required', 'integer', 'min:100'],
        ]);

        $planSlugBase = Str::slug($data['name']) ?: 'plan';
        Plan::create([
            'name' => $data['name'],
            'slug' => $planSlugBase.'-'.Str::lower(Str::random(4)),
            'price_monthly' => $data['price_monthly'],
            'currency' => 'EGP',
            'max_branches' => $data['max_branches'],
            'max_customers' => $data['max_customers'],
            'max_monthly_pushes' => $data['max_monthly_pushes'],
            'allows_custom_branding' => true,
            'allows_automations' => true,
            'allows_referrals' => true,
            'is_active' => true,
        ]);

        return back()->with('success', 'تم إضافة الباقة الجديدة بنجاح.');
    }

    public function storeMerchant(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'merchant_name' => ['required', 'string', 'max:120'],
            'owner_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'phone' => ['required', 'string', 'max:40'],
            'category' => ['required', 'in:cafe,restaurant,retail,salon,other'],
            'plan_id' => ['required', 'exists:plans,id'],
            'program_type' => ['required', 'in:stamps,points,cashback,membership'],
            'reward_title' => ['required', 'string', 'max:140'],
            'stamps_required' => ['required', 'integer', 'in:5,6,10'],
            'currency_unit' => ['required', 'numeric', 'min:1'],
            'points_per_unit' => ['required', 'integer', 'min:1'],
            'reward_points_cost' => ['required', 'integer', 'min:1'],
            'cashback_percent' => ['required', 'numeric', 'min:0.5', 'max:50'],
            'branch_name' => ['required', 'string', 'max:120'],
            'branch_address' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'geofence_radius' => ['required', 'integer', 'min:50', 'max:2000'],
            'relevant_text' => ['required', 'string', 'max:255'],
            'google_review_url' => ['nullable', 'url', 'max:255'],
            'logo' => ['nullable', 'image', 'max:2048'],
        ]);

        $cashierPin = (string) random_int(1000, 9999);
        $cashierUsername = 'cashier1';
        $cashierPassword = Str::random(10);

        $merchant = DB::transaction(function () use ($data, $request, $cashierPin, $cashierUsername, $cashierPassword): Merchant {
            $plan = Plan::findOrFail($data['plan_id']);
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
                'plan_id' => $plan->id,
                'name' => $data['merchant_name'],
                'slug' => $slug,
                'category' => $data['category'],
                'phone' => $data['phone'],
                'email' => $data['email'],
                'google_review_url' => $data['google_review_url'] ?? null,
                'subscription_status' => 'trial',
                'trial_ends_at' => now()->addDays(14),
                'subscription_started_at' => now(),
                'subscription_renews_at' => now()->addDays(14),
                'wallet_mode' => 'sandbox',
                'is_active' => true,
            ]);

            LoyaltyProgram::create([
                'merchant_id' => $merchant->id,
                'name' => "برنامج ولاء {$merchant->name}",
                'type' => $data['program_type'],
                'stamps_required' => $data['stamps_required'],
                'stamp_icon' => $data['category'] === 'restaurant' ? 'burger' : 'coffee',
                'reward_title' => $data['reward_title'],
                'currency_unit' => $data['currency_unit'],
                'points_per_unit' => $data['points_per_unit'],
                'reward_points_cost' => $data['reward_points_cost'],
                'cashback_percent' => $data['cashback_percent'],
                'promo_headline' => "أهلاً بك في {$merchant->name}!",
                'referral_enabled' => $plan->allows_referrals,
            ]);

            Branch::create([
                'merchant_id' => $merchant->id,
                'name' => $data['branch_name'],
                'address' => $data['branch_address'],
                'phone' => $data['phone'],
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'geofence_radius' => $data['geofence_radius'],
                'relevant_text' => $data['relevant_text'],
                'is_active' => true,
            ]);

            User::create([
                'name' => $data['owner_name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => 'merchant_owner',
                'merchant_id' => $merchant->id,
                'phone' => $data['phone'],
            ]);

            StaffMember::create([
                'merchant_id' => $merchant->id,
                'name' => 'كاشير 1',
                'username' => $cashierUsername,
                'password_hash' => Hash::make($cashierPassword),
                'pin_hash' => Hash::make($cashierPin),
                'role' => 'cashier',
                'is_active' => true,
            ]);

            Automation::create([
                'merchant_id' => $merchant->id,
                'name' => 'هدية عيد الميلاد',
                'trigger_type' => 'birthday',
                'days_offset' => 0,
                'send_hour' => 10,
                'message_template' => 'كل سنة وأنت طيب يا {name}! 🎉 هدية خاصة من {merchant}.',
                'bonus_stamps' => 1,
                'bonus_points' => 25,
                'bonus_cashback' => 15,
                'is_active' => $plan->allows_automations,
            ]);

            if ($request->hasFile('logo')) {
                $logoPath = $request->file('logo')->store("merchants/{$merchant->id}", 'public');
                if (! $logoPath) {
                    throw new \RuntimeException('تعذر حفظ شعار المتجر.');
                }
                $merchant->update(['logo_path' => $logoPath]);
            }

            return $merchant;
        });

        return redirect()->route('admin.dashboard')->with(
            'success',
            "تم إنشاء {$merchant->name} وبرنامج الولاء. بيانات الدخول: {$data['email']} / كلمة المرور التي أدخلتها. دخول الكاشير: {$cashierUsername} / {$cashierPassword} — PIN الكاشير: {$cashierPin}"
        );
    }

    public function updateCustomerDemoVisibility(Request $request, Customer $customer): RedirectResponse
    {
        $customer->update([
            'show_in_demo' => $request->boolean('show_in_demo'),
        ]);

        return back()->with('success', $customer->show_in_demo
            ? "تم إظهار عميل {$customer->name} في بطاقات التجربة."
            : "تم إخفاء عميل {$customer->name} من بطاقات التجربة.");
    }

    public function updateMerchantSubscription(Request $request, Merchant $merchant): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'subscription_status' => ['required', 'in:active,trial,suspended'],
            'is_active' => ['nullable', 'boolean'],
            'trial_ends_at' => ['nullable', 'date'],
            'subscription_renews_at' => ['nullable', 'date'],
        ]);

        $trialEndsAt = ($data['trial_ends_at'] ?? null)
            ? now()->parse($data['trial_ends_at'])
            : ($data['subscription_status'] === 'trial' ? now()->addDays(14) : $merchant->trial_ends_at);

        $subscriptionRenewsAt = ($data['subscription_renews_at'] ?? null)
            ? now()->parse($data['subscription_renews_at'])
            : ($data['subscription_status'] === 'trial'
                ? $trialEndsAt
                : now()->addMonth());

        $merchant->update([
            'plan_id' => $data['plan_id'],
            'subscription_status' => $data['subscription_status'],
            'trial_ends_at' => $trialEndsAt,
            'subscription_started_at' => $merchant->subscription_started_at ?: now(),
            'subscription_renews_at' => $subscriptionRenewsAt,
            'renewal_reminder_sent_at' => null,
            'is_active' => $data['subscription_status'] === 'suspended'
                ? false
                : $request->boolean('is_active', true),
        ]);

        return back()->with('success', "تم تحديث اشتراك {$merchant->name} بنجاح.");
    }
}
