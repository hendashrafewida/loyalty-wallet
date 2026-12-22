<?php

namespace Tests\Feature;

use App\Mail\CustomerEmailOtp;
use App\Models\CustomerLoginCode;
use App\Models\CustomerPass;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\Plan;
use App\Services\Loyalty\LoyaltyEngineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CustomerAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createPassForEmail(string $email): CustomerPass
    {
        $plan = Plan::create([
            'name' => 'Starter',
            'slug' => 'starter-'.uniqid(),
        ]);
        $merchant = Merchant::create([
            'plan_id' => $plan->id,
            'name' => 'متجر تجريبي',
            'slug' => 'customer-access-'.uniqid(),
            'subscription_status' => 'active',
            'subscription_renews_at' => now()->addMonth(),
            'is_active' => true,
        ]);
        LoyaltyProgram::create([
            'merchant_id' => $merchant->id,
            'name' => 'برنامج الأختام',
            'type' => 'stamps',
            'is_active' => true,
        ]);

        return app(LoyaltyEngineService::class)->registerCustomerAndIssuePass($merchant, [
            'name' => 'عميلة WalaaPass',
            'phone' => '01012345678',
            'email' => $email,
        ]);
    }

    public function test_customer_can_verify_email_and_view_personal_named_card_link(): void
    {
        Mail::fake();
        $pass = $this->createPassForEmail('customer@example.test');

        $this->get(route('customer.cards'))
            ->assertRedirect(route('customer.login'));

        $this->post(route('customer.login.code'), ['email' => 'CUSTOMER@example.test'])
            ->assertRedirect(route('customer.verify'))
            ->assertSessionHas('pending_customer_email', 'customer@example.test');

        $code = '';
        Mail::assertSent(CustomerEmailOtp::class, function (CustomerEmailOtp $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $this->post(route('customer.verify.post'), ['code' => $code])
            ->assertRedirect(route('customer.cards'));

        $this->assertNotNull($pass->customer->fresh()->email_verified_at);
        $this->assertNotNull(CustomerLoginCode::where('email', 'customer@example.test')->firstOrFail()->consumed_at);

        $this->get(route('customer.cards'))
            ->assertOk()
            ->assertSee('عميلة WalaaPass')
            ->assertSee($pass->publicCardUrl());
        $this->get($pass->publicCardUrl())
            ->assertOk()
            ->assertSee('عميلة WalaaPass');
    }

    public function test_invalid_email_code_does_not_authenticate_the_customer(): void
    {
        Mail::fake();
        $pass = $this->createPassForEmail('customer@example.test');

        $this->post(route('customer.login.code'), ['email' => 'customer@example.test'])
            ->assertRedirect(route('customer.verify'));
        $this->post(route('customer.verify.post'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertNull($pass->customer->fresh()->email_verified_at);
        $this->assertGuest('web');
        $this->get(route('customer.cards'))
            ->assertRedirect(route('customer.login'));
    }

    public function test_unknown_email_receives_the_same_response_without_sending_a_code(): void
    {
        Mail::fake();

        $this->post(route('customer.login.code'), ['email' => 'unknown@example.test'])
            ->assertRedirect(route('customer.verify'))
            ->assertSessionHas('status', 'إذا كان البريد مرتبطًا بكارت ولاء، سيصلك رمز تحقق صالح لمدة 10 دقائق.');

        Mail::assertNothingSent();
        $this->assertDatabaseCount('customer_login_codes', 0);
    }

    public function test_expired_email_code_cannot_authenticate_the_customer(): void
    {
        Mail::fake();
        $pass = $this->createPassForEmail('customer@example.test');

        $this->post(route('customer.login.code'), ['email' => 'customer@example.test']);
        CustomerLoginCode::query()->update(['expires_at' => now()->subMinute()]);

        $code = '';
        Mail::assertSent(CustomerEmailOtp::class, function (CustomerEmailOtp $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        $this->post(route('customer.verify.post'), ['code' => $code])
            ->assertSessionHasErrors('code');
        $this->assertNull($pass->customer->fresh()->email_verified_at);
    }
}
