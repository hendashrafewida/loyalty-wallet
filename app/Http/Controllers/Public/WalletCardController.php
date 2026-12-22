<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\CustomerPass;
use App\Models\Merchant;
use App\Services\Wallet\AppleWalletService;
use App\Services\Wallet\GoogleWalletService;
use App\Services\Wallet\QrCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;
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

        return $this->renderPass($request, $pass);
    }

    public function showNamed(Request $request, string $customerSlug, string $serial): View|RedirectResponse
    {
        $pass = CustomerPass::with([
            'merchant.branches' => fn ($q) => $q->where('is_active', true),
            'program',
            'customer',
            'notificationLogs' => fn ($q) => $q->latest('sent_at')->take(5),
        ])->where('public_token', $serial)->firstOrFail();

        $expectedSlug = Str::slug($pass->customer->name) ?: 'customer-'.$pass->customer_id;
        if ($customerSlug !== $expectedSlug) {
            return redirect()->route('public.card.named', [
                'customerSlug' => $expectedSlug,
                'serial' => $pass->public_token,
            ], 301);
        }

        return $this->renderPass($request, $pass);
    }

    private function renderPass(Request $request, CustomerPass $pass): View
    {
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
            'qrSvg' => $this->qrCode->svg($pass->publicCardUrl(), 6),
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
                ->to($pass->publicCardUrl())
                ->with('wallet_setup_error', 'Apple Wallet غير مفعّلة لهذا المتجر بعد. يلزم إعداد شهادة Pass Type وملف WWDR صالحين.');
        }

        try {
            $pkpassPath = $this->appleWallet->createPkpassFile($pass);
        } catch (RuntimeException $exception) {
            Log::error('Apple Wallet pass generation failed.', [
                'pass_id' => $pass->id,
                'merchant_id' => $pass->merchant_id,
                'exception' => $exception->getMessage(),
            ]);

            return redirect()
                ->to($pass->publicCardUrl())
                ->with('wallet_setup_error', 'تعذر توليد بطاقة Apple Wallet حالياً. راجعي صلاحية الشهادة وكلمة المرور في إعدادات المتجر.');
        }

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
                ->to($pass->publicCardUrl())
                ->with('wallet_setup_error', 'Google Wallet غير مفعّلة لهذا المتجر بعد. يلزم إعداد Issuer ID وحساب خدمة Google Wallet في وضع Production.');
        }

        try {
            $googleSave = $this->googleWallet->buildSaveLink($pass);
        } catch (RuntimeException $exception) {
            Log::error('Google Wallet save link generation failed.', [
                'pass_id' => $pass->id,
                'merchant_id' => $pass->merchant_id,
                'exception' => $exception->getMessage(),
            ]);

            return redirect()
                ->to($pass->publicCardUrl())
                ->with('wallet_setup_error', 'تعذر إنشاء رابط الحفظ في Google Wallet حالياً. راجعي ملف Service Account وإعدادات Google Wallet.');
        }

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
            'start_url' => $pass->publicCardUrl(),
            'display' => 'standalone',
            'background_color' => $pass->program?->bg_color ?: '#1E1B4B',
            'theme_color' => $pass->program?->bg_color ?: '#1E1B4B',
            'dir' => 'rtl',
            'lang' => 'ar',
            'icons' => [
                [
                    'src' => route('public.wallet.merchant-logo', ['merchant' => $pass->merchant->slug, 'size' => 192]),
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'any maskable',
                ],
                [
                    'src' => route('public.wallet.merchant-logo', ['merchant' => $pass->merchant->slug, 'size' => 512]),
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any maskable',
                ],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }

    public function merchantLogoPng(Merchant $merchant, int $size): Response
    {
        $merchant->loadMissing('activeProgram');
        $png = $this->renderMerchantPng($merchant, $size);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    private function renderMerchantPng(Merchant $merchant, int $size): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        }

        if ($merchant->logo_path && Storage::disk('public')->exists($merchant->logo_path)) {
            $raw = @file_get_contents(Storage::disk('public')->path($merchant->logo_path));
            $src = $raw !== false ? @imagecreatefromstring($raw) : false;
            if ($src !== false) {
                $srcW = imagesx($src);
                $srcH = imagesy($src);
                $canvas = imagecreatetruecolor($size, $size);
                imagealphablending($canvas, false);
                imagesavealpha($canvas, true);
                $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
                imagefilledrectangle($canvas, 0, 0, $size, $size, $transparent);

                if ($srcW > 0 && $srcH > 0) {
                    $scale = max($size / $srcW, $size / $srcH);
                    $cropW = max(1, (int) round($size / $scale));
                    $cropH = max(1, (int) round($size / $scale));
                    $srcX = max(0, (int) floor(($srcW - $cropW) / 2));
                    $srcY = max(0, (int) floor(($srcH - $cropH) / 2));
                    imagecopyresampled($canvas, $src, 0, 0, $srcX, $srcY, $size, $size, $cropW, $cropH);
                }

                ob_start();
                imagepng($canvas);
                $bytes = (string) ob_get_clean();
                imagedestroy($canvas);
                imagedestroy($src);

                return $bytes;
            }
        }

        $hex = ltrim((string) ($merchant->activeProgram?->bg_color ?: '#1E1B4B'), '#');
        if (strlen($hex) !== 6 || ! ctype_xdigit($hex)) {
            $hex = '1E1B4B';
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));

        $img = imagecreatetruecolor($size, $size);
        $bg = imagecolorallocate($img, $r, $g, $b);
        $ring = imagecolorallocate($img, min(255, $r + 45), min(255, $g + 45), min(255, $b + 45));
        $inner = imagecolorallocate($img, 255, 255, 255);
        imagefill($img, 0, 0, $bg);
        imagefilledellipse($img, (int) ($size / 2), (int) ($size / 2), (int) ($size * 0.72), (int) ($size * 0.72), $ring);
        imagefilledellipse($img, (int) ($size / 2), (int) ($size / 2), (int) ($size * 0.34), (int) ($size * 0.34), $inner);

        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }
}
