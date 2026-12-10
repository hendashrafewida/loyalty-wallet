<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoyaltyProgram extends Model
{
    protected $fillable = [
        'merchant_id',
        'name',
        'type',
        'is_active',
        'stamps_required',
        'stamp_icon',
        'reward_title',
        'currency_unit',
        'points_per_unit',
        'reward_points_cost',
        'points_expiry_days',
        'cashback_percent',
        'min_redeem_amount',
        'tiers',
        'referral_enabled',
        'referral_referrer_bonus',
        'referral_friend_bonus',
        'bg_color',
        'fg_color',
        'label_color',
        'strip_image_path',
        'description',
        'promo_headline',
        'terms_text',
        'show_google_review',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'currency_unit' => 'decimal:2',
            'cashback_percent' => 'decimal:2',
            'min_redeem_amount' => 'decimal:2',
            'tiers' => 'array',
            'referral_enabled' => 'boolean',
            'show_google_review' => 'boolean',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function passes(): HasMany
    {
        return $this->hasMany(CustomerPass::class);
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'stamps' => 'كارت أختام',
            'points' => 'كارت نقاط',
            'cashback' => 'كاش باك',
            'membership' => 'عضوية VIP',
            default => 'ولاء',
        };
    }

    public function stampEmoji(): string
    {
        return match ($this->stamp_icon) {
            'coffee' => '☕',
            'burger' => '🍔',
            'pizza' => '🍕',
            'scissors' => '✂️',
            'star' => '⭐',
            'gift' => '🎁',
            default => '✨',
        };
    }

    public function defaultTiers(): array
    {
        return $this->tiers ?: [
            ['name' => 'برونزي', 'min_points' => 0, 'perk' => 'نقاط على كل زيارة'],
            ['name' => 'فضي', 'min_points' => 500, 'perk' => 'خصم 10% + أولوية عروض'],
            ['name' => 'ذهبي', 'min_points' => 1500, 'perk' => 'خصم 20% + مشروب/هدية شهرية'],
        ];
    }
}
