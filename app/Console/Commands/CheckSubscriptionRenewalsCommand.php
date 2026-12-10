<?php

namespace App\Console\Commands;

use App\Models\Merchant;
use App\Models\NotificationLog;
use Illuminate\Console\Command;

class CheckSubscriptionRenewalsCommand extends Command
{
    protected $signature = 'subscriptions:check-renewals';

    protected $description = 'Send subscription renewal reminders and suspend expired trials.';

    public function handle(): int
    {
        $merchants = Merchant::with('plan')
            ->whereIn('subscription_status', ['trial', 'active'])
            ->get();

        $reminders = 0;
        $expired = 0;

        foreach ($merchants as $merchant) {
            $renewalDate = $merchant->subscription_status === 'trial'
                ? $merchant->trial_ends_at
                : $merchant->subscription_renews_at;

            if (! $renewalDate) {
                continue;
            }

            if ($renewalDate->isPast()) {
                if ($merchant->enforceExpiredSubscription()) {
                    $expired++;
                }

                continue;
            }

            $daysRemaining = (int) now()->startOfDay()->diffInDays($renewalDate->startOfDay(), false);
            if (! in_array($daysRemaining, [7, 3, 1], true)) {
                continue;
            }

            $sentForRenewal = $merchant->renewal_reminder_sent_at
                && $merchant->renewal_reminder_sent_at->isToday();
            if ($sentForRenewal) {
                continue;
            }

            NotificationLog::create([
                'merchant_id' => $merchant->id,
                'channel' => 'dashboard_subscription',
                'title' => 'تنبيه تجديد الاشتراك',
                'message' => "اشتراكك في باقة {$merchant->plan?->name} ينتهي في {$renewalDate->format('Y-m-d')}، وتبقى {$daysRemaining} يومًا.",
                'status' => 'sent',
                'sent_at' => now(),
            ]);

            $merchant->update(['renewal_reminder_sent_at' => now()]);
            $reminders++;
        }

        $this->info("Sent {$reminders} subscription reminders and suspended {$expired} expired trials.");

        return self::SUCCESS;
    }
}
