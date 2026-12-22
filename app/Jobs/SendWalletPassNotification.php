<?php

namespace App\Jobs;

use App\Models\CustomerPass;
use App\Services\Wallet\ApplePushService;
use App\Services\Wallet\GoogleWalletService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendWalletPassNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $passId,
        public string $title,
        public string $message,
        public ?int $automationId = null,
    ) {}

    public function backoff(): array
    {
        return [30, 120];
    }

    public bool $deleteWhenMissingModels = true;

    public function handle(ApplePushService $applePush, GoogleWalletService $googleWallet): void
    {
        $pass = CustomerPass::with('merchant')->find($this->passId);
        if (! $pass || ! $pass->merchant || ! $pass->merchant->is_active) {
            return;
        }

        $applePush->sendPassUpdatePush($pass, $this->message, $this->automationId);

        if ($pass->wallet_platform === 'google' || $pass->google_object_id) {
            $googleWallet->sendNotification(
                $pass,
                $this->title,
                $this->message,
                $this->automationId
            );
        }
    }
}
