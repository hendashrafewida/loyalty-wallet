<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->decimal('price_monthly', 10, 2)->default(0);
            $table->string('currency', 10)->default('EGP');
            $table->unsignedInteger('max_branches')->default(1);
            $table->unsignedInteger('max_customers')->default(500);
            $table->unsignedInteger('max_monthly_pushes')->default(2000);
            $table->boolean('allows_custom_branding')->default(true);
            $table->boolean('allows_automations')->default(true);
            $table->boolean('allows_referrals')->default(true);
            $table->boolean('is_active')->default(true);
            $table->json('features')->nullable();
            $table->timestamps();
        });

        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('category', 40)->default('cafe'); // cafe, restaurant, retail, salon, other
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('google_review_url')->nullable();
            $table->string('subscription_status', 30)->default('active'); // active, trial, suspended
            $table->timestamp('trial_ends_at')->nullable();
            $table->string('wallet_mode', 20)->default('sandbox'); // sandbox, production
            $table->string('apple_pass_type_id')->nullable();
            $table->string('apple_team_id', 30)->nullable();
            $table->string('apple_cert_path')->nullable();
            $table->text('apple_cert_password')->nullable();
            $table->string('apple_wwdr_path')->nullable();
            $table->string('google_issuer_id', 64)->nullable();
            $table->string('google_class_id', 120)->nullable();
            $table->string('google_service_account_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 30)->default('merchant_owner')->after('email'); // super_admin, merchant_owner, merchant_manager
            $table->foreignId('merchant_id')->nullable()->after('role')->constrained('merchants')->nullOnDelete();
            $table->string('phone', 40)->nullable()->after('merchant_id');
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone', 40)->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('geofence_radius')->default(150);
            $table->string('relevant_text', 255);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('loyalty_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 30)->default('stamps'); // stamps, points, cashback, membership
            $table->boolean('is_active')->default(true);

            // Stamps config
            $table->unsignedInteger('stamps_required')->default(6);
            $table->string('stamp_icon', 30)->default('coffee');
            $table->string('reward_title')->default('مشروب مجاني');

            // Points config
            $table->decimal('currency_unit', 10, 2)->default(10.00);
            $table->unsignedInteger('points_per_unit')->default(1);
            $table->unsignedInteger('reward_points_cost')->default(100);
            $table->unsignedInteger('points_expiry_days')->nullable();

            // Cashback config
            $table->decimal('cashback_percent', 5, 2)->default(5.00);
            $table->decimal('min_redeem_amount', 10, 2)->default(10.00);

            // Membership Tiers JSON
            $table->json('tiers')->nullable();

            // Referral config
            $table->boolean('referral_enabled')->default(true);
            $table->unsignedInteger('referral_referrer_bonus')->default(1);
            $table->unsignedInteger('referral_friend_bonus')->default(1);

            // Card Design
            $table->string('bg_color', 20)->default('#1E1B4B');
            $table->string('fg_color', 20)->default('#FFFFFF');
            $table->string('label_color', 20)->default('#C7D2FE');
            $table->string('strip_image_path')->nullable();
            $table->string('description')->nullable();
            $table->string('promo_headline')->nullable();
            $table->text('terms_text')->nullable();
            $table->boolean('show_google_review')->default(true);

            $table->timestamps();
        });

        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('name');
            $table->string('pin_hash');
            $table->string('role', 30)->default('cashier'); // cashier, supervisor
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 40);
            $table->string('email')->nullable();
            $table->date('birthday')->nullable();
            $table->string('referral_code', 24)->unique();
            $table->foreignId('referred_by_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->timestamp('referral_rewarded_at')->nullable();
            $table->unsignedInteger('total_visits')->default(0);
            $table->decimal('total_spent', 10, 2)->default(0);
            $table->timestamp('last_visit_at')->nullable();
            $table->timestamps();

            $table->unique(['merchant_id', 'phone']);
        });

        Schema::create('customer_passes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->foreignId('loyalty_program_id')->constrained('loyalty_programs')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('serial_number', 64)->unique();
            $table->string('authentication_token', 64);

            $table->unsignedInteger('stamps_balance')->default(0);
            $table->unsignedInteger('points_balance')->default(0);
            $table->decimal('cashback_balance', 10, 2)->default(0);
            $table->unsignedInteger('lifetime_points')->default(0);
            $table->string('tier_name', 50)->default('برونزي');
            $table->unsignedInteger('available_rewards')->default(0);

            $table->string('wallet_platform', 20)->nullable(); // apple, google, web
            $table->timestamp('apple_registered_at')->nullable();
            $table->string('google_object_id', 160)->nullable();
            $table->text('latest_message')->nullable();
            $table->timestamp('latest_message_at')->nullable();
            $table->string('last_updated_tag', 40);
            $table->unsignedInteger('google_daily_push_count')->default(0);
            $table->date('google_daily_push_date')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['loyalty_program_id', 'customer_id']);
        });

        Schema::create('apple_device_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_pass_id')->constrained('customer_passes')->cascadeOnDelete();
            $table->string('device_library_identifier', 120);
            $table->string('push_token', 255);
            $table->string('pass_type_identifier', 120);
            $table->string('serial_number', 64);
            $table->timestamps();

            $table->unique(['device_library_identifier', 'pass_type_identifier', 'serial_number'], 'apple_reg_unique');
        });

        Schema::create('pass_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->foreignId('customer_pass_id')->constrained('customer_passes')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('staff_member_id')->nullable()->constrained('staff_members')->nullOnDelete();
            $table->string('type', 40); // earn_stamp, earn_points, earn_cashback, redeem_reward, birthday_bonus, referral_bonus, manual_adjust
            $table->decimal('purchase_amount', 10, 2)->default(0);
            $table->integer('stamps_delta')->default(0);
            $table->integer('points_delta')->default(0);
            $table->decimal('cashback_delta', 10, 2)->default(0);
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('automations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->string('name');
            $table->string('trigger_type', 40); // weekly_schedule, birthday, win_back, near_reward, points_expiring
            $table->boolean('is_active')->default(true);
            $table->unsignedTinyInteger('day_of_week')->nullable(); // 0=Sunday .. 6=Saturday
            $table->unsignedTinyInteger('send_hour')->default(16);
            $table->integer('days_offset')->default(0); // e.g. -3 before birthday, 30 days inactive
            $table->text('message_template');
            $table->unsignedInteger('bonus_stamps')->default(0);
            $table->unsignedInteger('bonus_points')->default(0);
            $table->decimal('bonus_cashback', 10, 2)->default(0);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->foreignId('customer_pass_id')->nullable()->constrained('customer_passes')->nullOnDelete();
            $table->foreignId('automation_id')->nullable()->constrained('automations')->nullOnDelete();
            $table->string('channel', 30); // apple_apns, google_wallet, web_card
            $table->string('title')->nullable();
            $table->text('message');
            $table->string('status', 30)->default('sent'); // sent, sandbox, rate_limited, failed
            $table->text('response_payload')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('automations');
        Schema::dropIfExists('pass_transactions');
        Schema::dropIfExists('apple_device_registrations');
        Schema::dropIfExists('customer_passes');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('staff_members');
        Schema::dropIfExists('loyalty_programs');
        Schema::dropIfExists('branches');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merchant_id');
            $table->dropColumn(['role', 'phone']);
        });

        Schema::dropIfExists('merchants');
        Schema::dropIfExists('plans');
    }
};
