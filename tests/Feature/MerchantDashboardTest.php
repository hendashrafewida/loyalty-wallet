<?php

namespace Tests\Feature;

use App\Models\Automation;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\Loyalty\AutomationService;
use App\Services\Loyalty\LoyaltyEngineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MerchantDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_login_uses_the_merchant_slug_and_rejects_another_tenant_owner(): void
    {
        $plan = Plan::create(['name' => 'Tenant Plan', 'slug' => 'tenant-plan']);
        $arabica = Merchant::create([
            'plan_id' => $plan->id,
            'name' => 'كافيه أرابيكا',
            'slug' => 'arabica',
            'is_active' => true,
            'subscription_status' => 'active',
            'subscription_renews_at' => now()->addMonth(),
        ]);
        $burger = Merchant::create([
            'plan_id' => $plan->id,
            'name' => 'برجر ستيشن',
            'slug' => 'burger-station',
            'is_active' => true,
            'subscription_status' => 'active',
            'subscription_renews_at' => now()->addMonth(),
        ]);
        $arabicaOwner = User::create([
            'name' => 'مالك أرابيكا',
            'email' => 'arabica-owner@example.test',
            'password' => 'secret123',
            'role' => 'merchant_owner',
            'merchant_id' => $arabica->id,
        ]);
        $burgerOwner = User::create([
            'name' => 'مالك البرجر',
            'email' => 'burger-owner@example.test',
            'password' => 'secret123',
            'role' => 'merchant_owner',
            'merchant_id' => $burger->id,
        ]);

        $this->get(route('merchant.login', $arabica->slug))
            ->assertOk()
            ->assertSee('كافيه أرابيكا');

        $this->post(route('merchant.login.post', $arabica->slug), [
            'email' => $burgerOwner->email,
            'password' => 'secret123',
        ])->assertSessionHasErrors('email');

        $this->post(route('merchant.login.post', $arabica->slug), [
            'email' => $arabicaOwner->email,
            'password' => 'secret123',
        ])->assertRedirect(route('tenant.dashboard', $arabica->slug));

        $this->get(route('tenant.dashboard', $burger->slug))->assertNotFound();
    }

    public function test_registration_starts_a_free_trial_and_ignores_submitted_paid_plan(): void
    {
        Plan::create([
            'name' => 'البداية',
            'slug' => 'starter-test',
            'price_monthly' => 1499,
            'max_branches' => 1,
            'max_customers' => 500,
            'max_monthly_pushes' => 2000,
            'is_active' => true,
        ]);
        $growthPlan = Plan::create([
            'name' => 'النمو',
            'slug' => 'growth-test',
            'price_monthly' => 2999,
            'max_branches' => 3,
            'max_customers' => 5000,
            'max_monthly_pushes' => 20000,
            'is_active' => true,
        ]);

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('تجربة مجانية لمدة 14 يومًا')
            ->assertDontSee('name="plan_id"', false)
            ->assertDontSee('https://wa.me/201027116254')
            ->assertDontSee('التسجيل يمنحك تجربة مجانية فقط');

        $response = $this->post(route('register.post'), [
            'owner_name' => 'صاحب المتجر',
            'merchant_name' => 'متجر تجريبي',
            'category' => 'retail',
            'program_type' => 'stamps',
            'email' => 'trial@example.test',
            'phone' => '01012345678',
            'plan_id' => $growthPlan->id,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $merchant = Merchant::where('email', 'trial@example.test')->firstOrFail();
        $response->assertRedirect(route('merchant.login', $merchant->slug));
        $this->assertSame('trial', $merchant->subscription_status);
        $this->assertSame(Plan::where('slug', 'starter-test')->value('id'), $merchant->plan_id);
        $this->assertTrue($merchant->trial_ends_at->isSameDay(now()->addDays(14)));
    }

    public function test_merchant_registration_and_all_dashboard_pages_work(): void
    {
        $plan = Plan::create([
            'name' => 'Pro',
            'slug' => 'pro',
            'price_monthly' => 500,
            'max_branches' => 5,
            'max_customers' => 2000,
            'max_monthly_pushes' => 5000,
            'is_active' => true,
        ]);

        $res = $this->post('/register', [
            'owner_name' => 'تاجر جديد',
            'merchant_name' => 'موكا كافيه',
            'category' => 'cafe',
            'program_type' => 'stamps',
            'email' => 'moka@test.com',
            'phone' => '01099998888',
            'plan_id' => $plan->id,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $merchant = Merchant::where('email', 'moka@test.com')->firstOrFail();
        $res->assertRedirect(route('merchant.login', $merchant->slug));
        $this->assertSame(0, StaffMember::where('merchant_id', $merchant->id)->count());

        $this->post(route('merchant.login.post', $merchant->slug), [
            'email' => 'moka@test.com',
            'password' => 'secret123',
        ])->assertRedirect(route('tenant.dashboard', $merchant->slug));

        $this->get(route('merchant.dashboard'))->assertOk()->assertSee('موكا كافيه');
        $this->get(route('merchant.standee'))->assertOk()->assertSee('موكا كافيه');
        $this->get(route('merchant.designer.edit'))->assertOk()->assertSee('Live Card Designer');
        $this->get(route('merchant.branches.index'))->assertOk()->assertSee('الفرع الرئيسي');
        $this->get(route('merchant.automations.index'))->assertOk()->assertSee('اختيار مكافأة عيد الميلاد');
        $this->get(route('merchant.customers.index'))->assertOk();
        $this->get(route('merchant.staff.index'))->assertOk()->assertSee('إضافة كاشير جديد');
        $this->get(route('cashier.index', $merchant->slug))
            ->assertOk()
            ->assertSee('لم يتم إعداد فريق الكاشير');
        $this->get(route('merchant.settings.edit'))->assertOk();

        // Update card designer
        $this->post(route('merchant.designer.update'), [
            'name' => 'نادي موكا',
            'type' => 'stamps',
            'stamps_required' => 10,
            'stamp_icon' => 'coffee',
            'reward_title' => 'لاتيه مجاني',
            'currency_unit' => 10,
            'points_per_unit' => 1,
            'reward_points_cost' => 100,
            'cashback_percent' => 5,
            'min_redeem_amount' => 10,
            'bg_color' => '#111827',
            'fg_color' => '#FFFFFF',
            'label_color' => '#93C5FD',
            'referral_enabled' => 1,
            'referral_referrer_bonus' => 2,
            'referral_friend_bonus' => 1,
            'show_google_review' => 1,
        ])->assertRedirect();

        $merchant = Merchant::where('email', 'moka@test.com')->firstOrFail();
        $this->assertSame(10, $merchant->activeProgram->stamps_required);

        $this->post(route('merchant.designer.update'), [
            'name' => 'نادي موكا',
            'type' => 'stamps',
            'stamps_required' => 8,
            'stamp_icon' => 'coffee',
            'reward_title' => 'لاتيه مجاني',
            'currency_unit' => 10,
            'points_per_unit' => 1,
            'reward_points_cost' => 100,
            'cashback_percent' => 5,
            'min_redeem_amount' => 10,
            'bg_color' => '#111827',
            'fg_color' => '#FFFFFF',
            'label_color' => '#93C5FD',
            'referral_referrer_bonus' => 2,
            'referral_friend_bonus' => 1,
        ])
            ->assertRedirect()
            ->assertSessionHasErrors('stamps_required');

        $this->assertSame(10, $merchant->fresh()->activeProgram->stamps_required);

        // Broadcast push to newly registered customer
        $pass = app(LoyaltyEngineService::class)->registerCustomerAndIssuePass($merchant, [
            'name' => 'عميل تجربة',
            'phone' => '01012340000',
        ]);

        $this->post(route('merchant.broadcast'), [
            'title' => 'عرض اليوم',
            'message' => 'خصم 25% على كل المشروبات!',
        ])->assertRedirect();

        $this->assertSame('خصم 25% على كل المشروبات!', $pass->fresh()->latest_message);
        $this->get(route('merchant.customers.export'))->assertOk();
        $this->artisan('loyalty:run-automations')->assertSuccessful();
    }

    public function test_points_cashback_and_membership_tiers_work(): void
    {
        $plan = Plan::create(['name' => 'Starter', 'slug' => 'starter-t']);
        $merchant = Merchant::create(['plan_id' => $plan->id, 'name' => 'Shop', 'slug' => 'shop-t']);

        // Cashback test
        $cbProgram = $merchant->loyaltyPrograms()->create([
            'name' => 'Cashback',
            'type' => 'cashback',
            'cashback_percent' => 10,
            'min_redeem_amount' => 10,
        ]);

        $engine = app(LoyaltyEngineService::class);
        $cbPass = $engine->registerCustomerAndIssuePass($merchant, ['name' => 'A', 'phone' => '01000000001']);
        $engine->recordVisitAndEarn($cbPass, purchaseAmount: 200);
        $this->assertEquals(20.0, (float) $cbPass->fresh()->cashback_balance);
        $engine->redeemReward($cbPass->fresh(), cashbackAmount: 15);
        $this->assertEquals(5.0, (float) $cbPass->fresh()->cashback_balance);

        // Membership tiers test
        $cbProgram->update(['is_active' => false]);
        $merchant->loyaltyPrograms()->create([
            'name' => 'VIP',
            'type' => 'membership',
            'currency_unit' => 1,
            'points_per_unit' => 1,
            'reward_points_cost' => 100,
        ]);

        $vipPass = $engine->registerCustomerAndIssuePass($merchant, ['name' => 'B', 'phone' => '01000000002']);
        $engine->recordVisitAndEarn($vipPass, purchaseAmount: 1600);
        $this->assertSame('ذهبي', $vipPass->fresh()->tier_name);
    }

    public function test_merchant_can_assign_a_customer_email_but_other_tenants_cannot(): void
    {
        $plan = Plan::create(['name' => 'CRM Plan', 'slug' => 'crm-plan']);
        $merchant = Merchant::create([
            'plan_id' => $plan->id,
            'name' => 'متجر العميل',
            'slug' => 'crm-customer-shop',
            'is_active' => true,
        ]);
        $otherMerchant = Merchant::create([
            'plan_id' => $plan->id,
            'name' => 'متجر آخر',
            'slug' => 'crm-other-shop',
            'is_active' => true,
        ]);
        $owner = User::create([
            'name' => 'مالك المتجر',
            'email' => 'crm-owner@example.test',
            'password' => 'secret123',
            'role' => 'merchant_owner',
            'merchant_id' => $merchant->id,
        ]);
        $otherOwner = User::create([
            'name' => 'مالك آخر',
            'email' => 'crm-other-owner@example.test',
            'password' => 'secret123',
            'role' => 'merchant_owner',
            'merchant_id' => $otherMerchant->id,
        ]);
        $customer = Customer::create([
            'merchant_id' => $merchant->id,
            'name' => 'عميلة قديمة',
            'phone' => '01055556666',
            'referral_code' => 'CRM12345',
            'email' => 'old-customer@example.test',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($owner)
            ->put(route('merchant.customers.email.update', $customer), [
                'email' => 'customer@example.test',
            ])
            ->assertRedirect();

        $this->assertSame('customer@example.test', $customer->fresh()->email);
        $this->assertNull($customer->fresh()->email_verified_at);

        $this->actingAs($otherOwner)
            ->put(route('merchant.customers.email.update', $customer), [
                'email' => 'attacker@example.test',
            ])
            ->assertNotFound();

        $this->assertSame('customer@example.test', $customer->fresh()->email);
    }

    public function test_owner_can_save_one_automatic_birthday_reward_and_prevent_duplicate_grants(): void
    {
        $this->travelTo('2025-06-15 16:00:00');
        ['merchant' => $merchant, 'owner' => $owner, 'pass' => $pass] = $this->createBirthdayFixture();
        Automation::create([
            'merchant_id' => $merchant->id,
            'name' => 'قاعدة عيد ميلاد قديمة',
            'trigger_type' => 'birthday',
            'send_hour' => 16,
            'days_offset' => 0,
            'message_template' => 'كل سنة يا {name}!',
            'bonus_stamps' => 1,
        ]);
        Automation::create([
            'merchant_id' => $merchant->id,
            'name' => 'قاعدة عيد ميلاد مكررة',
            'trigger_type' => 'birthday',
            'send_hour' => 16,
            'days_offset' => 0,
            'message_template' => 'كل سنة يا {name}!',
            'bonus_stamps' => 1,
        ]);
        $payload = [
            'name' => 'مكافأة عيد الميلاد',
            'trigger_type' => 'birthday',
            'send_hour' => 16,
            'days_offset' => 0,
            'message_template' => 'كل سنة يا {name}! مكافأتك: {birthday_reward}.',
            'birthday_reward_type' => 'stamps',
            'birthday_reward_value' => 2,
        ];

        $this->actingAs($owner)->post(route('merchant.automations.store'), $payload)->assertRedirect();
        $payload['birthday_reward_value'] = 3;
        $this->actingAs($owner)->post(route('merchant.automations.store'), $payload)->assertRedirect();

        $automation = Automation::where('merchant_id', $merchant->id)->firstOrFail();
        $this->assertDatabaseCount('automations', 2);
        $this->assertSame(1, Automation::where('merchant_id', $merchant->id)->where('is_active', true)->count());
        $this->assertSame(3.0, (float) $automation->birthday_reward_value);
        $this->assertSame(1, app(AutomationService::class)->runAutomation($automation, now()));
        $this->assertSame(3, $pass->fresh()->stamps_balance);
        $this->assertDatabaseHas('notification_logs', [
            'automation_id' => $automation->id,
            'customer_pass_id' => $pass->id,
            'message' => 'كل سنة يا عميل عيد الميلاد! مكافأتك: 3 ختم إضافي.',
        ]);
        $this->assertSame(0, app(AutomationService::class)->runAutomation($automation, now(), force: true));
        $this->assertSame(3, $pass->fresh()->stamps_balance);
    }

    public function test_birthday_gift_details_are_sent_to_the_customer(): void
    {
        $this->travelTo('2025-06-15 16:00:00');
        ['owner' => $owner, 'pass' => $pass] = $this->createBirthdayFixture();

        $this->actingAs($owner)->post(route('merchant.automations.store'), [
            'name' => 'هدية عيد الميلاد',
            'trigger_type' => 'birthday',
            'send_hour' => 16,
            'days_offset' => 0,
            'message_template' => 'كل سنة يا {name}! هديتك: {birthday_reward}.',
            'birthday_reward_type' => 'gift',
            'birthday_reward_details' => 'بوكس هدايا صغير',
        ])->assertRedirect();
        $automation = Automation::firstOrFail();

        $this->assertSame(1, app(AutomationService::class)->runAutomation($automation, now()));
        $this->assertDatabaseHas('notification_logs', [
            'automation_id' => $automation->id,
            'customer_pass_id' => $pass->id,
            'message' => 'كل سنة يا عميل عيد الميلاد! هديتك: بوكس هدايا صغير.',
        ]);
    }

    public function test_birthday_percentage_discount_rejects_values_over_one_hundred(): void
    {
        ['owner' => $owner] = $this->createBirthdayFixture();

        $this->actingAs($owner)
            ->post(route('merchant.automations.store'), [
                'name' => 'خصم عيد الميلاد',
                'trigger_type' => 'birthday',
                'send_hour' => 16,
                'days_offset' => 0,
                'message_template' => 'كل سنة يا {name}!',
                'birthday_reward_type' => 'percentage_discount',
                'birthday_reward_value' => 150,
            ])
            ->assertSessionHasErrors('birthday_reward_value');

        $this->assertDatabaseCount('automations', 0);
    }

    private function createBirthdayFixture(): array
    {
        $plan = Plan::create(['name' => 'Starter', 'slug' => 'birthday-starter']);
        $merchant = Merchant::create([
            'plan_id' => $plan->id,
            'name' => 'متجر عيد الميلاد',
            'slug' => 'birthday-shop',
            'phone' => '01012345678',
            'is_active' => true,
            'subscription_status' => 'active',
            'subscription_renews_at' => now()->addMonth(),
        ]);
        $merchant->loyaltyPrograms()->create([
            'name' => 'كارت الأختام',
            'type' => 'stamps',
            'stamps_required' => 10,
            'reward_title' => 'هدية مجانية',
            'is_active' => true,
        ]);
        $owner = User::create([
            'name' => 'صاحب المتجر',
            'email' => 'birthday-owner@example.test',
            'password' => 'password',
            'role' => 'merchant_owner',
            'merchant_id' => $merchant->id,
        ]);
        $pass = app(LoyaltyEngineService::class)->registerCustomerAndIssuePass($merchant, [
            'name' => 'عميل عيد الميلاد',
            'phone' => '01055554444',
            'birthday' => now()->toDateString(),
        ]);

        return compact('merchant', 'owner', 'pass');
    }
}
