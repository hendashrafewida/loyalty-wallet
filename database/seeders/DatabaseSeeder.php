<?php

namespace Database\Seeders;

use App\Models\Automation;
use App\Models\Branch;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\Loyalty\LoyaltyEngineService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $starter = Plan::updateOrCreate(['slug' => 'starter'], [
            'name' => 'البداية',
            'price_monthly' => 1499,
            'currency' => 'EGP',
            'max_branches' => 1,
            'max_customers' => 500,
            'max_monthly_pushes' => 2000,
            'allows_custom_branding' => true,
            'allows_automations' => true,
            'allows_referrals' => true,
            'is_active' => true,
        ]);

        $pro = Plan::updateOrCreate(['slug' => 'pro'], [
            'name' => 'باقه النمو',
            'price_monthly' => 2999,
            'currency' => 'EGP',
            'max_branches' => 3,
            'max_customers' => 5000,
            'max_monthly_pushes' => 20000,
            'allows_custom_branding' => true,
            'allows_automations' => true,
            'allows_referrals' => true,
            'is_active' => true,
        ]);

        $enterprise = Plan::updateOrCreate(['slug' => 'enterprise'], [
            'name' => 'باقه الاعمال',
            'price_monthly' => 4999,
            'currency' => 'EGP',
            'max_branches' => 10,
            'max_customers' => 50000,
            'max_monthly_pushes' => 100000,
            'allows_custom_branding' => true,
            'allows_automations' => true,
            'allows_referrals' => true,
            'is_active' => true,
        ]);

        // Super Admin
        User::firstOrCreate(['email' => 'admin@walaapass.test'], [
            'name' => 'مدير المنصة',
            'password' => 'password',
            'role' => 'super_admin',
        ]);

        // Merchant 1: Arabica Cafe (Stamps)
        $cafe = Merchant::firstOrCreate(['slug' => 'arabica-cafe'], [
            'plan_id' => $pro->id,
            'name' => 'كافيه أرابيكا',
            'category' => 'cafe',
            'phone' => '01011223344',
            'email' => 'owner@arabica.test',
            'google_review_url' => 'https://maps.google.com/?q=Arabica+Cafe',
            'subscription_status' => 'active',
            'subscription_started_at' => now(),
            'subscription_renews_at' => now()->addMonth(),
            'wallet_mode' => 'sandbox',
            'is_active' => true,
        ]);
        $cafe->update(['is_featured_demo' => true]);

        User::firstOrCreate(['email' => 'owner@arabica.test'], [
            'name' => 'أحمد محمود',
            'password' => 'password',
            'role' => 'merchant_owner',
            'merchant_id' => $cafe->id,
            'phone' => '01011223344',
        ]);

        $cafeBranch1 = Branch::firstOrCreate([
            'merchant_id' => $cafe->id,
            'name' => 'فرع الزمالك',
        ], [
            'address' => '26 شارع البرازيل، الزمالك، القاهرة',
            'phone' => '01011223344',
            'latitude' => 30.0609000,
            'longitude' => 31.2197000,
            'geofence_radius' => 150,
            'relevant_text' => 'أهلاً بك بجانب كافيه أرابيكا الزمالك! ☕ قهوتك المفضلة في انتظارك.',
            'is_active' => true,
        ]);

        Branch::firstOrCreate([
            'merchant_id' => $cafe->id,
            'name' => 'فرع المعادي',
        ], [
            'address' => 'شارع 9، المعادي، القاهرة',
            'phone' => '01099887766',
            'latitude' => 29.9602000,
            'longitude' => 31.2569000,
            'geofence_radius' => 200,
            'relevant_text' => 'أنت قريب من أرابيكا المعادي! مرّر كارتك واجمع ختماً ☕',
            'is_active' => true,
        ]);

        LoyaltyProgram::firstOrCreate([
            'merchant_id' => $cafe->id,
            'name' => 'كارت قهوة أرابيكا',
        ], [
            'type' => 'stamps',
            'stamps_required' => 6,
            'stamp_icon' => 'coffee',
            'reward_title' => 'مشروب مجاني من اختيارك',
            'bg_color' => '#2A1B12',
            'fg_color' => '#FFF8F0',
            'label_color' => '#F3C68F',
            'promo_headline' => 'اشترِ 5 مشروبات والسادس علينا!',
            'terms_text' => 'يُحتسب ختم واحد لكل مشروب ساخن أو بارد.',
            'referral_enabled' => true,
            'referral_referrer_bonus' => 1,
            'referral_friend_bonus' => 1,
            'show_google_review' => true,
        ]);

        $cafeStaff = StaffMember::firstOrCreate([
            'merchant_id' => $cafe->id,
            'name' => 'كاشير الزمالك',
        ], [
            'branch_id' => $cafeBranch1->id,
            'pin_hash' => Hash::make('1234'),
            'role' => 'cashier',
            'is_active' => true,
        ]);

        Automation::firstOrCreate([
            'merchant_id' => $cafe->id,
            'name' => 'عرض الخميس الأسبوعي',
        ], [
            'trigger_type' => 'weekly_schedule',
            'day_of_week' => 4,
            'send_hour' => 16,
            'days_offset' => 0,
            'message_template' => 'ويك إند سعيد يا {name}! ☕ خصم 20% على الكروسان مع قهوتك اليوم في {merchant}.',
            'is_active' => true,
        ]);

        Automation::firstOrCreate([
            'merchant_id' => $cafe->id,
            'name' => 'هدية عيد الميلاد',
        ], [
            'trigger_type' => 'birthday',
            'send_hour' => 10,
            'days_offset' => 0,
            'message_template' => 'كل سنة وأنت طيب يا {name}! 🎂 أضفنا لك ختم هدية في كارتك من {merchant}.',
            'bonus_stamps' => 1,
            'is_active' => true,
        ]);

        Automation::firstOrCreate([
            'merchant_id' => $cafe->id,
            'name' => 'استرجاع العملاء الغائبين (30 يوم)',
        ], [
            'trigger_type' => 'win_back',
            'send_hour' => 14,
            'days_offset' => 30,
            'message_template' => 'وحشتنا يا {name}! ❤️ تعال {merchant} هذا الأسبوع وباقي لك {remaining} على {reward}.',
            'is_active' => true,
        ]);

        // Merchant 2: Burger Station (Points)
        $burger = Merchant::firstOrCreate(['slug' => 'burger-station'], [
            'plan_id' => $enterprise->id,
            'name' => 'برجر ستيشن',
            'category' => 'restaurant',
            'phone' => '01233445566',
            'email' => 'owner@burgerstation.test',
            'google_review_url' => 'https://maps.google.com/?q=Burger+Station',
            'subscription_status' => 'active',
            'subscription_started_at' => now(),
            'subscription_renews_at' => now()->addMonth(),
            'wallet_mode' => 'sandbox',
            'is_active' => true,
        ]);
        $burger->update(['is_featured_demo' => true]);

        User::firstOrCreate(['email' => 'owner@burgerstation.test'], [
            'name' => 'خالد سمير',
            'password' => 'password',
            'role' => 'merchant_owner',
            'merchant_id' => $burger->id,
            'phone' => '01233445566',
        ]);

        Branch::firstOrCreate([
            'merchant_id' => $burger->id,
            'name' => 'فرع مدينة نصر',
        ], [
            'address' => 'شارع عباس العقاد، مدينة نصر',
            'phone' => '01233445566',
            'latitude' => 30.0561000,
            'longitude' => 31.3301000,
            'geofence_radius' => 180,
            'relevant_text' => 'جوعان؟ أنت قريب من برجر ستيشن 🍔 استبدل نقاطك الآن!',
            'is_active' => true,
        ]);

        LoyaltyProgram::firstOrCreate([
            'merchant_id' => $burger->id,
            'name' => 'نادي عشاق البرجر',
        ], [
            'type' => 'points',
            'currency_unit' => 10,
            'points_per_unit' => 1,
            'reward_points_cost' => 100,
            'reward_title' => 'وجبة سبيشال برجر مجانية',
            'bg_color' => '#7C2D12',
            'fg_color' => '#FFFFFF',
            'label_color' => '#FED7AA',
            'promo_headline' => 'اكسب نقطة مع كل 10 جنيه في فاتورتك!',
            'referral_enabled' => true,
            'referral_referrer_bonus' => 25,
            'referral_friend_bonus' => 25,
        ]);

        StaffMember::firstOrCreate([
            'merchant_id' => $burger->id,
            'name' => 'كاشير عباس العقاد',
        ], [
            'pin_hash' => Hash::make('1234'),
            'role' => 'cashier',
            'is_active' => true,
        ]);

        // Merchant 3: Gift Shop (Featured retail demo)
        $giftShop = Merchant::updateOrCreate(['slug' => 'gift-house'], [
            'plan_id' => $starter->id,
            'name' => 'بيت الهدايا',
            'category' => 'retail',
            'phone' => '01055667788',
            'email' => 'owner@gift-house.test',
            'subscription_status' => 'active',
            'subscription_started_at' => now(),
            'subscription_renews_at' => now()->addMonth(),
            'wallet_mode' => 'sandbox',
            'is_active' => true,
            'is_featured_demo' => true,
        ]);

        User::firstOrCreate(['email' => 'owner@gift-house.test'], [
            'name' => 'إدارة بيت الهدايا',
            'password' => 'password',
            'role' => 'merchant_owner',
            'merchant_id' => $giftShop->id,
            'phone' => '01055667788',
        ]);

        Branch::firstOrCreate([
            'merchant_id' => $giftShop->id,
            'name' => 'فرع الهدايا الرئيسي',
        ], [
            'address' => 'المحل الرئيسي',
            'phone' => '01055667788',
            'latitude' => 30.0444000,
            'longitude' => 31.2357000,
            'geofence_radius' => 150,
            'relevant_text' => 'أنت قريب من بيت الهدايا! مرّر كارتك واكسب مكافآت 🎁',
            'is_active' => true,
        ]);

        LoyaltyProgram::updateOrCreate([
            'merchant_id' => $giftShop->id,
        ], [
            'name' => 'نادي هدايا',
            'type' => 'stamps',
            'is_active' => true,
            'stamps_required' => 10,
            'stamp_icon' => 'gift',
            'reward_title' => 'هدية مجانية من اختيارك',
            'bg_color' => '#831843',
            'fg_color' => '#FFFFFF',
            'label_color' => '#FBCFE8',
            'promo_headline' => 'اجمع 10 أختام واختر هدية مجانية!',
            'referral_enabled' => true,
        ]);

        StaffMember::firstOrCreate([
            'merchant_id' => $giftShop->id,
            'name' => 'كاشير بيت الهدايا',
        ], [
            'pin_hash' => Hash::make('1234'),
            'role' => 'cashier',
            'is_active' => true,
        ]);

        // Demo customers for Arabica Cafe
        if ($cafe->customers()->count() === 0) {
            $engine = app(LoyaltyEngineService::class);
            $pass1 = $engine->registerCustomerAndIssuePass($cafe, [
                'name' => 'سارة علي',
                'phone' => '01090000001',
                'birthday' => now()->format('Y-m-d'),
            ]);
            $engine->recordVisitAndEarn($pass1, 95, 4, $cafeBranch1, $cafeStaff);

            $pass2 = $engine->registerCustomerAndIssuePass($cafe, [
                'name' => 'محمد طارق',
                'phone' => '01090000002',
                'birthday' => '1995-05-14',
            ], $pass1->customer->referral_code);
            $engine->recordVisitAndEarn($pass2, 120, 1, $cafeBranch1, $cafeStaff);
        }
    }
}
