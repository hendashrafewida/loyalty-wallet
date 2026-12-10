<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'price_monthly',
        'currency',
        'max_branches',
        'max_customers',
        'max_monthly_pushes',
        'allows_custom_branding',
        'allows_automations',
        'allows_referrals',
        'is_active',
        'features',
    ];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'allows_custom_branding' => 'boolean',
            'allows_automations' => 'boolean',
            'allows_referrals' => 'boolean',
            'is_active' => 'boolean',
            'features' => 'array',
        ];
    }

    public function merchants(): HasMany
    {
        return $this->hasMany(Merchant::class);
    }
}
