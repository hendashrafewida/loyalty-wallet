<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminCreateMerchantTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_a_merchant_account_with_a_custom_loyalty_program_and_logo(): void
    {
        Storage::fake('public');
        $plan = Plan::create([
            'name' => 'Growth',
            'slug' => 'growth',
            'price_monthly' => 500,
            'max_branches' => 5,
            'max_customers' => 1000,
            'max_monthly_pushes' => 5000,
            'allows_referrals' => true,
            'allows_automations' => true,
        ]);
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'password',
            'role' => 'super_admin',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.merchants.store'), [
            'merchant_name' => 'Moka Cafe',
            'owner_name' => 'Moka Owner',
            'email' => 'owner@moka.test',
            'password' => 'secure-password',
            'password_confirmation' => 'secure-password',
            'phone' => '01012345678',
            'category' => 'cafe',
            'plan_id' => $plan->id,
            'program_type' => 'points',
            'reward_title' => 'Free latte',
            'stamps_required' => 10,
            'currency_unit' => 10,
            'points_per_unit' => 2,
            'reward_points_cost' => 120,
            'cashback_percent' => 5,
            'branch_name' => 'Main branch',
            'branch_address' => 'Cairo',
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'geofence_radius' => 200,
            'relevant_text' => 'Welcome to Moka',
            'google_review_url' => 'https://maps.google.com/?q=moka',
            'logo' => UploadedFile::fake()->image('moka.png'),
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $response->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'PIN الكاشير:'));

        $merchant = Merchant::where('email', 'owner@moka.test')->firstOrFail();
        $this->assertSame('Moka Cafe', $merchant->name);
        $this->assertSame('cafe', $merchant->category);
        $this->assertDatabaseHas('users', [
            'email' => 'owner@moka.test',
            'role' => 'merchant_owner',
            'merchant_id' => $merchant->id,
        ]);
        $this->assertDatabaseHas('loyalty_programs', [
            'merchant_id' => $merchant->id,
            'type' => 'points',
            'reward_title' => 'Free latte',
            'reward_points_cost' => 120,
        ]);
        $this->assertDatabaseHas('branches', [
            'merchant_id' => $merchant->id,
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'geofence_radius' => 200,
        ]);
        $this->assertDatabaseHas('staff_members', ['merchant_id' => $merchant->id, 'name' => 'كاشير 1']);
        $this->assertDatabaseHas('automations', ['merchant_id' => $merchant->id, 'trigger_type' => 'birthday']);
        $this->assertNotNull($merchant->logo_path);
        Storage::disk('public')->assertExists($merchant->logo_path);
        $this->assertSame('trial', $merchant->subscription_status);
        $this->assertNotNull($merchant->subscription_started_at);
        $this->assertNotNull($merchant->subscription_renews_at);

        $dashboard = $this->actingAs($admin)->get(route('admin.dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSee('تجارب مجانية');
        $dashboard->assertSee('تجديد خلال 7 أيام');
        $dashboard->assertSee('Moka Cafe');
    }

    public function test_admin_can_choose_whether_a_real_customer_appears_in_demo_cards(): void
    {
        $plan = Plan::create([
            'name' => 'البداية',
            'slug' => 'starter-demo',
            'price_monthly' => 1499,
            'max_branches' => 1,
            'max_customers' => 500,
            'max_monthly_pushes' => 2000,
        ]);
        $merchant = Merchant::create([
            'plan_id' => $plan->id,
            'name' => 'محل التجربة',
            'slug' => 'demo-customer-test',
            'is_featured_demo' => true,
            'is_active' => true,
        ]);
        $customer = Customer::create([
            'merchant_id' => $merchant->id,
            'name' => 'عميل تجريبي حقيقي',
            'phone' => '01055500000',
            'referral_code' => 'DEMO123',
        ]);
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin-demo@example.test',
            'password' => 'password',
            'role' => 'super_admin',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.customers.demo-visibility', $customer), ['show_in_demo' => 1])
            ->assertRedirect();

        $this->assertTrue((bool) $customer->fresh()->show_in_demo);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('عميل تجريبي حقيقي');
    }

    public function test_only_admin_action_activates_a_paid_subscription(): void
    {
        $plan = Plan::create([
            'name' => 'النمو',
            'slug' => 'growth-activation',
            'price_monthly' => 2999,
            'max_branches' => 3,
            'max_customers' => 5000,
            'max_monthly_pushes' => 20000,
        ]);
        $merchant = Merchant::create([
            'plan_id' => $plan->id,
            'name' => 'متجر تجريبي',
            'slug' => 'trial-activation-test',
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
            'is_active' => true,
        ]);
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin-activation@example.test',
            'password' => 'password',
            'role' => 'super_admin',
        ]);

        $this->actingAs($admin)
            ->put(route('admin.merchants.update', $merchant), [
                'plan_id' => $plan->id,
                'subscription_status' => 'active',
                'subscription_renews_at' => now()->addMonth()->toDateString(),
            ])
            ->assertRedirect();

        $this->assertSame('active', $merchant->fresh()->subscription_status);
        $this->assertTrue((bool) $merchant->fresh()->is_active);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('تفعيل / تحديث الباقة');
    }

    public function test_expired_active_subscription_is_suspended_automatically(): void
    {
        $plan = Plan::create([
            'name' => 'البداية',
            'slug' => 'starter-expiry',
            'price_monthly' => 1499,
            'max_branches' => 1,
            'max_customers' => 500,
            'max_monthly_pushes' => 2000,
        ]);
        $merchant = Merchant::create([
            'plan_id' => $plan->id,
            'name' => 'محل التجربة',
            'slug' => 'expiry-test',
            'subscription_status' => 'active',
            'subscription_started_at' => now()->subMonths(2),
            'subscription_renews_at' => now()->subDay(),
            'is_active' => true,
        ]);

        $expired = $merchant->enforceExpiredSubscription();

        $this->assertTrue($expired);
        $this->assertSame('suspended', $merchant->fresh()->subscription_status);
        $this->assertFalse((bool) $merchant->fresh()->is_active);
        $this->assertDatabaseHas('notification_logs', [
            'merchant_id' => $merchant->id,
            'channel' => 'dashboard_subscription',
            'title' => 'انتهت صلاحية الاشتراك',
        ]);
    }

    public function test_guest_cannot_create_a_merchant_from_the_admin_dashboard(): void
    {
        $response = $this->post(route('admin.merchants.store'), []);

        $response->assertRedirect(route('login'));
        $this->assertDatabaseCount('merchants', 0);
    }
}
