<?php

namespace App\Services\Wallet;

use App\Models\AppleDeviceRegistration;
use App\Models\CustomerPass;
use App\Models\NotificationLog;
use App\Services\MerchantQuotaService;
use Illuminate\Support\Facades\Log;

class ApplePushService
{
    public function __construct(private MerchantQuotaService $quota) {}

    public function sendPassUpdatePush(CustomerPass $pass, string $message, ?int $automationId = null): int
    {
        $pass->loadMissing(['merchant', 'appleRegistrations']);
        $merchant = $pass->merchant;

        if ($pass->appleRegistrations->isEmpty()) {
            // Track the missing device registration until Apple Wallet adds the pass on a device.
            if ($pass->wallet_platform === 'apple') {
                NotificationLog::create([
                    'merchant_id' => $merchant->id,
                    'customer_pass_id' => $pass->id,
                    'automation_id' => $automationId,
                    'channel' => 'apple_apns',
                    'title' => $merchant->name,
                    'message' => $message,
                    'status' => $merchant->hasAppleProductionCredentials() ? 'pending_device' : 'sandbox',
                    'response_payload' => 'No registered iOS pushToken yet (waiting for device registration).',
                    'sent_at' => now(),
                ]);
            }

            return 0;
        }

        if ($merchant->hasAppleProductionCredentials() && ! $this->quota->reserveWalletPush($merchant->id)) {
            NotificationLog::create([
                'merchant_id' => $merchant->id,
                'customer_pass_id' => $pass->id,
                'automation_id' => $automationId,
                'channel' => 'apple_apns',
                'title' => $merchant->name,
                'message' => $message,
                'status' => 'rate_limited',
                'response_payload' => 'Monthly wallet push limit reached for this plan.',
                'sent_at' => now(),
            ]);

            return 0;
        }

        $sentCount = 0;
        foreach ($pass->appleRegistrations as $registration) {
            $result = $this->dispatchSingleApns($pass, $registration, $message, $automationId);
            if ($result) {
                $sentCount++;
            }
        }

        return $sentCount;
    }

    private function dispatchSingleApns(
        CustomerPass $pass,
        AppleDeviceRegistration $registration,
        string $message,
        ?int $automationId
    ): bool {
        $merchant = $pass->merchant;

        if (! $merchant->hasAppleProductionCredentials()) {
            NotificationLog::create([
                'merchant_id' => $merchant->id,
                'customer_pass_id' => $pass->id,
                'automation_id' => $automationId,
                'channel' => 'apple_apns',
                'title' => $merchant->name,
                'message' => $message,
                'status' => 'sandbox',
                'response_payload' => json_encode([
                    'mode' => 'sandbox',
                    'device' => $registration->device_library_identifier,
                    'push_token' => substr($registration->push_token, 0, 12).'...',
                ]),
                'sent_at' => now(),
            ]);

            return false;
        }

        $certPath = $merchant->resolvedAppleCertPath();
        $certPass = $merchant->apple_cert_password ?: config('wallet.apple.cert_password');
        $topic = $registration->pass_type_identifier;
        $host = config('wallet.apple.apns_production', true)
            ? 'https://api.push.apple.com'
            : 'https://api.sandbox.push.apple.com';
        $url = "{$host}/3/device/{$registration->push_token}";

        $p12 = $certPath !== null ? @file_get_contents($certPath) : false;
        $certs = [];
        if ($p12 === false || ! openssl_pkcs12_read($p12, $certs, (string) $certPass) || empty($certs['cert']) || empty($certs['pkey'])) {
            Log::error('ApplePushService: unable to read .p12 certificate.', [
                'merchant_id' => $merchant->id,
                'pass_id' => $pass->id,
            ]);
            NotificationLog::create([
                'merchant_id' => $merchant->id,
                'customer_pass_id' => $pass->id,
                'automation_id' => $automationId,
                'channel' => 'apple_apns',
                'title' => $merchant->name,
                'message' => $message,
                'status' => 'failed',
                'response_payload' => 'Unable to read Apple .p12 certificate or password.',
                'sent_at' => now(),
            ]);

            return false;
        }

        $tmpPem = tempnam(sys_get_temp_dir(), 'apns_');
        file_put_contents($tmpPem, $certs['cert']."\n".$certs['pkey']);

        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2_0,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => '{}',
                CURLOPT_SSLCERT => $tmpPem,
                CURLOPT_SSLCERTTYPE => 'PEM',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => [
                    "apns-topic: {$topic}",
                    'apns-push-type: background',
                ],
                CURLOPT_TIMEOUT => 10,
            ]);

            $response = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);
        } finally {
            @unlink($tmpPem);
        }

        if ($httpCode === 410) {
            $registration->delete();
        }

        $ok = $httpCode >= 200 && $httpCode < 300;
        NotificationLog::create([
            'merchant_id' => $merchant->id,
            'customer_pass_id' => $pass->id,
            'automation_id' => $automationId,
            'channel' => 'apple_apns',
            'title' => $merchant->name,
            'message' => $message,
            'status' => $ok ? 'sent' : 'failed',
            'response_payload' => trim("HTTP {$httpCode} {$response} {$error}"),
            'sent_at' => now(),
        ]);

        return $ok;
    }
}
