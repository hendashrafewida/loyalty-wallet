<?php

namespace App\Services\Wallet;

use App\Models\CustomerPass;
use App\Models\LoyaltyProgram;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class AppleWalletService
{
    /**
     * Build the Apple Wallet pass.json structure for a customer pass.
     */
    public function buildPassPayload(CustomerPass $pass): array
    {
        $pass->loadMissing(['merchant.branches', 'program', 'customer']);
        $merchant = $pass->merchant;
        $program = $pass->program;
        $customer = $pass->customer;

        $passTypeId = $merchant->apple_pass_type_id ?: config('wallet.apple.pass_type_identifier');
        $teamId = $merchant->apple_team_id ?: config('wallet.apple.team_identifier');

        $locations = $merchant->branches
            ->where('is_active', true)
            ->take((int) config('wallet.apple.max_locations', 10))
            ->map(fn ($branch) => array_filter([
                'latitude' => (float) $branch->latitude,
                'longitude' => (float) $branch->longitude,
                'relevantText' => $branch->relevant_text,
                'maxDistance' => $branch->geofence_radius ?: null,
            ], fn ($v) => $v !== null))
            ->values()
            ->all();

        $primaryField = $this->buildPrimaryField($pass, $program);
        $secondaryFields = $this->buildSecondaryFields($pass, $program);

        $auxiliaryFields = [];
        if ($pass->latest_message) {
            $auxiliaryFields[] = [
                'key' => 'latest_promo',
                'label' => 'آخر إشعار / عرض',
                'value' => $pass->latest_message,
                'changeMessage' => '🔔 %@',
            ];
        } elseif ($program->promo_headline) {
            $auxiliaryFields[] = [
                'key' => 'latest_promo',
                'label' => 'عرض خاص',
                'value' => $program->promo_headline,
                'changeMessage' => '🔔 %@',
            ];
        }

        $referralUrl = url("/join/{$merchant->slug}?ref={$customer->referral_code}");

        $backFields = [
            [
                'key' => 'card_serial',
                'label' => 'رقم الكارت',
                'value' => $pass->serial_number,
            ],
            [
                'key' => 'referral_link',
                'label' => 'ادعُ أصدقاءك واحصل على مكافأة',
                'value' => $referralUrl,
            ],
            [
                'key' => 'customer_web_card',
                'label' => 'فتح الكارت على الويب',
                'value' => url("/card/{$pass->serial_number}"),
            ],
        ];

        if ($program->show_google_review && $merchant->google_review_url) {
            $backFields[] = [
                'key' => 'google_review',
                'label' => 'قيّم تجربتك على خرائط جوجل',
                'value' => $merchant->google_review_url,
            ];
        }

        $branchList = $merchant->branches->where('is_active', true)
            ->map(fn ($b) => "{$b->name}: {$b->address}" . ($b->phone ? " ({$b->phone})" : ''))
            ->implode("\n");

        if ($branchList !== '') {
            $backFields[] = [
                'key' => 'branches_list',
                'label' => 'الفروع',
                'value' => $branchList,
            ];
        }

        if ($program->terms_text) {
            $backFields[] = [
                'key' => 'terms',
                'label' => 'الشروط والأحكام',
                'value' => $program->terms_text,
            ];
        }

        return [
            'formatVersion' => 1,
            'passTypeIdentifier' => $passTypeId,
            'serialNumber' => $pass->serial_number,
            'teamIdentifier' => $teamId,
            'webServiceURL' => url('/api/apple-wallet'),
            'authenticationToken' => $pass->authentication_token,
            'organizationName' => $merchant->name,
            'description' => $program->description ?: "{$program->name} - {$merchant->name}",
            'logoText' => $merchant->name,
            'backgroundColor' => $this->hexToRgb($program->bg_color ?: '#1E1B4B'),
            'foregroundColor' => $this->hexToRgb($program->fg_color ?: '#FFFFFF'),
            'labelColor' => $this->hexToRgb($program->label_color ?: '#C7D2FE'),
            'locations' => $locations,
            'barcodes' => [
                [
                    'message' => $pass->serial_number,
                    'format' => 'PKBarcodeFormatQR',
                    'messageEncoding' => 'iso-8859-1',
                    'altText' => $pass->serial_number,
                ],
            ],
            'barcode' => [
                'message' => $pass->serial_number,
                'format' => 'PKBarcodeFormatQR',
                'messageEncoding' => 'iso-8859-1',
                'altText' => $pass->serial_number,
            ],
            'storeCard' => [
                'headerFields' => [
                    [
                        'key' => 'rewards_ready',
                        'label' => 'المكافآت المتاحة',
                        'value' => (string) $pass->available_rewards,
                        'changeMessage' => '🎁 لديك %@ مكافأة جاهزة للاستبدال!',
                    ],
                ],
                'primaryFields' => [$primaryField],
                'secondaryFields' => $secondaryFields,
                'auxiliaryFields' => $auxiliaryFields,
                'backFields' => $backFields,
            ],
        ];
    }

    /**
     * Generate a .pkpass archive on disk and return its path.
     * Uses real PKCS#7 signing when Apple certificates are configured,
     * or builds a sandbox-signed archive for local testing/preview.
     */
    public function createPkpassFile(CustomerPass $pass): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to build .pkpass packages.');
        }

        $pass->loadMissing(['merchant', 'program', 'customer']);
        $merchant = $pass->merchant;
        $program = $pass->program;

        $tempDir = storage_path('app/wallet/tmp/' . $pass->serial_number . '_' . uniqid());
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $passJson = json_encode(
            $this->buildPassPayload($pass),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        file_put_contents($tempDir . '/pass.json', $passJson);

        // Prepare required PassKit images (icon, logo, optional strip)
        [$r, $g, $b] = $this->hexToRgbComponents($program->bg_color ?: '#1E1B4B');
        $this->writePngAsset($tempDir . '/icon.png', 29, 29, $r, $g, $b);
        $this->writePngAsset($tempDir . '/icon@2x.png', 58, 58, $r, $g, $b);

        if ($merchant->logo_path && Storage::disk('public')->exists($merchant->logo_path)) {
            $logoFull = Storage::disk('public')->path($merchant->logo_path);
            @copy($logoFull, $tempDir . '/logo.png');
            @copy($logoFull, $tempDir . '/logo@2x.png');
        } else {
            $this->writePngAsset($tempDir . '/logo.png', 160, 50, $r, $g, $b);
            $this->writePngAsset($tempDir . '/logo@2x.png', 320, 100, $r, $g, $b);
        }

        if ($program->strip_image_path && Storage::disk('public')->exists($program->strip_image_path)) {
            $stripFull = Storage::disk('public')->path($program->strip_image_path);
            @copy($stripFull, $tempDir . '/strip.png');
            @copy($stripFull, $tempDir . '/strip@2x.png');
        }

        // Build manifest.json (SHA-1 hash of every asset)
        $manifest = [];
        foreach (scandir($tempDir) as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            $manifest[$file] = sha1_file($tempDir . '/' . $file);
        }
        $manifestPath = $tempDir . '/manifest.json';
        file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        // Sign manifest.json -> signature
        $signaturePath = $tempDir . '/signature';
        if ($merchant->hasAppleProductionCredentials()) {
            $this->signManifestWithOpenSsl($merchant, $manifestPath, $signaturePath);
        } else {
            // Sandbox signature placeholder so local inspection & tests work cleanly
            file_put_contents($signaturePath, 'SANDBOX_SIGNATURE_REQUIRES_APPLE_PASS_TYPE_P12_AND_WWDR');
        }

        $outDir = storage_path('app/wallet/pkpass');
        if (! is_dir($outDir)) {
            mkdir($outDir, 0775, true);
        }
        $pkpassPath = $outDir . '/' . $pass->serial_number . '.pkpass';

        $zip = new ZipArchive();
        if ($zip->open($pkpassPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create .pkpass zip archive.');
        }

        foreach (scandir($tempDir) as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            $zip->addFile($tempDir . '/' . $file, $file);
        }
        $zip->close();

        // Cleanup temporary directory
        foreach (scandir($tempDir) as $file) {
            if ($file !== '.' && $file !== '..') {
                @unlink($tempDir . '/' . $file);
            }
        }
        @rmdir($tempDir);

        return $pkpassPath;
    }

    private function signManifestWithOpenSsl($merchant, string $manifestPath, string $signaturePath): void
    {
        $certPath = $merchant->apple_cert_path ?: config('wallet.apple.cert_path');
        $certPassword = $merchant->apple_cert_password ?: config('wallet.apple.cert_password');
        $wwdrPath = $merchant->apple_wwdr_path ?: config('wallet.apple.wwdr_path');

        $p12Contents = file_get_contents($certPath);
        $certs = [];
        if (! openssl_pkcs12_read($p12Contents, $certs, (string) $certPassword)) {
            throw new RuntimeException('Failed to read Apple Pass Type .p12 certificate.');
        }

        $pemCertPath = $manifestPath . '.cert.pem';
        $pemKeyPath = $manifestPath . '.key.pem';
        $signedMimePath = $manifestPath . '.signed.pem';

        file_put_contents($pemCertPath, $certs['cert']);
        file_put_contents($pemKeyPath, $certs['pkey']);

        $signed = openssl_pkcs7_sign(
            $manifestPath,
            $signedMimePath,
            'file://' . $pemCertPath,
            ['file://' . $pemKeyPath, (string) $certPassword],
            [],
            PKCS7_BINARY | PKCS7_DETACHED,
            $wwdrPath
        );

        @unlink($pemCertPath);
        @unlink($pemKeyPath);

        if (! $signed || ! file_exists($signedMimePath)) {
            throw new RuntimeException('OpenSSL PKCS#7 signing failed for Apple Wallet manifest.');
        }

        $pem = file_get_contents($signedMimePath);
        @unlink($signedMimePath);

        // Extract DER payload from S/MIME envelope
        $begin = "Content-Disposition: attachment; filename=\"smime.p7s\"\r\n\r\n";
        $parts = explode($begin, $pem);
        if (count($parts) < 2) {
            $begin = "Content-Disposition: attachment; filename=\"smime.p7s\"\n\n";
            $parts = explode($begin, $pem);
        }
        $end = explode("\n--", $parts[1] ?? '');
        $der = base64_decode(trim($end[0] ?? ''));

        file_put_contents($signaturePath, $der);
    }

    private function buildPrimaryField(CustomerPass $pass, LoyaltyProgram $program): array
    {
        if ($program->type === 'stamps') {
            $filled = min($pass->stamps_balance, $program->stamps_required);
            $empty = max(0, $program->stamps_required - $filled);
            $visual = trim(str_repeat($program->stampEmoji() . ' ', $filled) . str_repeat('○ ', $empty));

            return [
                'key' => 'balance',
                'label' => "الأختام ({$filled}/{$program->stamps_required})",
                'value' => $visual,
                'changeMessage' => 'تم تحديث أختامك: %@',
            ];
        }

        if ($program->type === 'cashback') {
            return [
                'key' => 'balance',
                'label' => 'رصيد الكاش باك',
                'value' => number_format((float) $pass->cashback_balance, 2) . ' ج.م',
                'changeMessage' => 'رصيدك الحالي: %@',
            ];
        }

        if ($program->type === 'membership') {
            return [
                'key' => 'balance',
                'label' => 'المستوى الحالي',
                'value' => "{$pass->tier_name} ({$pass->points_balance} نقطة)",
                'changeMessage' => 'تم تحديث عضويتك: %@',
            ];
        }

        return [
            'key' => 'balance',
            'label' => 'رصيد النقاط',
            'value' => "{$pass->points_balance} نقطة",
            'changeMessage' => 'رصيد نقاطك الآن: %@',
        ];
    }

    private function buildSecondaryFields(CustomerPass $pass, LoyaltyProgram $program): array
    {
        $remaining = match ($program->type) {
            'stamps' => max(0, $program->stamps_required - $pass->stamps_balance) . ' ختم متبقي',
            'points' => max(0, $program->reward_points_cost - $pass->points_balance) . ' نقطة للمكافأة',
            'cashback' => $program->cashback_percent . '% استرداد',
            default => $program->reward_title,
        };

        return [
            [
                'key' => 'customer_name',
                'label' => 'العميل',
                'value' => $pass->customer->name,
            ],
            [
                'key' => 'reward_progress',
                'label' => $program->reward_title,
                'value' => $remaining,
            ],
        ];
    }

    private function hexToRgb(string $hex): string
    {
        [$r, $g, $b] = $this->hexToRgbComponents($hex);

        return "rgb({$r}, {$g}, {$b})";
    }

    private function hexToRgbComponents(string $hex): array
    {
        $hex = ltrim(trim($hex), '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (strlen($hex) !== 6) {
            return [30, 27, 75];
        }

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }

    private function writePngAsset(string $path, int $width, int $height, int $r, int $g, int $b): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            // Minimal valid 1x1 transparent PNG fallback if GD were absent
            file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));

            return;
        }

        $img = imagecreatetruecolor($width, $height);
        $bg = imagecolorallocate($img, $r, $g, $b);
        $accent = imagecolorallocate($img, min(255, $r + 45), min(255, $g + 45), min(255, $b + 45));
        imagefill($img, 0, 0, $bg);
        imagefilledellipse($img, (int) ($width / 2), (int) ($height / 2), (int) ($width * 0.6), (int) ($height * 0.6), $accent);
        imagepng($img, $path);
        imagedestroy($img);
    }
}
