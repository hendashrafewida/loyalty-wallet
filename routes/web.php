<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Cashier\CashierController;
use App\Http\Controllers\Merchant\AutomationController;
use App\Http\Controllers\Merchant\BranchController;
use App\Http\Controllers\Merchant\CardDesignerController;
use App\Http\Controllers\Merchant\CustomerController;
use App\Http\Controllers\Merchant\MerchantDashboardController;
use App\Http\Controllers\Merchant\SettingsController;
use App\Http\Controllers\Merchant\StaffController;
use App\Http\Controllers\Public\CustomerAccessController;
use App\Http\Controllers\Public\OnboardingController;
use App\Http\Controllers\Public\WalletCardController;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\Plan;
use Illuminate\Support\Facades\Route;

// Public SaaS Landing Page
Route::get('/', function () {
    $plans = Plan::where('is_active', true)->orderBy('price_monthly')->get();
    $demoMerchants = Merchant::with('activeProgram')
        ->where('is_active', true)
        ->where('is_featured_demo', true)
        ->take(3)
        ->get();
    $demoCustomers = Customer::with('merchant')
        ->where('show_in_demo', true)
        ->latest('last_visit_at')
        ->take(6)
        ->get();

    return view('welcome', compact('plans', 'demoMerchants', 'demoCustomers'));
})->name('home');

// Auth
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.post');
    Route::get('/{merchant:slug}/login', [AuthController::class, 'showMerchantLogin'])->name('merchant.login');
    Route::post('/{merchant:slug}/login', [AuthController::class, 'merchantLogin'])->name('merchant.login.post');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Customer email verification and personal wallet links
Route::get('/customer/login', [CustomerAccessController::class, 'login'])->name('customer.login');
Route::post('/customer/login/code', [CustomerAccessController::class, 'sendCode'])->name('customer.login.code');
Route::get('/customer/verify', fn () => view('customer.verify'))->name('customer.verify');
Route::post('/customer/verify', [CustomerAccessController::class, 'verifyCode'])->name('customer.verify.post');
Route::get('/customer/cards', [CustomerAccessController::class, 'cards'])
    ->middleware('customer.access')
    ->name('customer.cards');
Route::post('/customer/logout', [CustomerAccessController::class, 'logout'])->name('customer.logout');

Route::get('/{merchant:slug}/dashboard', [MerchantDashboardController::class, 'index'])
    ->middleware(['auth', 'role:merchant_owner,merchant_manager'])
    ->name('tenant.dashboard');

// Public Customer QR Onboarding & Wallet Card Delivery (No App Needed)
Route::get('/wallet/assets/merchant/{merchant:slug}/logo-{size}.png', [WalletCardController::class, 'merchantLogoPng'])
    ->whereIn('size', ['192', '256', '512'])
    ->name('public.wallet.merchant-logo');
Route::get('/join/{merchant:slug}', [OnboardingController::class, 'show'])->name('public.join');
Route::post('/join/{merchant:slug}', [OnboardingController::class, 'store'])->name('public.join.store');
Route::get('/card/{serial}/apple.pkpass', [WalletCardController::class, 'downloadApplePass'])->name('public.card.apple');
Route::get('/card/{serial}/google', [WalletCardController::class, 'saveToGoogleWallet'])->name('public.card.google');
Route::get('/card/{serial}/manifest.webmanifest', [WalletCardController::class, 'webManifest'])->name('public.card.manifest');
Route::get('/card/{customerSlug}/{serial}', [WalletCardController::class, 'showNamed'])->name('public.card.named');
Route::get('/card/{serial}', [WalletCardController::class, 'show'])->name('public.card.show');

// Cashier Web Scanner (PIN Protected per Merchant)
Route::prefix('cashier/{merchant:slug}')->name('cashier.')->group(function () {
    Route::get('/', [CashierController::class, 'index'])->name('index');
    Route::post('/pin', [CashierController::class, 'verifyPin'])->name('pin');
    Route::post('/logout', [CashierController::class, 'logout'])->name('logout');
    Route::post('/lookup', [CashierController::class, 'lookup'])->name('lookup');
    Route::post('/earn', [CashierController::class, 'earn'])->name('earn');
    Route::post('/redeem', [CashierController::class, 'redeem'])->name('redeem');
});

// Merchant Dashboard (Multi-Tenant Scoped)
Route::prefix('merchant')->name('merchant.')->middleware(['auth', 'role:merchant_owner,merchant_manager'])->group(function () {
    Route::get('/', [MerchantDashboardController::class, 'index'])->name('dashboard');
    Route::get('/standee', [MerchantDashboardController::class, 'standee'])->name('standee');

    Route::get('/designer', [CardDesignerController::class, 'edit'])->name('designer.edit');
    Route::post('/designer', [CardDesignerController::class, 'update'])->name('designer.update');

    Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
    Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
    Route::put('/branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
    Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])->name('branches.destroy');

    Route::get('/automations', [AutomationController::class, 'index'])->name('automations.index');
    Route::post('/automations', [AutomationController::class, 'store'])->name('automations.store');
    Route::post('/automations/{automation}/toggle', [AutomationController::class, 'toggle'])->name('automations.toggle');
    Route::post('/automations/{automation}/run', [AutomationController::class, 'runNow'])->name('automations.run');
    Route::delete('/automations/{automation}', [AutomationController::class, 'destroy'])->name('automations.destroy');
    Route::post('/broadcast', [AutomationController::class, 'broadcast'])->name('broadcast');

    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/customers/export', [CustomerController::class, 'exportCsv'])->name('customers.export');
    Route::put('/customers/{customer}/email', [CustomerController::class, 'updateEmail'])->name('customers.email.update');

    Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
    Route::post('/staff', [StaffController::class, 'store'])->name('staff.store');
    Route::put('/staff/{staffMember}/credentials', [StaffController::class, 'updateCredentials'])->name('staff.credentials.update');
    Route::put('/staff/{staffMember}/pin', [StaffController::class, 'updatePin'])->name('staff.pin.update');
    Route::post('/staff/{staffMember}/toggle', [StaffController::class, 'toggle'])->name('staff.toggle');

    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');
});

// Super Admin SaaS Dashboard
Route::prefix('admin')->name('admin.')->middleware(['auth', 'role:super_admin'])->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::post('/merchants', [AdminDashboardController::class, 'storeMerchant'])->name('merchants.store');
    Route::post('/plans', [AdminDashboardController::class, 'storePlan'])->name('plans.store');
    Route::put('/merchants/{merchant}', [AdminDashboardController::class, 'updateMerchantSubscription'])->name('merchants.update');
    Route::post('/customers/{customer}/demo-visibility', [AdminDashboardController::class, 'updateCustomerDemoVisibility'])->name('customers.demo-visibility');
});
