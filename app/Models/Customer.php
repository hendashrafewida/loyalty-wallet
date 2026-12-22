<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = [
        'merchant_id',
        'name',
        'phone',
        'email',
        'email_verified_at',
        'birthday',
        'referral_code',
        'referred_by_customer_id',
        'referral_rewarded_at',
        'total_visits',
        'total_spent',
        'last_visit_at',
        'show_in_demo',
    ];

    protected function casts(): array
    {
        return [
            'birthday' => 'date',
            'email_verified_at' => 'datetime',
            'referral_rewarded_at' => 'datetime',
            'last_visit_at' => 'datetime',
            'total_spent' => 'decimal:2',
            'show_in_demo' => 'boolean',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'referred_by_customer_id');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Customer::class, 'referred_by_customer_id');
    }

    public function passes(): HasMany
    {
        return $this->hasMany(CustomerPass::class);
    }
}
