<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CustomerPass;
use App\Models\Merchant;
use App\Models\PassTransaction;
use App\Models\StaffMember;
use App\Services\Loyalty\IdempotencyKeyConflictException;
use App\Services\Loyalty\LoyaltyEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class CashierController extends Controller
{
    public function __construct(private LoyaltyEngineService $loyaltyEngine) {}

    public function index(Request $request, Merchant $merchant): View
    {
        $merchant->enforceExpiredSubscription();
        abort_unless($merchant->is_active, 404);
        $staff = $this->authenticatedStaff($request, $merchant);
        $branchesQuery = $merchant->branches()->where('is_active', true);
        if ($staff?->branch_id) {
            $branchesQuery->whereKey($staff->branch_id);
        }
        $branches = $branchesQuery->get();
        $program = $merchant->activeProgram()->first();
        $credentialedStaffCount = $merchant->staffMembers()
            ->where('is_active', true)
            ->whereNotNull('username')
            ->whereNotNull('password_hash')
            ->count();
        $hasActiveStaff = $merchant->staffMembers()->where('is_active', true)->exists();
        $recentTransactions = $staff
            ? PassTransaction::with(['pass.customer', 'branch'])
                ->where('merchant_id', $merchant->id)
                ->when($staff->branch_id, fn ($query, $branchId) => $query->where('branch_id', $branchId))
                ->latest()
                ->take(10)
                ->get()
            : collect();

        return view('cashier.scanner', [
            'merchant' => $merchant,
            'staff' => $staff,
            'branches' => $branches,
            'program' => $program,
            'recentTransactions' => $recentTransactions,
            'requiresStaffCredentials' => $credentialedStaffCount > 0,
            'hasActiveStaff' => $hasActiveStaff,
        ]);
    }

    public function verifyPin(Request $request, Merchant $merchant): RedirectResponse
    {
        $merchant->enforceExpiredSubscription();
        abort_unless($merchant->is_active, 404);

        $request->validate([
            'username' => ['nullable', 'string', 'max:100'],
            'password' => ['nullable', 'string', 'max:100'],
            'pin' => ['required', 'string', 'min:4', 'max:10'],
        ]);

        $staffMembers = $merchant->staffMembers()->where('is_active', true)->get();
        if ($staffMembers->isEmpty()) {
            return back()->withErrors(['pin' => 'لم يتم إعداد حسابات للكاشير بعد. تواصل مع مدير المتجر لإضافة الموظفين.']);
        }

        $username = trim((string) $request->input('username'));
        $password = (string) $request->input('password');
        $pin = (string) $request->input('pin');
        $key = 'cashier-login:'.$merchant->id.'|'.Str::lower($username ?: 'legacy').'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'pin' => 'تم حظر محاولات الدخول مؤقتًا بسبب كثرة المحاولات الخاطئة.',
            ]);
        }

        $matched = null;
        $mustChangePassword = $staffMembers->first(fn (StaffMember $staff) => $staff->must_change_password
            && $staff->username !== null
            && hash_equals(Str::lower($staff->username), Str::lower($username)));

        if ($mustChangePassword) {
            return back()->withErrors(['pin' => 'بيانات هذا الحساب قديمة. على مدير المتجر تحديث كلمة المرور قبل تسجيل الدخول.']);
        }

        $credentialsConfigured = $staffMembers->contains(
            fn (StaffMember $staff) => $staff->username !== null || $staff->password_hash !== null || $staff->must_change_password
        );
        $credentialedMembers = $staffMembers->filter(
            fn (StaffMember $staff) => ! $staff->must_change_password
                && $staff->username !== null
                && $staff->password_hash !== null
        );

        if ($credentialsConfigured) {
            $matched = $credentialedMembers->first(fn (StaffMember $staff) => hash_equals(Str::lower($staff->username), Str::lower($username))
                && $staff->verifyPassword($password)
                && $staff->verifyPin($pin)
            );
        } else {
            $matched = $staffMembers->first(fn (StaffMember $staff) => $staff->verifyPin($pin));
        }

        if (! $matched) {
            RateLimiter::hit($key, 60);

            return back()->withErrors(['pin' => 'رمز الـ PIN غير صحيح أو الموظف غير نشط.']);
        }

        RateLimiter::clear($key);
        $matched->update(['last_active_at' => now()]);
        $request->session()->regenerate();
        $request->session()->put("cashier_staff_{$merchant->id}", $matched->id);

        return redirect()->route('cashier.index', $merchant->slug);
    }

    public function logout(Request $request, Merchant $merchant): RedirectResponse
    {
        $request->session()->forget("cashier_staff_{$merchant->id}");

        return redirect()->route('cashier.index', $merchant->slug);
    }

    public function lookup(Request $request, Merchant $merchant): JsonResponse
    {
        $merchant->enforceExpiredSubscription();
        if (! $merchant->is_active) {
            return response()->json(['message' => 'حساب المتجر غير نشط حالياً.'], 403);
        }

        if (! $this->authenticatedStaff($request, $merchant)) {
            return response()->json(['message' => 'يرجى تسجيل الدخول برمز الكاشير أولاً.'], 401);
        }

        $query = trim((string) $request->input('query', ''));
        if ($query === '') {
            return response()->json(['message' => 'أدخل رقم الكارت أو رقم الموبايل.'], 422);
        }

        $publicToken = null;
        $cardPath = parse_url($query, PHP_URL_PATH);
        if (preg_match('/^[a-f0-9]{64}$/D', $query)) {
            $publicToken = $query;
        } elseif (is_string($cardPath) && preg_match('#(?:^|/)card/(?:[^/]+/)?([a-f0-9]{64})/?$#', $cardPath, $matches)) {
            $publicToken = $matches[1];
        }

        $passQuery = CustomerPass::with(['customer', 'program'])
            ->where('merchant_id', $merchant->id);

        if ($publicToken !== null) {
            $pass = (clone $passQuery)->where('public_token', $publicToken)->first();
        } elseif (preg_match('/^WP-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $query)) {
            $pass = (clone $passQuery)->where('serial_number', $query)->first();
        } else {
            $phone = app(LoyaltyEngineService::class)->normalizePhone($query);
            $phoneVariants = app(LoyaltyEngineService::class)->phoneVariants($query);
            $pass = (clone $passQuery)
                ->whereHas('customer', fn ($customer) => $customer
                    ->whereIn('phone', $phoneVariants)
                    ->orWhere('phone', $phone))
                ->first();
        }

        if (! $pass) {
            return response()->json(['message' => 'لم يتم العثور على كارت مطابق لهذا العميل.'], 404);
        }

        return response()->json([
            'pass' => [
                'id' => $pass->id,
                'serial_number' => $pass->serial_number,
                'customer_name' => $pass->customer->name,
                'customer_phone' => $pass->customer->phone,
                'total_visits' => $pass->customer->total_visits,
                'stamps_balance' => $pass->stamps_balance,
                'stamps_required' => $pass->program->stamps_required,
                'points_balance' => $pass->points_balance,
                'cashback_balance' => (float) $pass->cashback_balance,
                'tier_name' => $pass->tier_name,
                'available_rewards' => $pass->available_rewards,
                'program_type' => $pass->program->type,
                'reward_title' => $pass->program->reward_title,
                'balance_label' => $pass->balanceLabel(),
            ],
        ]);
    }

    public function earn(Request $request, Merchant $merchant): JsonResponse
    {
        $merchant->enforceExpiredSubscription();
        if (! $merchant->is_active) {
            return response()->json(['message' => 'حساب المتجر غير نشط حالياً.'], 403);
        }

        $staff = $this->authenticatedStaff($request, $merchant);
        if (! $staff) {
            return response()->json(['message' => 'يرجى تسجيل الدخول برمز الكاشير أولاً.'], 401);
        }

        $data = $request->validate([
            'serial_number' => ['required', 'string'],
            'idempotency_key' => ['required', 'uuid'],
            'purchase_amount' => ['nullable', 'numeric', 'min:0'],
            'stamps_count' => ['nullable', 'integer', 'min:1', 'max:20'],
            'branch_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $pass = CustomerPass::where('merchant_id', $merchant->id)
            ->where('serial_number', $data['serial_number'])
            ->firstOrFail();

        $branch = $this->authorizedBranch($merchant, $staff, $data['branch_id'] ?? null);

        try {
            $result = $this->loyaltyEngine->recordVisitAndEarn(
                $pass,
                purchaseAmount: (float) ($data['purchase_amount'] ?? 0),
                stampsCount: (int) ($data['stamps_count'] ?? 1),
                branch: $branch,
                staff: $staff,
                note: $data['note'] ?? null,
                idempotencyKey: $data['idempotency_key'],
            );
        } catch (IdempotencyKeyConflictException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        $pass->refresh()->load(['customer', 'program']);

        return response()->json([
            'message' => $result['duplicate']
                ? 'تم تسجيل هذه العملية من قبل؛ لم يتم إضافة الرصيد مرة أخرى.'
                : 'تم تسجيل الزيارة وتحديث الكارت بنجاح!',
            'referral_triggered' => $result['referral_triggered'],
            'pass' => [
                'serial_number' => $pass->serial_number,
                'stamps_balance' => $pass->stamps_balance,
                'points_balance' => $pass->points_balance,
                'cashback_balance' => (float) $pass->cashback_balance,
                'tier_name' => $pass->tier_name,
                'available_rewards' => $pass->available_rewards,
                'balance_label' => $pass->balanceLabel(),
            ],
        ]);
    }

    public function redeem(Request $request, Merchant $merchant): JsonResponse
    {
        $merchant->enforceExpiredSubscription();
        if (! $merchant->is_active) {
            return response()->json(['message' => 'حساب المتجر غير نشط حالياً.'], 403);
        }

        $staff = $this->authenticatedStaff($request, $merchant);
        if (! $staff) {
            return response()->json(['message' => 'يرجى تسجيل الدخول برمز الكاشير أولاً.'], 401);
        }

        $data = $request->validate([
            'serial_number' => ['required', 'string'],
            'idempotency_key' => ['required', 'uuid'],
            'cashback_amount' => ['nullable', 'numeric', 'min:0.01'],
            'branch_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $pass = CustomerPass::where('merchant_id', $merchant->id)
            ->where('serial_number', $data['serial_number'])
            ->firstOrFail();

        $branch = $this->authorizedBranch($merchant, $staff, $data['branch_id'] ?? null);

        try {
            $transaction = $this->loyaltyEngine->redeemReward(
                $pass,
                branch: $branch,
                staff: $staff,
                cashbackAmount: isset($data['cashback_amount']) ? (float) $data['cashback_amount'] : null,
                note: $data['note'] ?? null,
                idempotencyKey: $data['idempotency_key'],
            );
        } catch (IdempotencyKeyConflictException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $pass->refresh()->load(['customer', 'program']);

        return response()->json([
            'message' => $transaction->getAttribute('idempotent_replay')
                ? 'تم تأكيد العملية السابقة؛ لم يتم صرف المكافأة مرة أخرى.'
                : 'تم صرف المكافأة بنجاح!',
            'pass' => [
                'serial_number' => $pass->serial_number,
                'stamps_balance' => $pass->stamps_balance,
                'points_balance' => $pass->points_balance,
                'cashback_balance' => (float) $pass->cashback_balance,
                'tier_name' => $pass->tier_name,
                'available_rewards' => $pass->available_rewards,
                'balance_label' => $pass->balanceLabel(),
            ],
        ]);
    }

    private function authorizedBranch(Merchant $merchant, StaffMember $staff, ?int $requestedBranchId): ?Branch
    {
        $branchId = $staff->branch_id ?? $requestedBranchId;
        if (! $branchId) {
            return null;
        }

        if ($staff->branch_id && $requestedBranchId && (int) $requestedBranchId !== (int) $staff->branch_id) {
            abort(403, 'لا تملك صلاحية تسجيل عمليات على فرع آخر.');
        }

        $branch = Branch::where('merchant_id', $merchant->id)
            ->where('is_active', true)
            ->find($branchId);

        abort_unless($branch, 404, 'الفرع غير متاح لهذا المكان.');

        return $branch;
    }

    private function authenticatedStaff(Request $request, Merchant $merchant): ?StaffMember
    {
        $staffId = $request->session()->get("cashier_staff_{$merchant->id}");
        if (! $staffId) {
            return null;
        }

        return StaffMember::where('merchant_id', $merchant->id)
            ->where('is_active', true)
            ->find($staffId);
    }
}
