<?php

namespace App\Services\Wallet;

use App\Jobs\SendWalletPassNotification;
use App\Models\CustomerPass;
use App\Models\NotificationLog;

class WalletBroadcasterService
{
    /**
     * Update pass message + tag and notify Apple Wallet, Google Wallet, and Web Card logs.
     */
    public function notifyPass(CustomerPass $pass, string $title, string $message, ?int $automationId = null): array
    {
        $pass->latest_message = $message;
        $pass->latest_message_at = now();
        $pass->touchUpdateTag();
        $pass->save();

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

        SendWalletPassNotification::dispatch($pass->id, $title, $message, $automationId)->afterCommit();

        return ['queued' => true, 'web' => true];
    }
}
