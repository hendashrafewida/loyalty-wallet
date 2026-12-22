<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CustomerPass extends Model
{
    protected $fillable = [
        'merchant_id',
        'loyalty_program_id',
        'customer_id',
        'serial_number',
        'public_token',
        'authentication_token',
        'stamps_balance',
        'points_balance',
        'cashback_balance',
        'lifetime_points',
        'tier_name',
        'available_rewards',
        'wallet_platform',
        'apple_registered_at',
        'google_object_id',
        'latest_message',
        'latest_message_at',
        'last_updated_tag',
        'google_daily_push_count',
        'google_daily_push_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'cashback_balance' => 'decimal:2',
            'apple_registered_at' => 'datetime',
            'latest_message_at' => 'datetime',
            'google_daily_push_date' => 'date',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'loyalty_program_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function appleRegistrations(): HasMany
    {
        return $this->hasMany(AppleDeviceRegistration::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PassTransaction::class);
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }

    public function touchUpdateTag(): void
    {
        $candidate = (int) now()->getTimestampMs();
        $current = is_numeric($this->last_updated_tag) ? (int) $this->last_updated_tag : 0;
        $this->last_updated_tag = (string) max($current + 1, $candidate);
    }

    public function publicCardUrl(): string
    {
        $customerSlug = Str::slug($this->customer->name) ?: 'customer-'.$this->customer_id;

        return route('public.card.named', [
            'customerSlug' => $customerSlug,
            'serial' => $this->public_token,
        ]);
    }

    public function balanceLabel(): string
    {
        $program = $this->program;
        if (! $program) {
            return '';
        }

        return match ($program->type) {
            'stamps' => "{$this->stamps_balance} / {$program->stamps_required} ختم",
            'points' => "{$this->points_balance} نقطة",
            'cashback' => number_format((float) $this->cashback_balance, 2).' ج.م رصيد',
            'membership' => "{$this->tier_name} ({$this->points_balance} نقطة)",
            default => (string) $this->points_balance,
        };
    }
}
