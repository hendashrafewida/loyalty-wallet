<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CustomerPass;
use App\Models\Merchant;
use App\Services\Wallet\ApplePushService;
use App\Services\Wallet\GoogleWalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function __construct(
        private ApplePushService $applePush,
        private GoogleWalletService $googleWallet,
    ) {}

    public function index(Request $request): View
    {
        $merchant = $request->user()->merchant()->with(['plan', 'branches'])->firstOrFail();

        return view('merchant.branches', [
            'merchant' => $merchant,
            'branches' => $merchant->branches,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $merchant = $request->user()->merchant()->with('plan')->firstOrFail();

        if ($merchant->branches()->count() >= $merchant->plan->max_branches) {
            return back()->withErrors(['limit' => "وصلت للحد الأقصى للفروع في باقتك ({$merchant->plan->max_branches} فرع). يرجى الترقية لإضافة فروع أخرى."]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'geofence_radius' => ['required', 'integer', 'min:50', 'max:2000'],
            'relevant_text' => ['required', 'string', 'max:255'],
        ]);

        $merchant->branches()->create($data);

        return $this->branchChangeResponse(
            'تم إضافة الفرع وربطه بتنبيهات الموقع.',
            $this->refreshWalletLocations($merchant)
        );
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        abort_unless($branch->merchant_id === $request->user()->merchant_id, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'geofence_radius' => ['required', 'integer', 'min:50', 'max:2000'],
            'relevant_text' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['is_active'] = $request->boolean('is_active', true);
        $branch->update($data);

        return $this->branchChangeResponse(
            'تم تحديث بيانات الفرع.',
            $this->refreshWalletLocations($branch->merchant)
        );
    }

    public function destroy(Request $request, Branch $branch): RedirectResponse
    {
        abort_unless($branch->merchant_id === $request->user()->merchant_id, 403);
        $merchant = $branch->merchant;
        $branch->delete();

        return $this->branchChangeResponse(
            'تم حذف الفرع.',
            $this->refreshWalletLocations($merchant)
        );
    }

    /**
     * @return array{apple_pending: int, apple_failed: int, google: array{updated: int, failed: int, skipped: bool, reason: ?string}}
     */
    private function refreshWalletLocations(Merchant $merchant): array
    {
        $applePasses = $merchant->passes()
            ->whereHas('appleRegistrations')
            ->with('appleRegistrations')
            ->get();
        $applePending = 0;
        $appleFailed = 0;

        if (! $merchant->hasAppleProductionCredentials()) {
            $applePending = $applePasses->sum(fn (CustomerPass $pass): int => $pass->appleRegistrations->count());
        } else {
            foreach ($applePasses as $pass) {
                $pass->touchUpdateTag();
                $pass->save();

                $expectedPushes = $pass->appleRegistrations->count();
                $sentPushes = $this->applePush->sendPassUpdatePush($pass, 'تم تحديث مواقع الفروع.');
                $appleFailed += max(0, $expectedPushes - $sentPushes);
            }
        }

        return [
            'apple_pending' => $applePending,
            'apple_failed' => $appleFailed,
            'google' => $this->googleWallet->refreshMerchantLocations($merchant),
        ];
    }

    /**
     * @param  array{apple_pending: int, apple_failed: int, google: array{updated: int, failed: int, skipped: bool, reason: ?string}}  $sync
     */
    private function branchChangeResponse(string $message, array $sync): RedirectResponse
    {
        $responseMessages = ['success' => $message];
        $googleNeedsSetup = $sync['google']['reason'] === 'credentials_missing';
        $syncFailed = $sync['apple_failed'] > 0
            || $sync['google']['failed'] > 0
            || $sync['apple_pending'] > 0
            || $googleNeedsSetup;

        if ($syncFailed) {
            $responseMessages['warning'] = 'تم حفظ بيانات الفرع، لكن لم تكتمل مزامنة بعض بطاقات المحافظ. راجعي إعدادات شهادات Apple/Google وحالة الاتصال، ثم أعيدي المحاولة.';
        }

        return back()->with($responseMessages);
    }
}
