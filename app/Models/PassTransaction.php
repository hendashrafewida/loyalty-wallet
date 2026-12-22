<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PassTransaction extends Model
{
    protected $fillable = [
        'merchant_id',
        'customer_pass_id',
        'branch_id',
        'staff_member_id',
        'type',
        'purchase_amount',
        'stamps_delta',
        'points_delta',
        'cashback_delta',
        'note',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'purchase_amount' => 'decimal:2',
            'cashback_delta' => 'decimal:2',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function pass(): BelongsTo
    {
        return $this->belongsTo(CustomerPass::class, 'customer_pass_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'earn_stamp' => 'إضافة ختم',
            'earn_points' => 'إضافة نقاط',
            'earn_cashback' => 'إضافة كاش باك',
            'redeem_reward' => 'استبدال مكافأة',
            'birthday_bonus' => 'هدية عيد ميلاد',
            'referral_bonus' => 'مكافأة ترشيح صديق',
            'manual_adjust' => 'تعديل يدوي',
            default => $this->type,
        };
    }
}
