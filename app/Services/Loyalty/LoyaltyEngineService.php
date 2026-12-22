<?php

namespace App\Services\Loyalty;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerPass;
use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\PassTransaction;
use App\Models\StaffMember;
use App\Services\Wallet\WalletBroadcasterService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class LoyaltyEngineService
{
    public function __construct(private WalletBroadcasterService $broadcaster) {}

    public function registerCustomerAndIssuePass(
        Merchant $merchant,
        array $data,
        ?string $referralCode = null
    ): CustomerPass {
        $program = $merchant->activeProgram()->firstOrFail();

        return DB::transaction(function () use ($merchant, $program, $data, $referralCode) {
            $merchant = Merchant::query()
                ->with('plan')
                ->lockForUpdate()
                ->findOrFail($merchant->id);
            $phone = $this->normalizePhone((string) $data['phone']);

            $customer = Customer::where('merchant_id', $merchant->id)
                ->whereIn('phone', $this->phoneVariants((string) $data['phone']))
                ->first();

            if (! $customer) {
                $customerCount = Customer::where('merchant_id', $merchant->id)->count();
                if ($customerCount >= $merchant->plan->max_customers) {
                    throw new CustomerLimitReachedException(
                        "وصل المتجر إلى الحد الأقصى لعدد العملاء في باقته ({$merchant->plan->max_customers})."
                    );
                }

                $referrer = null;
                if ($referralCode) {
                    $referrer = Customer::where('merchant_id', $merchant->id)
                        ->where('referral_code', strtoupper(trim($referralCode)))
                        ->first();
                }

                $customer = Customer::create([
                    'merchant_id' => $merchant->id,
                    'name' => trim((string) $data['name']),
                    'phone' => $phone,
                    'email' => isset($data['email']) ? mb_strtolower(trim((string) $data['email'])) : null,
                    'birthday' => $data['birthday'] ?? null,
                    'referral_code' => $this->generateUniqueReferralCode($merchant),
                    'referred_by_customer_id' => $referrer?->id,
                ]);
            }

            $pass = CustomerPass::where('loyalty_program_id', $program->id)
                ->where('customer_id', $customer->id)
                ->first();

            if ($pass) {
                return $pass;
            }

            $defaultTier = $program->defaultTiers()[0]['name'] ?? 'برونزي';

            return CustomerPass::create([
                'merchant_id' => $merchant->id,
                'loyalty_program_id' => $program->id,
                'customer_id' => $customer->id,
                'serial_number' => 'WP-'.strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4)),
                'public_token' => bin2hex(random_bytes(32)),
                'authentication_token' => Str::random(48),
                'tier_name' => $defaultTier,
                'latest_message' => $program->promo_headline ?: "أهلاً بك في {$merchant->name}! 🎉",
                'latest_message_at' => now(),
                'last_updated_tag' => (string) now()->getTimestampMs(),
            ]);
        });
    }

    public function recordVisitAndEarn(
        CustomerPass $pass,
        float $purchaseAmount = 0,
        int $stampsCount = 1,
        ?Branch $branch = null,
        ?StaffMember $staff = null,
        ?string $note = null,
        ?string $idempotencyKey = null,
    ): array {
        $result = DB::transaction(function () use ($pass, $purchaseAmount, $stampsCount, $branch, $staff, $note, $idempotencyKey) {
            $pass = CustomerPass::query()
                ->with(['merchant', 'program', 'customer'])
                ->lockForUpdate()
                ->findOrFail($pass->id);
            $stampsDelta = 0;
            $pointsDelta = 0;
            $cashbackDelta = 0.0;
            $txType = 'earn_stamp';
            $customer = $pass->customer;
            $program = $pass->program;

            if ($idempotencyKey !== null) {
                $existingTransaction = PassTransaction::query()
                    ->where('merchant_id', $pass->merchant_id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existingTransaction) {
                    $expectedType = match ($program->type) {
                        'cashback' => 'earn_cashback',
                        'points', 'membership' => 'earn_points',
                        default => 'earn_stamp',
                    };

                    if ($existingTransaction->customer_pass_id !== $pass->id || $existingTransaction->type !== $expectedType) {
                        throw new IdempotencyKeyConflictException('مفتاح العملية مستخدم مسبقًا لعملية أخرى.');
                    }

                    return [
                        'transaction' => $existingTransaction,
                        'stamps_delta' => 0,
                        'points_delta' => 0,
                        'cashback_delta' => 0.0,
                        'referral_triggered' => false,
                        'duplicate' => true,
                    ];
                }
            }

            if ($program->type === 'stamps') {
                $stampsDelta = max(1, $stampsCount);
                $pass->stamps_balance += $stampsDelta;

                if ($pass->stamps_balance >= $program->stamps_required) {
                    $newRewards = intdiv($pass->stamps_balance, $program->stamps_required);
                    $pass->available_rewards += $newRewards;
                    $pass->stamps_balance = $pass->stamps_balance % $program->stamps_required;
                }
                $txType = 'earn_stamp';
            } elseif ($program->type === 'cashback') {
                $cashbackDelta = round($purchaseAmount * ((float) $program->cashback_percent / 100), 2);
                $pass->cashback_balance = round((float) $pass->cashback_balance + $cashbackDelta, 2);
                $txType = 'earn_cashback';
            } else {
                // points or membership
                $unit = max(1.0, (float) $program->currency_unit);
                $earned = $purchaseAmount > 0
                    ? (int) floor($purchaseAmount / $unit) * (int) $program->points_per_unit
                    : (int) $program->points_per_unit;
                $pointsDelta = $purchaseAmount > 0 ? max(0, $earned) : max(1, $earned);
                $pass->points_balance += $pointsDelta;
                $pass->lifetime_points += $pointsDelta;

                if ($program->type === 'membership') {
                    $pass->tier_name = $this->resolveTierName($program, $pass->lifetime_points);
                } elseif ($program->reward_points_cost > 0) {
                    $pass->available_rewards = intdiv($pass->points_balance, $program->reward_points_cost);
                }

                $txType = 'earn_points';
            }

            $pass->touchUpdateTag();
            $pass->save();

            $customer->total_visits += 1;
            $customer->total_spent = round((float) $customer->total_spent + $purchaseAmount, 2);
            $customer->last_visit_at = now();
            $customer->save();

            $transaction = PassTransaction::create([
                'merchant_id' => $pass->merchant_id,
                'customer_pass_id' => $pass->id,
                'branch_id' => $branch?->id,
                'staff_member_id' => $staff?->id,
                'type' => $txType,
                'purchase_amount' => $purchaseAmount,
                'stamps_delta' => $stampsDelta,
                'points_delta' => $pointsDelta,
                'cashback_delta' => $cashbackDelta,
                'note' => $note,
                'idempotency_key' => $idempotencyKey,
            ]);

            $referralTriggered = $this->applyReferralBonusIfEligible($pass, $program, $customer, $branch);

            return [
                'transaction' => $transaction,
                'stamps_delta' => $stampsDelta,
                'points_delta' => $pointsDelta,
                'cashback_delta' => $cashbackDelta,
                'referral_triggered' => $referralTriggered,
                'duplicate' => false,
            ];
        });

        if ($result['duplicate']) {
            return $result;
        }

        $pass = $pass->fresh(['merchant', 'program', 'customer']);
        $message = $this->buildEarnNotificationMessage($pass, $result);
        $this->broadcaster->notifyPass($pass, $pass->merchant->name, $message);

        return $result;
    }

    public function redeemReward(
        CustomerPass $pass,
        ?Branch $branch = null,
        ?StaffMember $staff = null,
        ?float $cashbackAmount = null,
        ?string $note = null,
        ?string $idempotencyKey = null,
    ): PassTransaction {
        $result = DB::transaction(function () use ($pass, $branch, $staff, $cashbackAmount, $note, $idempotencyKey) {
            $pass = CustomerPass::query()
                ->with(['merchant', 'program'])
                ->lockForUpdate()
                ->findOrFail($pass->id);
            $program = $pass->program;

            if ($idempotencyKey !== null) {
                $existingTransaction = PassTransaction::query()
                    ->where('merchant_id', $pass->merchant_id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existingTransaction) {
                    if ($existingTransaction->customer_pass_id !== $pass->id || $existingTransaction->type !== 'redeem_reward') {
                        throw new IdempotencyKeyConflictException('مفتاح العملية مستخدم مسبقًا لعملية أخرى.');
                    }

                    return ['transaction' => $existingTransaction, 'duplicate' => true];
                }
            }

            $stampsDelta = 0;
            $pointsDelta = 0;
            $cashbackDelta = 0.0;

            if ($program->type === 'stamps') {
                if ($pass->available_rewards < 1) {
                    throw new InvalidArgumentException('لا توجد مكافآت مكتملة متاحة للاستبدال حالياً.');
                }
                $pass->available_rewards -= 1;
            } elseif ($program->type === 'cashback') {
                $amount = $cashbackAmount ?? (float) $pass->cashback_balance;
                if ($amount <= 0 || $amount > (float) $pass->cashback_balance) {
                    throw new InvalidArgumentException('رصيد الكاش باك غير كافٍ للاستبدال.');
                }
                if ((float) $pass->cashback_balance < (float) $program->min_redeem_amount) {
                    throw new InvalidArgumentException("الحد الأدنى للاستبدال هو {$program->min_redeem_amount}.");
                }
                $pass->cashback_balance = round((float) $pass->cashback_balance - $amount, 2);
                $cashbackDelta = -$amount;
            } else {
                if ($pass->points_balance < $program->reward_points_cost) {
                    throw new InvalidArgumentException('رصيد النقاط لا يكفي لاستبدال المكافأة.');
                }
                $pass->points_balance -= $program->reward_points_cost;
                $pointsDelta = -$program->reward_points_cost;
                if ($program->type === 'points' && $program->reward_points_cost > 0) {
                    $pass->available_rewards = intdiv($pass->points_balance, $program->reward_points_cost);
                }
            }

            $pass->touchUpdateTag();
            $pass->save();

            $transaction = PassTransaction::create([
                'merchant_id' => $pass->merchant_id,
                'customer_pass_id' => $pass->id,
                'branch_id' => $branch?->id,
                'staff_member_id' => $staff?->id,
                'type' => 'redeem_reward',
                'purchase_amount' => 0,
                'stamps_delta' => $stampsDelta,
                'points_delta' => $pointsDelta,
                'cashback_delta' => $cashbackDelta,
                'note' => $note ?: "استبدال مكافأة: {$program->reward_title}",
                'idempotency_key' => $idempotencyKey,
            ]);

            return ['transaction' => $transaction, 'duplicate' => false];
        });

        if (! $result['duplicate']) {
            $pass->loadMissing(['merchant', 'program']);
            $this->broadcaster->notifyPass(
                $pass,
                $pass->merchant->name,
                "تم استبدال مكافأتك ({$pass->program->reward_title}) بنجاح! يسعدنا تقييمك لزيارتنا ⭐"
            );
        }

        $result['transaction']->setAttribute('idempotent_replay', $result['duplicate']);

        return $result['transaction'];
    }

    public function grantBonus(
        CustomerPass $pass,
        int $stamps = 0,
        int $points = 0,
        float $cashback = 0,
        string $txType = 'manual_adjust',
        ?string $note = null,
        ?Branch $branch = null,
        ?StaffMember $staff = null,
    ): PassTransaction {
        $pass->loadMissing(['program']);
        $program = $pass->program;

        return DB::transaction(function () use ($pass, $program, $stamps, $points, $cashback, $txType, $note, $branch, $staff) {
            if ($stamps > 0) {
                $pass->stamps_balance += $stamps;
                if ($program->type === 'stamps' && $pass->stamps_balance >= $program->stamps_required) {
                    $pass->available_rewards += intdiv($pass->stamps_balance, $program->stamps_required);
                    $pass->stamps_balance = $pass->stamps_balance % $program->stamps_required;
                }
            }

            if ($points > 0) {
                $pass->points_balance += $points;
                $pass->lifetime_points += $points;
                if ($program->type === 'membership') {
                    $pass->tier_name = $this->resolveTierName($program, $pass->lifetime_points);
                } elseif ($program->type === 'points' && $program->reward_points_cost > 0) {
                    $pass->available_rewards = intdiv($pass->points_balance, $program->reward_points_cost);
                }
            }

            if ($cashback > 0) {
                $pass->cashback_balance = round((float) $pass->cashback_balance + $cashback, 2);
            }

            $pass->touchUpdateTag();
            $pass->save();

            return PassTransaction::create([
                'merchant_id' => $pass->merchant_id,
                'customer_pass_id' => $pass->id,
                'branch_id' => $branch?->id,
                'staff_member_id' => $staff?->id,
                'type' => $txType,
                'stamps_delta' => $stamps,
                'points_delta' => $points,
                'cashback_delta' => $cashback,
                'note' => $note,
            ]);
        });
    }

    public function expireInactivePoints(LoyaltyProgram $program): int
    {
        if (! $program->points_expiry_days || $program->points_expiry_days < 1) {
            return 0;
        }

        $cutoff = now()->subDays((int) $program->points_expiry_days);
        $expiredCount = 0;

        CustomerPass::query()
            ->where('loyalty_program_id', $program->id)
            ->where('points_balance', '>', 0)
            ->whereHas('customer', fn ($q) => $q->whereNotNull('last_visit_at')->where('last_visit_at', '<', $cutoff))
            ->with(['customer', 'merchant'])
            ->chunkById(100, function ($passes) use ($program, &$expiredCount): void {
                foreach ($passes as $pass) {
                    DB::transaction(function () use ($pass, $program, &$expiredCount): void {
                        $locked = CustomerPass::lockForUpdate()->find($pass->id);
                        if (! $locked || $locked->points_balance <= 0) {
                            return;
                        }

                        $deducted = $locked->points_balance;
                        $locked->points_balance = 0;
                        if ($program->type === 'points') {
                            $locked->available_rewards = 0;
                        }
                        $locked->touchUpdateTag();
                        $locked->save();

                        PassTransaction::create([
                            'merchant_id' => $locked->merchant_id,
                            'customer_pass_id' => $locked->id,
                            'type' => 'manual_adjust',
                            'points_delta' => -$deducted,
                            'note' => "انتهاء صلاحية {$deducted} نقطة لعدم النشاط",
                        ]);

                        $expiredCount++;
                    });
                }
            });

        return $expiredCount;
    }

    private function applyReferralBonusIfEligible(
        CustomerPass $pass,
        LoyaltyProgram $program,
        Customer $customer,
        ?Branch $branch
    ): bool {
        if (! $program->referral_enabled || ! $customer->referred_by_customer_id || $customer->referral_rewarded_at) {
            return false;
        }

        $referrerPass = CustomerPass::where('loyalty_program_id', $program->id)
            ->where('customer_id', $customer->referred_by_customer_id)
            ->first();

        if (! $referrerPass) {
            return false;
        }

        $friendBonus = (int) $program->referral_friend_bonus;
        $referrerBonus = (int) $program->referral_referrer_bonus;

        if ($program->type === 'stamps') {
            $this->grantBonus($pass, stamps: $friendBonus, txType: 'referral_bonus', note: 'مكافأة الانضمام عبر دعوة صديق', branch: $branch);
            $this->grantBonus($referrerPass, stamps: $referrerBonus, txType: 'referral_bonus', note: "مكافأة دعوة الصديق: {$customer->name}");
        } elseif ($program->type === 'cashback') {
            $this->grantBonus($pass, cashback: $friendBonus, txType: 'referral_bonus', note: 'مكافأة الانضمام عبر دعوة صديق', branch: $branch);
            $this->grantBonus($referrerPass, cashback: $referrerBonus, txType: 'referral_bonus', note: "مكافأة دعوة الصديق: {$customer->name}");
        } else {
            $this->grantBonus($pass, points: $friendBonus, txType: 'referral_bonus', note: 'مكافأة الانضمام عبر دعوة صديق', branch: $branch);
            $this->grantBonus($referrerPass, points: $referrerBonus, txType: 'referral_bonus', note: "مكافأة دعوة الصديق: {$customer->name}");
        }

        $customer->referral_rewarded_at = now();
        $customer->save();

        $this->broadcaster->notifyPass(
            $referrerPass,
            $pass->merchant->name,
            "مبروك! صديقك {$customer->name} أتم أول زيارة وحصلت على مكافأة الدعوة 🎁"
        );

        return true;
    }

    private function buildEarnNotificationMessage(CustomerPass $pass, array $result): string
    {
        $program = $pass->program;

        if ($program->type === 'stamps') {
            if ($pass->available_rewards > 0) {
                return "مبروك! اكتمل كارتك ولديك {$pass->available_rewards} مكافأة جاهزة ({$program->reward_title}) 🎁";
            }
            $remaining = max(0, $program->stamps_required - $pass->stamps_balance);
            if ($remaining === 1) {
                return "باقي لك ختم واحد فقط على ({$program->reward_title})! ننتظرك قريباً ☕";
            }

            return "تم إضافة {$result['stamps_delta']} ختم! رصيدك الآن {$pass->stamps_balance}/{$program->stamps_required}.";
        }

        if ($program->type === 'cashback') {
            return 'تم إضافة '.number_format($result['cashback_delta'], 2).' ج.م كاش باك! رصيدك: '.number_format((float) $pass->cashback_balance, 2).' ج.م';
        }

        return "تم إضافة {$result['points_delta']} نقطة! رصيدك الآن {$pass->points_balance} نقطة.";
    }

    private function resolveTierName(LoyaltyProgram $program, int $lifetimePoints): string
    {
        $tiers = collect($program->defaultTiers())->sortBy('min_points');
        $resolved = $tiers->first()['name'] ?? 'برونزي';

        foreach ($tiers as $tier) {
            if ($lifetimePoints >= (int) ($tier['min_points'] ?? 0)) {
                $resolved = $tier['name'];
            }
        }

        return $resolved;
    }

    private function generateUniqueReferralCode(Merchant $merchant): string
    {
        do {
            $code = strtoupper(Str::substr(Str::slug($merchant->slug, ''), 0, 3).Str::random(5));
        } while (Customer::where('referral_code', $code)->exists());

        return $code;
    }

    public function normalizePhone(string $phone): string
    {
        $phone = str_replace(
            ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            trim($phone)
        );
        $digits = preg_replace('/\D/', '', $phone) ?: '';

        if (str_starts_with($digits, '0020')) {
            $digits = '20'.ltrim(substr($digits, 4), '0');
        } elseif (str_starts_with($digits, '2001')) {
            $digits = '20'.substr($digits, 3);
        } elseif (preg_match('/^01[0125]\d{8}$/', $digits) === 1) {
            $digits = '20'.substr($digits, 1);
        }

        return $digits ?: trim($phone);
    }

    public function phoneVariants(string $phone): array
    {
        $normalized = $this->normalizePhone($phone);
        $variants = [$normalized];

        if (preg_match('/^201[0125]\d{8}$/', $normalized) === 1) {
            $variants[] = '0'.substr($normalized, 2);
            $variants[] = '00'.$normalized;
        } elseif (preg_match('/^01[0125]\d{8}$/', $normalized) === 1) {
            $variants[] = '20'.substr($normalized, 1);
        }

        $digitsOnly = preg_replace('/\D/', '', $phone) ?: '';
        if ($digitsOnly !== '') {
            $variants[] = $digitsOnly;
        }

        return array_values(array_unique($variants));
    }
}
