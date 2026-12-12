<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\CustomerPass;
use App\Services\Wallet\AppleWalletService;
use App\Services\Wallet\GoogleWalletService;
use App\Services\Wallet\QrCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WalletCardController extends Controller
{
    public function __construct(
        private AppleWalletService $appleWallet,
        private GoogleWalletService $googleWallet,
        private QrCodeService $qrCode,
    ) {}

    public function show(Request $request, string $serial): View
    {
        $pass = CustomerPass::with([
            'merchant.branches' => fn ($q) => $q->where('is_active', true),
            'program',
            'customer',
            'notificationLogs' => fn ($q) => $q->latest('sent_at')->take(5),
        ])->where('public_token', $serial)->firstOrFail();
        $pass->merchant->enforceExpiredSubscription();
        abort_unless($pass->merchant->is_active, 404);

        $ua = strtolower((string) $request->userAgent());
        $deviceHint = str_contains($ua, 'iphone') || str_contains($ua, 'ipad')
            ? 'ios'
            : (str_contains($ua, 'android') ? 'android' : 'other');

        $applePayload = $this->appleWallet->buildPassPayload($pass);

        return view('public.card', [
            'pass' => $pass,
            'merchant' => $pass->merchant,
            'program' => $pass->program,
            'customer' => $pass->customer,
            'branches' => $pass->merchant->branches,
            'deviceHint' => $deviceHint,
            'qrSvg' => $this->qrCode->svg(route('public.card.show', $pass->public_token), 6),
            'referralUrl' => url("/join/{$pass->merchant->slug}?ref={$pass->customer->referral_code}"),
            'applePayload' => $applePayload,
        ]);
    }

    public function downloadApplePass(string $serial): BinaryFileResponse|RedirectResponse
    {
        $pass = CustomerPass::with(['merchant.branches', 'program', 'customer'])
            ->where('public_token', $serial)
            ->firstOrFail();

        if (! $pass->merchant->hasAppleProductionCredentials()) {
            return redirect()
                ->route('public.card.show', $pass->public_token)
                ->with('wallet_setup_error', 'Apple Wallet غير مفعّلة لهذا المتجر بعد. يلزم إعداد شهادة Pass Type وملف WWDR صالحين.');
        }

        $pkpassPath = $this->appleWallet->createPkpassFile($pass);

        return response()->download($pkpassPath, "{$pass->serial_number}.pkpass", [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Content-Disposition' => "attachment; filename=\"{$pass->serial_number}.pkpass\"",
        ]);
    }

    public function saveToGoogleWallet(string $serial): RedirectResponse
    {
        $pass = CustomerPass::with(['merchant.branches', 'program', 'customer'])
            ->where('public_token', $serial)
            ->firstOrFail();

        if (! $pass->merchant->hasGoogleProductionCredentials()) {
            return redirect()
                ->route('public.card.show', $pass->public_token)
                ->with('wallet_setup_error', 'Google Wallet غير مفعّلة لهذا المتجر بعد. يلزم إعداد Issuer ID وحساب خدمة Google Wallet في وضع Production.');
        }

        $googleSave = $this->googleWallet->buildSaveLink($pass);

        $pass->update([
            'wallet_platform' => 'google',
            'google_object_id' => $googleSave['object_id'],
        ]);

        return redirect()->away($googleSave['save_url']);
    }

    public function webManifest(string $serial): JsonResponse
    {
        $pass = CustomerPass::with(['merchant', 'program'])
            ->where('public_token', $serial)
            ->firstOrFail();

        return response()->json([
            'name' => "{$pass->merchant->name} - كارت الولاء",
            'short_name' => $pass->merchant->name,
            'start_url' => route('public.card.show', $pass->public_token),
            'display' => 'standalone',
            'background_color' => $pass->program->bg_color ?: '#1E1B4B',
            'theme_color' => $pass->program->bg_color ?: '#1E1B4B',
            'dir' => 'rtl',
            'lang' => 'ar',
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }
}
