<?php

namespace App\Services\Wallet;

use App\Models\Branch;
use App\Models\CustomerPass;
use App\Models\Merchant;
use App\Models\NotificationLog;
use App\Services\MerchantQuotaService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class GoogleWalletService
{
    public function __construct(private MerchantQuotaService $quota) {}

    public function classId(CustomerPass $pass): string
    {
        $merchant = $pass->merchant;
        $issuerId = $merchant->resolvedGoogleIssuerId();
        if ($merchant->google_class_id) {
            return str_contains($merchant->google_class_id, '.')
                ? $merchant->google_class_id
                : "{$issuerId}.{$merchant->google_class_id}";
        }

        return "{$issuerId}.merchant_{$merchant->id}_program_{$pass->loyalty_program_id}";
    }

    public function objectId(CustomerPass $pass): string
    {
        if ($pass->google_object_id) {
            return $pass->google_object_id;
        }

        $issuerId = $pass->merchant->resolvedGoogleIssuerId();

        return "{$issuerId}.{$pass->serial_number}";
    }

    public function buildClassPayload(CustomerPass $pass, bool $forInsert = true): array
    {
        $pass->loadMissing(['merchant.branches', 'program']);
        $merchant = $pass->merchant;
        $program = $pass->program;

        $logoUrl = route('public.wallet.merchant-logo', [
            'merchant' => $merchant->slug,
            'size' => 256,
        ]);

        $payload = [
            'id' => $this->classId($pass),
            'issuerName' => $merchant->name,
            'programName' => $program->name,
            'programLogo' => [
                'sourceUri' => [
                    'uri' => $logoUrl,
                ],
                'contentDescription' => [
                    'defaultValue' => ['language' => 'ar', 'value' => $merchant->name],
                ],
            ],
            'hexBackgroundColor' => $program->bg_color ?: '#1E1B4B',
            'merchantLocations' => $this->merchantLocations($merchant->branches),
            'countryCode' => 'EG',
        ];

        if ($forInsert) {
            $payload['reviewStatus'] = 'UNDER_REVIEW';
        }

        return $payload;
    }

    public function buildObjectPayload(CustomerPass $pass): array
    {
        $pass->loadMissing(['merchant.branches', 'program', 'customer']);
        $merchant = $pass->merchant;
        $program = $pass->program;
        $customer = $pass->customer;

        $pointsValue = match ($program->type) {
            'stamps' => "{$pass->stamps_balance} / {$program->stamps_required}",
            'cashback' => number_format((float) $pass->cashback_balance, 2).' EGP',
            'membership' => "{$pass->tier_name} ({$pass->points_balance})",
            default => (string) $pass->points_balance,
        };

        $pointsLabel = match ($program->type) {
            'stamps' => 'الأختام',
            'cashback' => 'كاش باك',
            'membership' => 'المستوى والنقاط',
            default => 'النقاط',
        };

        $links = [
            [
                'uri' => url("/join/{$merchant->slug}?ref={$customer->referral_code}"),
                'description' => 'شارك رابط الدعوة واحصل على مكافأة',
                'id' => 'referral_link',
            ],
        ];

        if ($program->show_google_review && $merchant->google_review_url) {
            $links[] = [
                'uri' => $merchant->google_review_url,
                'description' => 'قيّم زيارتك على Google Maps',
                'id' => 'google_review',
            ];
        }

        return [
            'id' => $this->objectId($pass),
            'classId' => $this->classId($pass),
            'state' => 'ACTIVE',
            'accountId' => $customer->phone,
            'accountName' => $customer->name,
            'loyaltyPoints' => [
                'label' => $pointsLabel,
                'balance' => [
                    'string' => $pointsValue,
                ],
            ],
            'secondaryLoyaltyPoints' => [
                'label' => 'المكافآت المتاحة',
                'balance' => [
                    'int' => (int) $pass->available_rewards,
                ],
            ],
            'barcode' => [
                'type' => 'QR_CODE',
                'value' => $pass->serial_number,
                'alternateText' => $pass->serial_number,
            ],
            'textModulesData' => array_values(array_filter([
                [
                    'id' => 'reward_info',
                    'header' => 'المكافأة القادمة',
                    'body' => $program->reward_title,
                ],
                $pass->latest_message ? [
                    'id' => 'latest_offer',
                    'header' => 'آخر عرض',
                    'body' => $pass->latest_message,
                ] : null,
            ])),
            'linksModuleData' => [
                'uris' => $links,
            ],
        ];
    }

    /**
     * @return array{updated: int, failed: int, skipped: bool, reason: ?string}
     */
    public function refreshMerchantLocations(Merchant $merchant): array
    {
        $passes = $merchant->passes()
            ->whereNotNull('google_object_id')
            ->with(['merchant.branches', 'program'])
            ->get()
            ->unique(fn (CustomerPass $pass): string => $this->classId($pass))
            ->values();

        if ($passes->isEmpty()) {
            return ['updated' => 0, 'failed' => 0, 'skipped' => true, 'reason' => null];
        }

        if (! $merchant->hasGoogleProductionCredentials()) {
            return ['updated' => 0, 'failed' => 0, 'skipped' => true, 'reason' => 'credentials_missing'];
        }

        try {
            $accessToken = $this->fetchGoogleAccessToken($merchant);
        } catch (ConnectionException $exception) {
            Log::warning('GoogleWalletService: unable to refresh merchant locations.', [
                'merchant_id' => $merchant->id,
                'exception' => $exception->getMessage(),
            ]);

            return ['updated' => 0, 'failed' => $passes->count(), 'skipped' => false, 'reason' => 'connection_failed'];
        }

        if (! $accessToken) {
            Log::warning('GoogleWalletService: unable to authenticate while refreshing merchant locations.', [
                'merchant_id' => $merchant->id,
            ]);

            return ['updated' => 0, 'failed' => $passes->count(), 'skipped' => false, 'reason' => 'authentication_failed'];
        }

        $updated = 0;
        $failed = 0;

        foreach ($passes as $pass) {
            $classId = $this->classId($pass);

            try {
                $response = Http::withToken($accessToken)->patch(
                    "https://walletobjects.googleapis.com/walletobjects/v1/loyaltyClass/{$classId}",
                    ['merchantLocations' => $this->merchantLocations($pass->merchant->branches)]
                );
            } catch (ConnectionException $exception) {
                Log::warning('GoogleWalletService: merchant location update request failed.', [
                    'merchant_id' => $merchant->id,
                    'class_id' => $classId,
                    'exception' => $exception->getMessage(),
                ]);
                $failed++;

                continue;
            }

            if ($response->successful()) {
                $updated++;

                continue;
            }

            Log::warning('GoogleWalletService: merchant location update was rejected.', [
                'merchant_id' => $merchant->id,
                'class_id' => $classId,
                'status' => $response->status(),
                'response' => $response->body(),
            ]);
            $failed++;
        }

        return ['updated' => $updated, 'failed' => $failed, 'skipped' => false, 'reason' => null];
    }

    /**
     * @return array<int, array{latitude: float, longitude: float}>
     */
    private function merchantLocations(Collection $branches): array
    {
        return $branches
            ->where('is_active', true)
            ->take(10)
            ->map(fn (Branch $branch): array => [
                'latitude' => (float) $branch->latitude,
                'longitude' => (float) $branch->longitude,
            ])
            ->values()
            ->all();
    }

    public function syncMerchantClassDesign(Merchant $merchant): array
    {
        $passes = $merchant->passes()
            ->with(['merchant.branches', 'program'])
            ->get()
            ->unique(fn (CustomerPass $pass): string => $this->classId($pass))
            ->values();

        if ($passes->isEmpty()) {
            return ['updated' => 0, 'failed' => 0, 'skipped' => true, 'reason' => null];
        }

        if (! $merchant->hasGoogleProductionCredentials()) {
            return ['updated' => 0, 'failed' => 0, 'skipped' => true, 'reason' => 'credentials_missing'];
        }

        try {
            $accessToken = $this->fetchGoogleAccessToken($merchant);
        } catch (ConnectionException $exception) {
            Log::warning('GoogleWalletService: unable to sync merchant class design.', [
                'merchant_id' => $merchant->id,
                'exception' => $exception->getMessage(),
            ]);

            return ['updated' => 0, 'failed' => $passes->count(), 'skipped' => false, 'reason' => 'connection_failed'];
        }

        if (! $accessToken) {
            return ['updated' => 0, 'failed' => $passes->count(), 'skipped' => false, 'reason' => 'authentication_failed'];
        }

        $updated = 0;
        $failed = 0;
        foreach ($passes as $pass) {
            if ($this->ensureClassSynced($pass, $accessToken)) {
                $updated++;
            } else {
                $failed++;
            }
        }

        return ['updated' => $updated, 'failed' => $failed, 'skipped' => false, 'reason' => null];
    }

    /**
     * Build the "Add to Google Wallet" Save URL using an RS256 JWT.
     */
    public function buildSaveLink(CustomerPass $pass): array
    {
        $merchant = $pass->merchant;
        $saPath = $merchant->resolvedGoogleServiceAccountPath();
        if (! $merchant->hasGoogleProductionCredentials() || $saPath === null) {
            throw new RuntimeException('Google Wallet production credentials are required to create a save link.');
        }

        $serviceAccountJson = file_get_contents($saPath);
        if ($serviceAccountJson === false) {
            throw new RuntimeException('Unable to read the Google Wallet service account file.');
        }

        $saData = json_decode($serviceAccountJson, true);
        if (! is_array($saData) || ! isset($saData['client_email'], $saData['private_key'])) {
            throw new RuntimeException('The Google Wallet service account file is invalid.');
        }

        $classSyncedRemotely = false;
        try {
            $accessToken = $this->fetchGoogleAccessToken($merchant);
            if ($accessToken) {
                $classSyncedRemotely = $this->ensureClassSynced($pass, $accessToken);
            }
        } catch (ConnectionException $exception) {
            Log::warning('GoogleWalletService: class pre-sync failed; falling back to embedded class JWT.', [
                'merchant_id' => $merchant->id,
                'exception' => $exception->getMessage(),
            ]);
        }

        $siteOrigin = rtrim(url('/'), '/');
        $payload = [
            'loyaltyObjects' => [$this->buildObjectPayload($pass)],
        ];
        if (! $classSyncedRemotely) {
            $payload['loyaltyClasses'] = [$this->buildClassPayload($pass, forInsert: true)];
        }

        $claims = [
            'iss' => $saData['client_email'],
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => now()->timestamp,
            'origins' => array_values(array_unique(array_filter([
                ...config('wallet.google.origins', []),
                $siteOrigin,
            ]))),
            'payload' => $payload,
        ];

        $header = $this->base64UrlEncode(json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT',
        ], JSON_THROW_ON_ERROR));
        $body = $this->base64UrlEncode(json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $signingInput = "{$header}.{$body}";

        $rawSig = '';
        if (! openssl_sign($signingInput, $rawSig, $saData['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Unable to sign the Google Wallet save link.');
        }

        $jwt = "{$signingInput}.".$this->base64UrlEncode($rawSig);

        return [
            'mode' => 'production',
            'save_url' => "https://pay.google.com/gp/v/save/{$jwt}",
            'object_id' => $this->objectId($pass),
            'class_id' => $this->classId($pass),
        ];
    }

    private function ensureClassSynced(CustomerPass $pass, string $accessToken): bool
    {
        $classId = $this->classId($pass);
        $baseUrl = 'https://walletobjects.googleapis.com/walletobjects/v1';

        $getResponse = Http::withToken($accessToken)->get("{$baseUrl}/loyaltyClass/{$classId}");
        if ($getResponse->status() === 404) {
            $insertResponse = Http::withToken($accessToken)->post(
                "{$baseUrl}/loyaltyClass",
                $this->buildClassPayload($pass, forInsert: true)
            );

            if (! $insertResponse->successful()) {
                Log::warning('GoogleWalletService: failed to insert loyaltyClass.', [
                    'class_id' => $classId,
                    'status' => $insertResponse->status(),
                    'response' => $insertResponse->body(),
                ]);

                return false;
            }

            return true;
        }

        if (! $getResponse->successful()) {
            Log::warning('GoogleWalletService: failed to check loyaltyClass.', [
                'class_id' => $classId,
                'status' => $getResponse->status(),
                'response' => $getResponse->body(),
            ]);

            return false;
        }

        $patchResponse = Http::withToken($accessToken)->patch(
            "{$baseUrl}/loyaltyClass/{$classId}",
            $this->buildClassPayload($pass, forInsert: false)
        );

        if (! $patchResponse->successful()) {
            Log::warning('GoogleWalletService: failed to patch loyaltyClass.', [
                'class_id' => $classId,
                'status' => $patchResponse->status(),
                'response' => $patchResponse->body(),
            ]);

            return false;
        }

        return true;
    }

    /**
     * Send a Google Wallet addMessage notification (TEXT_AND_NOTIFY) with 3/24h guard.
     */
    public function sendNotification(CustomerPass $pass, string $header, string $body, ?int $automationId = null): bool
    {
        $merchant = $pass->merchant;
        $today = now()->toDateString();

        if ($pass->google_daily_push_date?->toDateString() !== $today) {
            $pass->google_daily_push_date = $today;
            $pass->google_daily_push_count = 0;
        }

        $limit = (int) config('wallet.google.daily_notify_limit', 3);
        if ($pass->google_daily_push_count >= $limit) {
            NotificationLog::create([
                'merchant_id' => $merchant->id,
                'customer_pass_id' => $pass->id,
                'automation_id' => $automationId,
                'channel' => 'google_wallet',
                'title' => $header,
                'message' => $body,
                'status' => 'rate_limited',
                'response_payload' => "Google Wallet daily notify limit ({$limit}/24h) reached.",
                'sent_at' => now(),
            ]);

            return false;
        }

        if (! $merchant->hasGoogleProductionCredentials()) {
            NotificationLog::create([
                'merchant_id' => $merchant->id,
                'customer_pass_id' => $pass->id,
                'automation_id' => $automationId,
                'channel' => 'google_wallet',
                'title' => $header,
                'message' => $body,
                'status' => 'sandbox',
                'response_payload' => json_encode([
                    'mode' => 'sandbox',
                    'object_id' => $this->objectId($pass),
                ]),
                'sent_at' => now(),
            ]);

            return false;
        }

        try {
            $accessToken = $this->fetchGoogleAccessToken($merchant);
        } catch (ConnectionException $exception) {
            Log::warning('GoogleWalletService: unable to obtain an access token for a wallet notification.', [
                'merchant_id' => $merchant->id,
                'exception' => $exception->getMessage(),
            ]);
            $accessToken = null;
        }

        if (! $accessToken) {
            NotificationLog::create([
                'merchant_id' => $merchant->id,
                'customer_pass_id' => $pass->id,
                'automation_id' => $automationId,
                'channel' => 'google_wallet',
                'title' => $header,
                'message' => $body,
                'status' => 'failed',
                'response_payload' => 'Unable to obtain Google OAuth2 access token.',
                'sent_at' => now(),
            ]);

            return false;
        }

        $objectId = $this->objectId($pass);
        $baseUrl = 'https://walletobjects.googleapis.com/walletobjects/v1';

        try {
            $updateResponse = Http::withToken($accessToken)->patch(
                "{$baseUrl}/loyaltyObject/{$objectId}",
                $this->buildObjectPayload($pass)
            );

            if ($updateResponse->status() === 404) {
                $this->ensureClassSynced($pass, $accessToken);
                $updateResponse = Http::withToken($accessToken)->post(
                    "{$baseUrl}/loyaltyObject",
                    $this->buildObjectPayload($pass)
                );
            }

            if (! $updateResponse->successful()) {
                NotificationLog::create([
                    'merchant_id' => $merchant->id,
                    'customer_pass_id' => $pass->id,
                    'automation_id' => $automationId,
                    'channel' => 'google_wallet',
                    'title' => $header,
                    'message' => $body,
                    'status' => 'failed',
                    'response_payload' => "Object update HTTP {$updateResponse->status()} ".$updateResponse->body(),
                    'sent_at' => now(),
                ]);

                return false;
            }

            if (! $this->quota->reserveWalletPush($merchant->id)) {
                NotificationLog::create([
                    'merchant_id' => $merchant->id,
                    'customer_pass_id' => $pass->id,
                    'automation_id' => $automationId,
                    'channel' => 'google_wallet',
                    'title' => $header,
                    'message' => $body,
                    'status' => 'rate_limited',
                    'response_payload' => 'Monthly wallet push limit reached for this plan.',
                    'sent_at' => now(),
                ]);

                return false;
            }

            $res = Http::withToken($accessToken)->post("{$baseUrl}/loyaltyObject/{$objectId}/addMessage", [
                'message' => [
                    'header' => $header,
                    'body' => $body,
                    'id' => 'msg_'.(string) Str::uuid(),
                    'messageType' => 'TEXT_AND_NOTIFY',
                ],
            ]);
        } catch (ConnectionException $exception) {
            Log::warning('GoogleWalletService: wallet notification request failed.', [
                'merchant_id' => $merchant->id,
                'object_id' => $objectId,
                'exception' => $exception->getMessage(),
            ]);

            NotificationLog::create([
                'merchant_id' => $merchant->id,
                'customer_pass_id' => $pass->id,
                'automation_id' => $automationId,
                'channel' => 'google_wallet',
                'title' => $header,
                'message' => $body,
                'status' => 'failed',
                'response_payload' => $exception->getMessage(),
                'sent_at' => now(),
            ]);

            return false;
        }

        if ($res->successful()) {
            $pass->google_daily_push_count++;
            $pass->save();
        }

        NotificationLog::create([
            'merchant_id' => $merchant->id,
            'customer_pass_id' => $pass->id,
            'automation_id' => $automationId,
            'channel' => 'google_wallet',
            'title' => $header,
            'message' => $body,
            'status' => $res->successful() ? 'sent' : 'failed',
            'response_payload' => "HTTP {$res->status()} ".$res->body(),
            'sent_at' => now(),
        ]);

        return $res->successful();
    }

    private function fetchGoogleAccessToken(Merchant $merchant): ?string
    {
        $saPath = $merchant->resolvedGoogleServiceAccountPath();
        if ($saPath === null) {
            return null;
        }

        $sa = json_decode((string) file_get_contents($saPath), true);
        if (! isset($sa['client_email'], $sa['private_key'])) {
            return null;
        }

        $now = now()->timestamp;
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $this->base64UrlEncode(json_encode([
            'iss' => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/wallet_object.issuer',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $rawSig = '';
        if (! openssl_sign("{$header}.{$claims}", $rawSig, $sa['private_key'], OPENSSL_ALGO_SHA256)) {
            Log::error('GoogleWalletService: openssl_sign failed while fetching access token.');

            return null;
        }

        $jwt = "{$header}.{$claims}.".$this->base64UrlEncode($rawSig);
        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]);

        return $response->successful() ? $response->json('access_token') : null;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
