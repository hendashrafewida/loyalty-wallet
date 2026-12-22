<?php

namespace App\Services;

use App\Models\Merchant;
use App\Models\MerchantMonthlyUsage;
use Illuminate\Support\Facades\DB;

class MerchantQuotaService
{
    public function reserveWalletPush(int $merchantId): bool
    {
        return DB::transaction(function () use ($merchantId): bool {
            $merchant = Merchant::query()
                ->with('plan')
                ->lockForUpdate()
                ->findOrFail($merchantId);
            $periodStart = now()->startOfMonth()->toDateString();
            $usage = MerchantMonthlyUsage::query()
                ->where('merchant_id', $merchant->id)
                ->whereDate('period_start', $periodStart)
                ->lockForUpdate()
                ->first();

            if (! $usage) {
                $usage = MerchantMonthlyUsage::create([
                    'merchant_id' => $merchant->id,
                    'period_start' => $periodStart,
                ]);
            }

            if ($usage->wallet_pushes_count >= $merchant->plan->max_monthly_pushes) {
                return false;
            }

            $usage->increment('wallet_pushes_count');

            return true;
        });
    }
}
