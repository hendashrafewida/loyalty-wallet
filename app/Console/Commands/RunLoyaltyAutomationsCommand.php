<?php

namespace App\Console\Commands;

use App\Models\LoyaltyProgram;
use App\Services\Loyalty\AutomationService;
use App\Services\Loyalty\LoyaltyEngineService;
use Illuminate\Console\Command;

class RunLoyaltyAutomationsCommand extends Command
{
    protected $signature = 'loyalty:run-automations';

    protected $description = 'Execute due weekly, birthday, win-back, near-reward, and expiring-points wallet automations.';

    public function handle(AutomationService $automationService, LoyaltyEngineService $loyaltyEngine): int
    {
        $results = $automationService->runAllDueAutomations();
        $total = array_sum($results);

        $expiredPasses = 0;
        LoyaltyProgram::query()
            ->where('is_active', true)
            ->whereNotNull('points_expiry_days')
            ->where('points_expiry_days', '>', 0)
            ->chunkById(50, function ($programs) use ($loyaltyEngine, &$expiredPasses): void {
                foreach ($programs as $program) {
                    $expiredPasses += $loyaltyEngine->expireInactivePoints($program);
                }
            });

        $this->info('Processed '.count($results)." automations, sent {$total} wallet notifications, expired points on {$expiredPasses} passes.");

        return self::SUCCESS;
    }
}
