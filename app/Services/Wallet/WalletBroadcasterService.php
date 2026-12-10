<?php

namespace App\Services\Wallet;

use App\Models\CustomerPass;
use App\Models\NotificationLog;

class WalletBroadcasterService
{
    public function __construct(
        private ApplePushService $applePush,
        private GoogleWalletService $googleWallet,
    ) {}

    /**
     * Update pass message + tag and notify Apple Wallet, Google Wallet, and Web Card logs.
     */
    public function notifyPass(CustomerPass $pass, string $title, string $message, ?int $automationId = null): array
    {
        $pass->latest_message = $message;
        $pass->latest_message_at = now();
        $pass->touchUpdateTag();
        $pass->save();

        $results = [
            'apple' => 0,
            'google' => false,
            'web' => false,
        ];

        $results['apple'] = $this->applePush->sendPassUpdatePush($pass, $message, $automationId);

        if ($pass->wallet_platform === 'google' || $pass->google_object_id) {
            $results['google'] = $this->googleWallet->sendNotification($pass, $title, $message, $automationId);
        }

        // Always record Web Card notification feed so customers using PWA/web fallback see it immediately
        NotificationLog::create([
            'merchant_id' => $pass->merchant_id,
            'customer_pass_id' => $pass->id,
            'automation_id' => $automationId,
            'channel' => 'web_card',
            'title' => $title,
            'message' => $message,
            'status' => 'sent',
            'sent_at' => now(),
        ]);
        $results['web'] = true;

        return $results;
    }
}
