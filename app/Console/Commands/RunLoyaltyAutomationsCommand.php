<?php

namespace App\Console\Commands;

use App\Services\Loyalty\AutomationService;
use Illuminate\Console\Command;

class RunLoyaltyAutomationsCommand extends Command
{
    protected $signature = 'loyalty:run-automations';

    protected $description = 'Execute due weekly, birthday, win-back, near-reward, and expiring-points wallet automations.';

    public function handle(AutomationService $automationService): int
    {
        $results = $automationService->runAllDueAutomations();
        $total = array_sum($results);
        $this->info("Processed " . count($results) . " automations, sent {$total} wallet notifications.");

        return self::SUCCESS;
    }
}
