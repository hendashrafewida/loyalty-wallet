<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Automation extends Model
{
    protected $fillable = [
        'merchant_id',
        'name',
        'trigger_type',
        'is_active',
        'day_of_week',
        'send_hour',
        'days_offset',
        'message_template',
        'bonus_stamps',
        'bonus_points',
        'bonus_cashback',
        'birthday_reward_type',
        'birthday_reward_value',
        'birthday_reward_details',
        'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'bonus_cashback' => 'decimal:2',
            'birthday_reward_value' => 'decimal:2',
            'last_run_at' => 'datetime',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }

    public function triggerLabel(): string
    {
        return match ($this->trigger_type) {
            'weekly_schedule' => 'إشعار أسبوعي مجدول',
            'birthday' => 'تهنئة وهدية عيد الميلاد',
            'win_back' => 'استرجاع العملاء الغائبين',
            'near_reward' => 'تذكير بالاقتراب من المكافأة',
            'points_expiring' => 'تنبيه قبل انتهاء النقاط',
            default => $this->trigger_type,
        };
    }

    public function birthdayRewardLabel(): string
    {
        $value = $this->birthday_reward_value === null
            ? ''
            : rtrim(rtrim(number_format((float) $this->birthday_reward_value, 2, '.', ''), '0'), '.');

        $label = match ($this->birthday_reward_type) {
            'gift' => (string) $this->birthday_reward_details,
            'percentage_discount' => "خصم {$value}%",
            'fixed_discount' => "خصم {$value} جنيه",
            'stamps' => "{$value} ختم إضافي",
            'points' => "{$value} نقطة إضافية",
            'cashback' => "كاش باك {$value} جنيه",
            default => '',
        };

        if ($label !== '' && $this->birthday_reward_type !== 'gift' && $this->birthday_reward_details) {
            $label .= ' - '.$this->birthday_reward_details;
        }

        return $label;
    }
}
