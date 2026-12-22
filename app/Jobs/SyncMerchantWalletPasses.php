<?php

namespace App\Jobs;

use App\Models\CustomerPass;
use App\Models\Merchant;
use App\Services\Wallet\ApplePushService;
use App\Services\Wallet\GoogleWalletService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncMerchantWalletPasses implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $merchantId,
        public string $reason,
        public bool $syncGoogleClass = true,
    ) {}

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(ApplePushService $applePush, GoogleWalletService $googleWallet): void
    {
        $merchant = Merchant::find($this->merchantId);
        if (! $merchant || ! $merchant->is_active) {
            return;
        }

        if ($this->syncGoogleClass) {
            $googleWallet->syncMerchantClassDesign($merchant);
        }

        if (! $merchant->hasAppleProductionCredentials()) {
            return;
        }

        $merchant->passes()
            ->whereHas('appleRegistrations')
            ->with('appleRegistrations')
            ->chunkById(100, function ($passes) use ($applePush): void {
                foreach ($passes as $pass) {
                    /** @var CustomerPass $pass */
                    $pass->touchUpdateTag();
                    $pass->save();
                    $applePush->sendPassUpdatePush($pass, $this->reason);
                }
            });
    }
}
