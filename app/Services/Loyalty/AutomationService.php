<?php

namespace App\Services\Loyalty;

use App\Models\Automation;
use App\Models\CustomerPass;
use App\Models\NotificationLog;
use App\Services\Wallet\WalletBroadcasterService;
use Carbon\Carbon;

class AutomationService
{
    public function __construct(
        private LoyaltyEngineService $loyaltyEngine,
        private WalletBroadcasterService $broadcaster,
    ) {}

    public function runAllDueAutomations(?Carbon $now = null): array
    {
        $now ??= now();
        $automations = Automation::with('merchant')
            ->where('is_active', true)
            ->get();

        $summary = [];
        foreach ($automations as $automation) {
            if (! $automation->merchant) {
                continue;
            }
            $automation->merchant->enforceExpiredSubscription();
            if (! $automation->merchant->is_active) {
                continue;
            }
            if (! $this->isDueNow($automation, $now)) {
                continue;
            }
            $sent = $this->runAutomation($automation, $now);
            $summary[$automation->id] = $sent;
        }

        return $summary;
    }

    public function runAutomation(Automation $automation, ?Carbon $now = null, bool $force = false): int
    {
        $now ??= now();
        $automation->loadMissing('merchant');

        $passes = CustomerPass::with(['customer', 'program', 'merchant'])
            ->where('merchant_id', $automation->merchant_id)
            ->where('status', 'active')
            ->get();

        $sentCount = 0;
        $isSegmentedTrigger = in_array($automation->trigger_type, ['birthday', 'win_back', 'near_reward', 'points_expiring'], true);

        foreach ($passes as $pass) {
            $mustMatchTrigger = ! $force || $isSegmentedTrigger;
            if ($mustMatchTrigger && ! $this->matchesTrigger($automation, $pass, $now)) {
                continue;
            }

            if ($automation->trigger_type === 'birthday') {
                if ($automation->birthday_reward_type) {
                    $this->applyBirthdayReward($automation, $pass);
                    $pass->refresh();
                } elseif (
                    $automation->bonus_stamps > 0
                    || $automation->bonus_points > 0
                    || (float) $automation->bonus_cashback > 0
                ) {
                    $this->loyaltyEngine->grantBonus(
                        $pass,
                        stamps: (int) $automation->bonus_stamps,
                        points: (int) $automation->bonus_points,
                        cashback: (float) $automation->bonus_cashback,
                        txType: 'birthday_bonus',
                        note: $automation->name
                    );
                    $pass->refresh();
                }
            }

            $message = $this->renderTemplate($automation->message_template, $pass);
            if ($automation->trigger_type === 'birthday' && $automation->birthday_reward_type) {
                $rewardLabel = $automation->birthdayRewardLabel();
                $message = str_replace('{birthday_reward}', $rewardLabel, $message);

                if (! str_contains($automation->message_template, '{birthday_reward}')) {
                    $message = trim($message.' مكافأتك: '.$rewardLabel);
                }
            }

            $this->broadcaster->notifyPass(
                $pass,
                $automation->merchant->name,
                $message,
                $automation->id
            );

            $sentCount++;
        }

        if (! $force) {
            $automation->last_run_at = $now;
            $automation->save();
        }

        return $sentCount;
    }

    private function applyBirthdayReward(Automation $automation, CustomerPass $pass): void
    {
        $value = (float) $automation->birthday_reward_value;

        match ($automation->birthday_reward_type) {
            'stamps' => $this->loyaltyEngine->grantBonus(
                $pass,
                stamps: (int) $value,
                txType: 'birthday_bonus',
                note: $automation->name
            ),
            'points' => $this->loyaltyEngine->grantBonus(
                $pass,
                points: (int) $value,
                txType: 'birthday_bonus',
                note: $automation->name
            ),
            'cashback' => $this->loyaltyEngine->grantBonus(
                $pass,
                cashback: $value,
                txType: 'birthday_bonus',
                note: $automation->name
            ),
            default => null,
        };
    }

    public function isDueNow(Automation $automation, Carbon $now): bool
    {
        if ($automation->last_run_at && $automation->last_run_at->isSameDay($now)) {
            return false;
        }

        if ($automation->trigger_type === 'weekly_schedule') {
            return (int) $automation->day_of_week === (int) $now->dayOfWeek
                && (int) $now->hour >= (int) $automation->send_hour;
        }

        return (int) $now->hour >= (int) $automation->send_hour;
    }

    private function matchesTrigger(Automation $automation, CustomerPass $pass, Carbon $now): bool
    {
        $customer = $pass->customer;
        $program = $pass->program;

        if (! $customer || ! $program) {
            return false;
        }

        if ($automation->trigger_type === 'weekly_schedule') {
            return true;
        }

        if ($automation->trigger_type === 'birthday') {
            if (! $customer->birthday) {
                return false;
            }
            // days_offset = -3 means notify 3 days before birthday (target = now + 3 days)
            $targetDate = $now->copy()->subDays((int) $automation->days_offset);
            $isBirthdayMatch = $customer->birthday->month === $targetDate->month
                && $customer->birthday->day === $targetDate->day;

            if (! $isBirthdayMatch) {
                return false;
            }

            return ! NotificationLog::where('automation_id', $automation->id)
                ->where('customer_pass_id', $pass->id)
                ->whereYear('sent_at', $now->year)
                ->exists();
        }

        if ($automation->trigger_type === 'win_back') {
            $daysInactive = max(1, abs((int) $automation->days_offset) ?: 30);
            $referenceDate = $customer->last_visit_at ?: $pass->created_at;
            if (! $referenceDate || $referenceDate->gt($now->copy()->subDays($daysInactive))) {
                return false;
            }

            return ! NotificationLog::where('automation_id', $automation->id)
                ->where('customer_pass_id', $pass->id)
                ->where('sent_at', '>=', $now->copy()->subDays($daysInactive))
                ->exists();
        }

        if ($automation->trigger_type === 'near_reward') {
            $isNear = false;
            if ($program->type === 'stamps') {
                $isNear = $pass->stamps_balance === max(1, $program->stamps_required - 1);
            } elseif ($program->type === 'cashback') {
                $minRedeem = (float) $program->min_redeem_amount;
                $isNear = $minRedeem > 0
                    && (float) $pass->cashback_balance >= round($minRedeem * 0.8, 2)
                    && (float) $pass->cashback_balance < $minRedeem;
            } elseif ($program->type === 'membership') {
                $nextTier = collect($program->defaultTiers())
                    ->sortBy('min_points')
                    ->first(fn (array $tier): bool => (int) ($tier['min_points'] ?? 0) > $pass->lifetime_points);
                $nextThreshold = (int) ($nextTier['min_points'] ?? 0);
                $isNear = $nextThreshold > 0 && $pass->lifetime_points >= (int) ($nextThreshold * 0.8);
            } else {
                $isNear = $program->reward_points_cost > 0
                    && $pass->points_balance >= (int) ($program->reward_points_cost * 0.8)
                    && $pass->points_balance < $program->reward_points_cost;
            }

            if (! $isNear) {
                return false;
            }

            return ! NotificationLog::where('automation_id', $automation->id)
                ->where('customer_pass_id', $pass->id)
                ->where('sent_at', '>=', $now->copy()->subDays(7))
                ->exists();
        }

        if ($automation->trigger_type === 'points_expiring') {
            if (! $program->points_expiry_days || $pass->points_balance <= 0 || ! $customer->last_visit_at) {
                return false;
            }
            $expiryDate = $customer->last_visit_at->copy()->addDays((int) $program->points_expiry_days);
            $daysLeft = $now->diffInDays($expiryDate, false);
            if ($daysLeft < 0 || $daysLeft > 7) {
                return false;
            }

            return ! NotificationLog::where('automation_id', $automation->id)
                ->where('customer_pass_id', $pass->id)
                ->where('sent_at', '>=', $now->copy()->subDays(14))
                ->exists();
        }

        return false;
    }

    public function renderTemplate(string $template, CustomerPass $pass): string
    {
        $program = $pass->program;
        $remaining = $program->type === 'stamps'
            ? max(0, $program->stamps_required - $pass->stamps_balance)
            : max(0, $program->reward_points_cost - $pass->points_balance);

        return strtr($template, [
            '{name}' => $pass->customer->name,
            '{merchant}' => $pass->merchant->name,
            '{stamps}' => (string) $pass->stamps_balance,
            '{points}' => (string) $pass->points_balance,
            '{cashback}' => number_format((float) $pass->cashback_balance, 2),
            '{remaining}' => (string) $remaining,
            '{reward}' => $program->reward_title,
        ]);
    }
}
