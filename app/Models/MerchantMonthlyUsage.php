<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchantMonthlyUsage extends Model
{
    protected $fillable = [
        'merchant_id',
        'period_start',
        'wallet_pushes_count',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'wallet_pushes_count' => 'integer',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }
}
