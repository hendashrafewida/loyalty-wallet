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

        $passTypeId = $merchant->resolvedApplePassTypeId();
        $teamId = $merchant->resolvedAppleTeamId();

        $activeBranches = $merchant->branches
            ->where('is_active', true)
            ->take((int) config('wallet.apple.max_locations', 10));

        $locations = $activeBranches
            ->map(fn ($branch) => [
                'latitude' => (float) $branch->latitude,
                'longitude' => (float) $branch->longitude,
                'relevantText' => $branch->relevant_text,
            ])
            ->values()
            ->all();

        $maxDistance = (int) $activeBranches->max('geofence_radius');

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
                'value' => $pass->publicCardUrl(),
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
            ->map(fn ($b) => "{$b->name}: {$b->address}".($b->phone ? " ({$b->phone})" : ''))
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

        $payload = [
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

        if ($locations !== [] && $maxDistance > 0) {
            $payload['maxDistance'] = $maxDistance;
        }

        return $payload;
    }

    /**
     * Generate a .pkpass archive on disk and return its path.
     * Uses real PKCS#7 signing when Apple certificates are configured,
     * or builds a sandbox-signed archive for local testing/preview.
     */
    public function createPkpassFile(CustomerPass $pass): string
    {
        $pass->loadMissing(['merchant', 'program', 'customer']);
        $merchant = $pass->merchant;
        if (! $merchant->hasAppleProductionCredentials()) {
            throw new RuntimeException('Apple Wallet production certificates are required to create a valid pass.');
        }

        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to build .pkpass packages.');
        }

        $program = $pass->program;

        $tempDir = storage_path('app/wallet/tmp/'.$pass->serial_number.'_'.uniqid('', true));
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        try {
            $passJson = json_encode(
                $this->buildPassPayload($pass),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
            file_put_contents($tempDir.'/pass.json', $passJson);

            // Prepare genuine PassKit PNG assets (icon, logo, optional strip)
            [$r, $g, $b] = $this->hexToRgbComponents($program->bg_color ?: '#1E1B4B');
            $logoFull = ($merchant->logo_path && Storage::disk('public')->exists($merchant->logo_path))
                ? Storage::disk('public')->path($merchant->logo_path)
                : null;

            if ($logoFull !== null && $this->writeResizedPng($logoFull, $tempDir.'/icon.png', 29, 29, cover: true)) {
                $this->writeResizedPng($logoFull, $tempDir.'/icon@2x.png', 58, 58, cover: true);
                $this->writeResizedPng($logoFull, $tempDir.'/icon@3x.png', 87, 87, cover: true);
            } else {
                $this->writePngAsset($tempDir.'/icon.png', 29, 29, $r, $g, $b);
                $this->writePngAsset($tempDir.'/icon@2x.png', 58, 58, $r, $g, $b);
                $this->writePngAsset($tempDir.'/icon@3x.png', 87, 87, $r, $g, $b);
            }

            if ($logoFull !== null && $this->writeResizedPng($logoFull, $tempDir.'/logo.png', 160, 50, cover: false)) {
                $this->writeResizedPng($logoFull, $tempDir.'/logo@2x.png', 320, 100, cover: false);
            } else {
                $this->writePngAsset($tempDir.'/logo.png', 160, 50, $r, $g, $b);
                $this->writePngAsset($tempDir.'/logo@2x.png', 320, 100, $r, $g, $b);
            }

            if ($program->strip_image_path && Storage::disk('public')->exists($program->strip_image_path)) {
                $stripFull = Storage::disk('public')->path($program->strip_image_path);
                if ($this->writeResizedPng($stripFull, $tempDir.'/strip.png', 375, 123, cover: true)) {
                    $this->writeResizedPng($stripFull, $tempDir.'/strip@2x.png', 750, 246, cover: true);
                }
            }

            // Build manifest.json (SHA-1 hash of every asset)
            $manifest = [];
            foreach (scandir($tempDir) as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }
                $manifest[$file] = sha1_file($tempDir.'/'.$file);
            }
            $manifestPath = $tempDir.'/manifest.json';
            file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            // Sign manifest.json -> detached PKCS#7/CMS DER signature
            $signaturePath = $tempDir.'/signature';
            $this->signManifestWithOpenSsl($merchant, $manifestPath, $signaturePath);

            $outDir = storage_path('app/wallet/pkpass');
            if (! is_dir($outDir)) {
                mkdir($outDir, 0775, true);
            }
            $pkpassPath = $outDir.'/'.$pass->serial_number.'.pkpass';
            $pkpassTmp = $outDir.'/'.$pass->serial_number.'.'.uniqid('', true).'.tmp';

            $zip = new ZipArchive;
            if ($zip->open($pkpassTmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to create .pkpass zip archive.');
            }

            foreach (scandir($tempDir) as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }
                $zip->addFile($tempDir.'/'.$file, $file);
            }
            $zip->close();

            if (! @rename($pkpassTmp, $pkpassPath)) {
                @unlink($pkpassTmp);
                throw new RuntimeException('Unable to finalize .pkpass archive.');
            }

            return $pkpassPath;
        } finally {
            foreach (scandir($tempDir) ?: [] as $file) {
                if ($file !== '.' && $file !== '..') {
                    @unlink($tempDir.'/'.$file);
                }
            }
            @rmdir($tempDir);
        }
    }

    private function signManifestWithOpenSsl($merchant, string $manifestPath, string $signaturePath): void
    {
        $certPath = $merchant->resolvedAppleCertPath();
        $certPassword = $merchant->apple_cert_password ?: config('wallet.apple.cert_password');
        $wwdrPath = $merchant->resolvedAppleWwdrPath();

        if ($certPath === null || $wwdrPath === null) {
            throw new RuntimeException('Apple Wallet certificate paths could not be resolved.');
        }

        $p12Contents = (string) file_get_contents($certPath);
        $certs = [];
        if (! openssl_pkcs12_read($p12Contents, $certs, (string) $certPassword) || empty($certs['cert']) || empty($certs['pkey'])) {
            throw new RuntimeException('Failed to read Apple Pass Type .p12 certificate.');
        }

        $wwdrRaw = (string) file_get_contents($wwdrPath);
        $wwdrPemPath = $manifestPath.'.wwdr.pem';
        if (str_contains($wwdrRaw, '-----BEGIN CERTIFICATE-----')) {
            file_put_contents($wwdrPemPath, $wwdrRaw);
        } else {
            file_put_contents(
                $wwdrPemPath,
                "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($wwdrRaw), 64, "\n")."-----END CERTIFICATE-----\n"
            );
        }

        $pemCertPath = $manifestPath.'.cert.pem';
        $pemKeyPath = $manifestPath.'.key.pem';
        $signedMimePath = $manifestPath.'.signed.pem';

        file_put_contents($pemCertPath, $certs['cert']);
        file_put_contents($pemKeyPath, $certs['pkey']);

        try {
            if (function_exists('openssl_cms_sign') && defined('OPENSSL_ENCODING_DER')) {
                $signed = openssl_cms_sign(
                    $manifestPath,
                    $signaturePath,
                    'file://'.$pemCertPath,
                    'file://'.$pemKeyPath,
                    null,
                    OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED,
                    OPENSSL_ENCODING_DER,
                    $wwdrPemPath
                );

                if (! $signed || ! is_file($signaturePath) || filesize($signaturePath) < 64) {
                    throw new RuntimeException('OpenSSL CMS signing failed for Apple Wallet manifest.');
                }

                return;
            }

            $signed = openssl_pkcs7_sign(
                $manifestPath,
                $signedMimePath,
                'file://'.$pemCertPath,
                'file://'.$pemKeyPath,
                [],
                PKCS7_BINARY | PKCS7_DETACHED,
                $wwdrPemPath
            );

            if (! $signed || ! file_exists($signedMimePath)) {
                throw new RuntimeException('OpenSSL PKCS#7 signing failed for Apple Wallet manifest.');
            }

            $pem = (string) file_get_contents($signedMimePath);
            if (! preg_match('/filename="smime\.p7s".*?\r?\n\r?\n([A-Za-z0-9+\/\r\n=]+)\r?\n--/s', $pem, $matches)) {
                throw new RuntimeException('Unable to extract DER signature from S/MIME envelope.');
            }

            $der = base64_decode(preg_replace('/\s+/', '', $matches[1]), true);
            if ($der === false || strlen($der) < 64) {
                throw new RuntimeException('Invalid DER signature generated for Apple Wallet manifest.');
            }

            file_put_contents($signaturePath, $der);
        } finally {
            @unlink($pemCertPath);
            @unlink($pemKeyPath);
            @unlink($wwdrPemPath);
            @unlink($signedMimePath);
        }
    }

    private function writeResizedPng(string $sourcePath, string $destPath, int $targetW, int $targetH, bool $cover): bool
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagecreatetruecolor')) {
            return false;
        }

        $raw = @file_get_contents($sourcePath);
        if ($raw === false) {
            return false;
        }

        $src = @imagecreatefromstring($raw);
        if ($src === false) {
            return false;
        }

        $srcW = imagesx($src);
        $srcH = imagesy($src);
        if ($srcW <= 0 || $srcH <= 0) {
            imagedestroy($src);

            return false;
        }

        $canvas = imagecreatetruecolor($targetW, $targetH);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $targetW, $targetH, $transparent);

        if ($cover) {
            $scale = max($targetW / $srcW, $targetH / $srcH);
            $cropW = (int) round($targetW / $scale);
            $cropH = (int) round($targetH / $scale);
            $srcX = max(0, (int) floor(($srcW - $cropW) / 2));
            $srcY = max(0, (int) floor(($srcH - $cropH) / 2));
            imagecopyresampled($canvas, $src, 0, 0, $srcX, $srcY, $targetW, $targetH, max(1, $cropW), max(1, $cropH));
        } else {
            $scale = min($targetW / $srcW, $targetH / $srcH);
            $dstW = max(1, (int) round($srcW * $scale));
            $dstH = max(1, (int) round($srcH * $scale));
            $dstX = (int) floor(($targetW - $dstW) / 2);
            $dstY = (int) floor(($targetH - $dstH) / 2);
            imagecopyresampled($canvas, $src, $dstX, $dstY, 0, 0, $dstW, $dstH, $srcW, $srcH);
        }

        $saved = imagepng($canvas, $destPath);
        imagedestroy($canvas);
        imagedestroy($src);

        return $saved;
    }

    private function buildPrimaryField(CustomerPass $pass, LoyaltyProgram $program): array
    {
        if ($program->type === 'stamps') {
            $filled = min($pass->stamps_balance, $program->stamps_required);
            $empty = max(0, $program->stamps_required - $filled);
            $visual = trim(str_repeat($program->stampEmoji().' ', $filled).str_repeat('○ ', $empty));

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
                'value' => number_format((float) $pass->cashback_balance, 2).' ج.م',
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
            'stamps' => max(0, $program->stamps_required - $pass->stamps_balance).' ختم متبقي',
            'points' => max(0, $program->reward_points_cost - $pass->points_balance).' نقطة للمكافأة',
            'cashback' => $program->cashback_percent.'% استرداد',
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
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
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
