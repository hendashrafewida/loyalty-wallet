<?php

namespace Tests\Feature;

use App\Models\Automation;
use App\Models\Branch;
use App\Models\CustomerPass;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\MerchantMonthlyUsage;
use App\Models\NotificationLog;
use App\Models\Plan;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\Loyalty\AutomationService;
use App\Services\Loyalty\LoyaltyEngineService;
use App\Services\MerchantQuotaService;
use App\Services\Wallet\ApplePushService;
use App\Services\Wallet\AppleWalletService;
use App\Services\Wallet\GoogleWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoyaltyWalletSystemTest extends TestCase
{
    use RefreshDatabase;

    private function createMerchantWithProgram(string $type = 'stamps'): array
    {
        $plan = Plan::create([
            'name' => 'Pro',
            'slug' => 'pro-'.uniqid(),
            'price_monthly' => 500,
            'max_branches' => 5,
            'max_customers' => 1000,
            'max_monthly_pushes' => 5000,
        ]);

        $merchant = Merchant::create([
            'plan_id' => $plan->id,
            'name' => 'Test Coffee',
            'slug' => 'test-coffee-'.uniqid(),
            'category' => 'cafe',
            'phone' => '01000000000',
            'google_review_url' => 'https://maps.google.com/?q=test',
            'wallet_mode' => 'sandbox',
            'is_active' => true,
        ]);

        $branch = Branch::create([
            'merchant_id' => $merchant->id,
            'name' => 'Main Branch',
            'address' => 'Cairo',
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'geofence_radius' => 150,
            'relevant_text' => 'أنت قريب من كافيه الاختبار!',
            'is_active' => true,
        ]);

        $program = LoyaltyProgram::create([
            'merchant_id' => $merchant->id,
            'name' => 'Stamps Club',
            'type' => $type,
            'stamps_required' => 5,
            'reward_title' => 'Free Espresso',
            'currency_unit' => 10,
            'points_per_unit' => 1,
            'reward_points_cost' => 50,
            'cashback_percent' => 10,
            'min_redeem_amount' => 10,
            'referral_enabled' => true,
            'referral_referrer_bonus' => 1,
            'referral_friend_bonus' => 1,
            'show_google_review' => true,
        ]);

        $staff = StaffMember::create([
            'merchant_id' => $merchant->id,
            'branch_id' => $branch->id,
            'name' => 'Cashier 1',
            'pin_hash' => Hash::make('4321'),
            'role' => 'cashier',
            'is_active' => true,
        ]);

        $owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-'.uniqid().'@test.com',
            'password' => 'password',
            'role' => 'merchant_owner',
            'merchant_id' => $merchant->id,
        ]);

        return compact('plan', 'merchant', 'branch', 'program', 'staff', 'owner');
    }

    public function test_customer_qr_onboarding_creates_pass_and_displays_web_card(): void
    {
        ['merchant' => $merchant] = $this->createMerchantWithProgram();

        $res = $this->post("/join/{$merchant->slug}", [
            'name' => 'أحمد عادل',
            'phone' => '01012345678',
            'email' => 'ahmed@example.test',
            'birthday' => '1994-06-15',
        ]);

        $pass = CustomerPass::first();
        $this->assertNotNull($pass);
        $res->assertRedirect($pass->publicCardUrl());

        $cardRes = $this->get($pass->publicCardUrl());
        $cardRes->assertOk();
        $cardRes->assertSee('أحمد عادل');
        $this->assertSame(64, strlen($pass->public_token));
        $cardRes->assertSee($pass->public_token);
        $cardRes->assertSee('Apple Wallet هتبقي متاحة قريباً جداً');
        $cardRes->assertSee('Google Wallet غير مفعّلة بعد');
        $cardRes->assertSee('السماح بتنبيه الموقع');
        $cardRes->assertSee('تجربة إشعار الآن');
    }

    public function test_qr_registration_gives_each_phone_a_distinct_card_and_reuses_the_same_card(): void
    {
        ['merchant' => $merchant] = $this->createMerchantWithProgram();
        $engine = app(LoyaltyEngineService::class);

        $firstPass = $engine->registerCustomerAndIssuePass($merchant, [
            'name' => 'العميل الأول',
            'phone' => '01012345678',
        ]);
        $secondPass = $engine->registerCustomerAndIssuePass($merchant, [
            'name' => 'العميل الثاني',
            'phone' => '01012345679',
        ]);

        $this->assertNotSame($firstPass->public_token, $secondPass->public_token);
        $this->assertSame(
            $firstPass->id,
            $engine->registerCustomerAndIssuePass($merchant, [
                'name' => 'العميل الأول',
                'phone' => '+20 10 1234 5678',
            ])->id
        );
        $this->assertDatabaseCount('customer_passes', 2);

        $this->get(route('public.card.show', $firstPass->public_token))
            ->assertOk()
            ->assertSee('العميل الأول');
        $this->get(route('public.card.show', $secondPass->public_token))
            ->assertOk()
            ->assertSee('العميل الثاني');
    }

    public function test_customer_registration_is_rejected_at_the_plan_customer_limit(): void
    {
        ['merchant' => $merchant, 'plan' => $plan] = $this->createMerchantWithProgram();
        $plan->update(['max_customers' => 1]);
        $engine = app(LoyaltyEngineService::class);
        $engine->registerCustomerAndIssuePass($merchant, [
            'name' => 'العميل الأول',
            'phone' => '01012345671',
        ]);

        $this->post("/join/{$merchant->slug}", [
            'name' => 'العميل الثاني',
            'phone' => '01012345672',
            'email' => 'second@example.test',
        ])->assertSessionHasErrors('limit');

        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('customer_passes', 1);
    }

    public function test_cashier_earn_retries_are_idempotent_and_reject_key_reuse_for_another_card(): void
    {
        ['merchant' => $merchant] = $this->createMerchantWithProgram('stamps');
        $engine = app(LoyaltyEngineService::class);
        $firstPass = $engine->registerCustomerAndIssuePass($merchant, [
            'name' => 'العميل الأول',
            'phone' => '01012345673',
        ]);
        $secondPass = $engine->registerCustomerAndIssuePass($merchant, [
            'name' => 'العميل الثاني',
            'phone' => '01012345674',
        ]);
        $this->post(route('cashier.pin', $merchant->slug), ['pin' => '4321'])
            ->assertRedirect(route('cashier.index', $merchant->slug));

        $key = 'c7b2c906-d7d6-4d93-9a9f-d03c8f437e48';
        $payload = [
            'serial_number' => $firstPass->serial_number,
            'idempotency_key' => $key,
            'stamps_count' => 1,
        ];
        $this->postJson(route('cashier.earn', $merchant->slug), $payload)->assertOk();
        $this->postJson(route('cashier.earn', $merchant->slug), $payload)
            ->assertOk()
            ->assertJsonPath('message', 'تم تسجيل هذه العملية من قبل؛ لم يتم إضافة الرصيد مرة أخرى.');

        $this->postJson(route('cashier.earn', $merchant->slug), [
            'serial_number' => $secondPass->serial_number,
            'idempotency_key' => $key,
            'stamps_count' => 1,
        ])->assertConflict();

        $this->assertSame(1, $firstPass->fresh()->stamps_balance);
        $this->assertSame(0, $secondPass->fresh()->stamps_balance);
        $this->assertDatabaseCount('pass_transactions', 1);

        $firstPass->update(['available_rewards' => 1]);
        $redeemPayload = [
            'serial_number' => $firstPass->serial_number,
            'idempotency_key' => '07cc6b3e-01b7-4e56-a14b-03d7c67de786',
        ];
        $this->postJson(route('cashier.redeem', $merchant->slug), $redeemPayload)
            ->assertOk()
            ->assertJsonPath('message', 'تم صرف المكافأة بنجاح!');
        $this->postJson(route('cashier.redeem', $merchant->slug), $redeemPayload)
            ->assertOk()
            ->assertJsonPath('message', 'تم تأكيد العملية السابقة؛ لم يتم صرف المكافأة مرة أخرى.');

        $this->assertSame(0, $firstPass->fresh()->available_rewards);
        $this->assertDatabaseCount('pass_transactions', 2);
    }

    public function test_wallet_push_quota_resets_for_a_new_month(): void
    {
        ['merchant' => $merchant, 'plan' => $plan] = $this->createMerchantWithProgram();
        $plan->update(['max_monthly_pushes' => 1]);
        $quota = app(MerchantQuotaService::class);

        $this->assertTrue($quota->reserveWalletPush($merchant->id));
        $this->assertFalse($quota->reserveWalletPush($merchant->id));
        $this->assertSame(
            1,
            MerchantMonthlyUsage::query()
                ->where('merchant_id', $merchant->id)
                ->whereDate('period_start', now()->startOfMonth()->toDateString())
                ->value('wallet_pushes_count')
        );

        $this->travelTo(now()->startOfMonth()->addMonth());

        $this->assertTrue($quota->reserveWalletPush($merchant->id));
        $this->assertSame(2, MerchantMonthlyUsage::where('merchant_id', $merchant->id)->count());
    }

    public function test_registering_an_existing_phone_does_not_expose_or_overwrite_the_existing_card(): void
    {
        ['merchant' => $merchant] = $this->createMerchantWithProgram();
        $customerData = [
            'name' => 'أحمد عادل',
            'phone' => '01012345678',
            'email' => 'ahmed@example.test',
        ];

        $this->post("/join/{$merchant->slug}", $customerData)->assertRedirect();
        $firstPass = CustomerPass::firstOrFail();
        $customerData['name'] = 'اسم ينتحله شخص آخر';
        $customerData['email'] = 'attacker@example.test';
        $this->post("/join/{$merchant->slug}", $customerData)
            ->assertRedirect(route('customer.login'))
            ->assertSessionHas('status');

        $this->assertDatabaseCount('customer_passes', 1);
        $this->assertSame('أحمد عادل', $firstPass->customer->fresh()->name);
        $this->assertSame('ahmed@example.test', $firstPass->customer->fresh()->email);
        $this->get(route('public.card.show', $firstPass->serial_number))
            ->assertNotFound();
        $this->get(route('public.card.show', $firstPass->public_token))
            ->assertOk()
            ->assertSee($firstPass->public_token);
    }

    public function test_apple_wallet_download_requires_production_signing_credentials(): void
    {
        ['merchant' => $merchant] = $this->createMerchantWithProgram();
        $engine = app(LoyaltyEngineService::class);
        $pass = $engine->registerCustomerAndIssuePass($merchant, [
            'name' => 'منى حسن',
            'phone' => '01122334455',
        ]);

        $response = $this->get(route('public.card.apple', $pass->public_token));
        $response->assertRedirect($pass->publicCardUrl())
            ->assertSessionHas('wallet_setup_error');

        $this->assertNull($pass->fresh()->wallet_platform);

        $passPayload = app(AppleWalletService::class)->buildPassPayload($pass);
        $this->assertSame($pass->serial_number, $passPayload['serialNumber']);
        $this->assertSame($pass->authentication_token, $passPayload['authenticationToken']);
        $this->assertCount(1, $passPayload['locations']);
        $this->assertSame('أنت قريب من كافيه الاختبار!', $passPayload['locations'][0]['relevantText']);
    }

    public function test_google_wallet_class_uses_merchant_locations_for_geofence_notifications(): void
    {
        ['merchant' => $merchant] = $this->createMerchantWithProgram();
        $pass = app(LoyaltyEngineService::class)->registerCustomerAndIssuePass($merchant, [
            'name' => 'عميل Google',
            'phone' => '01012345678',
        ]);

        $payload = app(GoogleWalletService::class)->buildClassPayload($pass);

        $this->assertSame([
            ['latitude' => 30.0444, 'longitude' => 31.2357],
        ], $payload['merchantLocations']);
        $this->assertArrayNotHasKey('locations', $payload);
    }

    public function test_adding_a_branch_refreshes_existing_google_wallet_geofences(): void
    {
        ['merchant' => $merchant, 'owner' => $owner] = $this->createMerchantWithProgram();
        $googleWallet = $this->mock(GoogleWalletService::class);
        $googleWallet->shouldReceive('refreshMerchantLocations')
            ->once()
            ->withArgs(fn (Merchant $refreshedMerchant): bool => $refreshedMerchant->is($merchant))
            ->andReturn(['updated' => 1, 'failed' => 0, 'skipped' => false, 'reason' => null]);

        $response = $this->actingAs($owner)->post(route('merchant.branches.store'), [
            'name' => 'فرع المعادي',
            'address' => 'المعادي، القاهرة',
            'latitude' => 29.9792,
            'longitude' => 31.1342,
            'geofence_radius' => 100,
            'relevant_text' => 'أهلاً بك في فرع المعادي!',
        ]);

        $response->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('branches', [
            'merchant_id' => $merchant->id,
            'name' => 'فرع المعادي',
            'latitude' => 29.9792,
            'longitude' => 31.1342,
        ]);
    }

    public function test_apple_wallet_web_service_v1_device_registration_and_updates(): void
    {
        ['merchant' => $merchant] = $this->createMerchantWithProgram();
        $pass = app(LoyaltyEngineService::class)->registerCustomerAndIssuePass($merchant, [
            'name' => 'كريم',
            'phone' => '01200001111',
        ]);

        $passTypeId = config('wallet.apple.pass_type_identifier');

        // Unauthorized without ApplePass token
        $this->postJson("/api/apple-wallet/v1/devices/DEV1/registrations/{$passTypeId}/{$pass->serial_number}", [
            'pushToken' => 'abc123',
        ])->assertStatus(401);

        // Authorized registration -> 201
        $this->withHeaders([
            'Authorization' => "ApplePass {$pass->authentication_token}",
        ])->postJson("/api/apple-wallet/v1/devices/DEV1/registrations/{$passTypeId}/{$pass->serial_number}", [
            'pushToken' => 'apns-token-xyz',
        ])->assertStatus(201);

        // Check updated passes
        $this->getJson("/api/apple-wallet/v1/devices/DEV1/registrations/{$passTypeId}")
            ->assertOk()
            ->assertJsonPath('serialNumbers.0', $pass->serial_number);

        // Sandbox credentials must not return an invalid, unsigned pass archive.
        $this->withHeaders([
            'Authorization' => "ApplePass {$pass->authentication_token}",
        ])->get("/api/apple-wallet/v1/passes/{$passTypeId}/{$pass->serial_number}")
            ->assertStatus(503);

        $this->assertSame(0, app(ApplePushService::class)->sendPassUpdatePush($pass->fresh(), 'تم تحديث رصيدك.'));
        $this->assertDatabaseHas('notification_logs', [
            'customer_pass_id' => $pass->id,
            'channel' => 'apple_apns',
            'status' => 'sandbox',
        ]);

        // Unregister -> 200
        $this->withHeaders([
            'Authorization' => "ApplePass {$pass->authentication_token}",
        ])->delete("/api/apple-wallet/v1/devices/DEV1/registrations/{$passTypeId}/{$pass->serial_number}")
            ->assertOk();
    }

    public function test_google_wallet_save_link_and_daily_rate_limit(): void
    {
        ['merchant' => $merchant] = $this->createMerchantWithProgram();
        $pass = app(LoyaltyEngineService::class)->registerCustomerAndIssuePass($merchant, [
            'name' => 'عمر',
            'phone' => '01511112222',
        ]);

        $this->get(route('public.card.google', $pass->public_token))
            ->assertRedirect($pass->publicCardUrl())
            ->assertSessionHas('wallet_setup_error');

        $googleService = app(GoogleWalletService::class);
        $pass->refresh();
        $this->assertNull($pass->google_object_id);

        $this->assertFalse($googleService->sendNotification($pass, $merchant->name, 'عرض تجريبي'));
        $this->assertSame(0, $pass->fresh()->google_daily_push_count);
        $this->assertDatabaseHas('notification_logs', [
            'customer_pass_id' => $pass->id,
            'channel' => 'google_wallet',
            'status' => 'sandbox',
        ]);

        $pass->update([
            'google_daily_push_count' => config('wallet.google.daily_notify_limit'),
            'google_daily_push_date' => now()->toDateString(),
        ]);
        $this->assertFalse($googleService->sendNotification($pass->fresh(), $merchant->name, 'عرض 4'));

        $this->assertDatabaseHas('notification_logs', [
            'customer_pass_id' => $pass->id,
            'channel' => 'google_wallet',
            'status' => 'rate_limited',
        ]);
    }

    public function test_sandbox_broadcast_is_queued_without_claiming_wallet_delivery(): void
    {
        ['merchant' => $merchant, 'owner' => $owner] = $this->createMerchantWithProgram();
        $pass = app(LoyaltyEngineService::class)->registerCustomerAndIssuePass($merchant, [
            'name' => 'عميل تجريبي',
            'phone' => '01511112224',
        ]);

        $this->actingAs($owner)
            ->post(route('merchant.broadcast'), [
                'title' => 'عرض جديد',
                'message' => 'خصم خاص اليوم',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'تمت جدولة تحديث 1 بطاقة. ستظهر حالة الإرسال الفعلية في سجل الإشعارات.');

        $this->assertDatabaseHas('notification_logs', [
            'customer_pass_id' => $pass->id,
            'channel' => 'web_card',
            'message' => 'خصم خاص اليوم',
            'status' => 'sent',
        ]);
    }

    public function test_cashier_requires_username_password_and_pin(): void
    {
        ['merchant' => $merchant, 'staff' => $staff] = $this->createMerchantWithProgram('stamps');
        $staff->update([
            'username' => 'cashier.arabica',
            'password_hash' => Hash::make('StrongPass123'),
        ]);

        $this->post(route('cashier.pin', $merchant->slug), [
            'username' => 'wrong-user',
            'password' => 'wrong-password',
            'pin' => '4321',
        ])->assertSessionHasErrors('pin');

        $this->post(route('cashier.pin', $merchant->slug), [
            'username' => 'cashier.arabica',
            'password' => 'StrongPass123',
            'pin' => '4321',
        ])->assertRedirect(route('cashier.index', $merchant->slug));

        $this->get(route('cashier.index', $merchant->slug))
            ->assertOk()
            ->assertSee('الكاشير:');
    }

    public function test_legacy_cashier_credentials_must_be_updated_before_login(): void
    {
        ['merchant' => $merchant, 'owner' => $owner, 'staff' => $staff] = $this->createMerchantWithProgram('stamps');
        $staff->update([
            'username' => 'cashier.legacy',
            'password_hash' => Hash::make('123456'),
            'must_change_password' => true,
        ]);

        $this->post(route('cashier.pin', $merchant->slug), [
            'username' => 'cashier.legacy',
            'password' => '123456',
            'pin' => '4321',
        ])->assertSessionHasErrors('pin');

        $this->actingAs($owner)
            ->put(route('merchant.staff.credentials.update', $staff), [
                'username' => 'cashier_updated',
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertFalse($staff->fresh()->must_change_password);
        $this->post(route('cashier.pin', $merchant->slug), [
            'username' => 'cashier_updated',
            'password' => 'NewPassword123',
            'pin' => '4321',
        ])->assertRedirect(route('cashier.index', $merchant->slug));
    }

    public function test_cashier_pin_earn_redeem_and_referral_loop(): void
    {
        ['merchant' => $merchant] = $this->createMerchantWithProgram('stamps');
        $engine = app(LoyaltyEngineService::class);

        $referrerPass = $engine->registerCustomerAndIssuePass($merchant, [
            'name' => 'الداعي',
            'phone' => '01011110001',
        ]);

        $friendPass = $engine->registerCustomerAndIssuePass($merchant, [
            'name' => 'الصديق',
            'phone' => '01011110002',
        ], $referrerPass->customer->referral_code);

        // Cashier logs in with PIN 4321
        $this->post(route('cashier.pin', $merchant->slug), ['pin' => '4321'])
            ->assertRedirect(route('cashier.index', $merchant->slug));

        // Earn 5 stamps on friend's pass -> unlocks 1 reward + triggers referral bonus (+1 stamp each)
        $earnRes = $this->postJson(route('cashier.earn', $merchant->slug), [
            'serial_number' => $friendPass->serial_number,
            'idempotency_key' => (string) Str::uuid(),
            'stamps_count' => 5,
            'purchase_amount' => 250,
        ]);

        $earnRes->assertOk()->assertJsonPath('referral_triggered', true);
        $referrerPass->refresh();
        $friendPass->refresh();

        $this->assertSame(1, $referrerPass->stamps_balance);
        $this->assertSame(1, $friendPass->available_rewards);
        $this->assertSame(1, $friendPass->stamps_balance);

        // Redeem reward
        $this->postJson(route('cashier.redeem', $merchant->slug), [
            'serial_number' => $friendPass->serial_number,
            'idempotency_key' => (string) Str::uuid(),
        ])->assertOk();

        $friendPass->refresh();
        $this->assertSame(0, $friendPass->available_rewards);
    }

    public function test_assigned_cashier_cannot_record_transactions_on_another_branch(): void
    {
        ['merchant' => $merchant, 'branch' => $branch, 'staff' => $staff] = $this->createMerchantWithProgram();
        $otherBranch = Branch::create([
            'merchant_id' => $merchant->id,
            'name' => 'فرع آخر',
            'latitude' => 30.1,
            'longitude' => 31.2,
            'geofence_radius' => 150,
            'relevant_text' => 'فرع آخر',
            'is_active' => true,
        ]);
        $staff->update(['branch_id' => $branch->id]);
        $pass = app(LoyaltyEngineService::class)->registerCustomerAndIssuePass($merchant, [
            'name' => 'عميل الفرع',
            'phone' => '01012349999',
        ]);

        $this->post(route('cashier.pin', $merchant->slug), ['pin' => '4321'])
            ->assertRedirect(route('cashier.index', $merchant->slug));

        $this->postJson(route('cashier.earn', $merchant->slug), [
            'serial_number' => $pass->serial_number,
            'idempotency_key' => (string) Str::uuid(),
            'branch_id' => $otherBranch->id,
            'stamps_count' => 1,
        ])->assertForbidden();

        $this->postJson(route('cashier.earn', $merchant->slug), [
            'serial_number' => $pass->serial_number,
            'idempotency_key' => (string) Str::uuid(),
            'branch_id' => $branch->id,
            'stamps_count' => 1,
        ])->assertOk();
    }

    public function test_cashier_can_scan_customer_card_url_and_only_access_passes_for_their_merchant(): void
    {
        ['merchant' => $merchant] = $this->createMerchantWithProgram('stamps');
        ['merchant' => $otherMerchant] = $this->createMerchantWithProgram('stamps');

        $this->post("/join/{$merchant->slug}", [
            'name' => 'عميل دورة كاملة',
            'phone' => '01012345000',
            'email' => 'customer@example.test',
        ])->assertRedirect();
        $pass = CustomerPass::where('merchant_id', $merchant->id)->firstOrFail();
        $otherPass = app(LoyaltyEngineService::class)->registerCustomerAndIssuePass($otherMerchant, [
            'name' => 'عميل محل آخر',
            'phone' => '01012345001',
        ]);

        $this->post(route('cashier.pin', $merchant->slug), ['pin' => '4321'])
            ->assertRedirect(route('cashier.index', $merchant->slug));

        $this->postJson(route('cashier.lookup', $merchant->slug), [
            'query' => route('public.card.show', $pass->public_token),
        ])->assertOk()
            ->assertJsonPath('pass.customer_name', 'عميل دورة كاملة')
            ->assertJsonPath('pass.serial_number', $pass->serial_number);

        $this->postJson(route('cashier.lookup', $merchant->slug), [
            'query' => route('public.card.show', $otherPass->public_token),
        ])->assertNotFound();

        $this->postJson(route('cashier.earn', $merchant->slug), [
            'serial_number' => $pass->serial_number,
            'idempotency_key' => (string) Str::uuid(),
            'stamps_count' => 1,
            'purchase_amount' => 100,
        ])->assertOk()
            ->assertJsonPath('pass.stamps_balance', 1);

        $pass->refresh();
        $this->assertSame(1, $pass->stamps_balance);
        $this->assertDatabaseHas('notification_logs', [
            'customer_pass_id' => $pass->id,
            'channel' => 'web_card',
            'title' => $merchant->name,
            'message' => $pass->latest_message,
            'status' => 'sent',
        ]);
    }

    public function test_birthday_weekly_and_winback_automations(): void
    {
        ['merchant' => $merchant] = $this->createMerchantWithProgram('stamps');
        $engine = app(LoyaltyEngineService::class);

        $birthdayPass = $engine->registerCustomerAndIssuePass($merchant, [
            'name' => 'صاحب العيد',
            'phone' => '01055550001',
            'birthday' => now()->format('Y-m-d'),
        ]);

        $inactivePass = $engine->registerCustomerAndIssuePass($merchant, [
            'name' => 'عميل غائب',
            'phone' => '01055550002',
            'birthday' => '1990-01-01',
        ]);
        $inactivePass->customer->update(['last_visit_at' => now()->subDays(45)]);

        $birthdayRule = Automation::create([
            'merchant_id' => $merchant->id,
            'name' => 'عيد ميلاد',
            'trigger_type' => 'birthday',
            'send_hour' => now()->hour,
            'days_offset' => 0,
            'message_template' => 'كل سنة وأنت طيب يا {name}!',
            'bonus_stamps' => 1,
            'is_active' => true,
        ]);

        $winBackRule = Automation::create([
            'merchant_id' => $merchant->id,
            'name' => 'استرجاع الغائبين',
            'trigger_type' => 'win_back',
            'send_hour' => now()->hour,
            'days_offset' => 30,
            'message_template' => 'وحشتنا يا {name} في {merchant}!',
            'is_active' => true,
        ]);

        $service = app(AutomationService::class);
        $bCount = $service->runAutomation($birthdayRule, now());
        $wCount = $service->runAutomation($winBackRule, now());

        $this->assertSame(1, $bCount);
        $this->assertSame(1, $wCount);
        $this->assertSame(1, $birthdayPass->fresh()->stamps_balance);

        // Re-running birthday same year must not double-grant
        $this->assertSame(0, $service->runAutomation($birthdayRule, now()));
        $this->assertSame(1, $birthdayPass->fresh()->stamps_balance);
        $this->assertGreaterThanOrEqual(2, NotificationLog::count());
    }

    public function test_merchant_owner_can_change_cashier_pin_with_confirmation(): void
    {
        ['owner' => $owner, 'staff' => $staff] = $this->createMerchantWithProgram();

        $this->actingAs($owner)
            ->put(route('merchant.staff.pin.update', $staff), [
                'pin' => '987654',
                'pin_confirmation' => '987654',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue($staff->fresh()->verifyPin('987654'));
        $this->assertFalse($staff->fresh()->verifyPin('4321'));
    }

    public function test_cashier_pin_is_unchanged_when_confirmation_does_not_match(): void
    {
        ['owner' => $owner, 'staff' => $staff] = $this->createMerchantWithProgram();

        $this->actingAs($owner)
            ->put(route('merchant.staff.pin.update', $staff), [
                'pin' => '987654',
                'pin_confirmation' => '111111',
            ])
            ->assertSessionHasErrors('pin');

        $this->assertTrue($staff->fresh()->verifyPin('4321'));
    }

    public function test_merchant_cannot_change_another_merchants_cashier_pin(): void
    {
        $firstMerchant = $this->createMerchantWithProgram();
        $secondMerchant = $this->createMerchantWithProgram();

        $this->actingAs($firstMerchant['owner'])
            ->put(route('merchant.staff.pin.update', $secondMerchant['staff']), [
                'pin' => '987654',
                'pin_confirmation' => '987654',
            ])
            ->assertForbidden();

        $this->assertTrue($secondMerchant['staff']->fresh()->verifyPin('4321'));
    }

    public function test_multi_tenant_isolation_and_super_admin_access(): void
    {
        $a = $this->createMerchantWithProgram();
        $b = $this->createMerchantWithProgram();

        // Merchant A cannot delete Merchant B's branch
        $this->actingAs($a['owner'])
            ->delete(route('merchant.branches.destroy', $b['branch']))
            ->assertStatus(403);

        // Merchant cannot access Super Admin dashboard
        $this->actingAs($a['owner'])
            ->get(route('admin.dashboard'))
            ->assertStatus(403);

        $admin = User::create([
            'name' => 'Super',
            'email' => 'super-'.uniqid().'@test.com',
            'password' => 'password',
            'role' => 'super_admin',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee($a['merchant']->name)
            ->assertSee($b['merchant']->name);
    }
}
