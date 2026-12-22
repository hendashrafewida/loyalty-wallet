<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Hash;

class StaffMember extends Model
{
    protected $fillable = [
        'merchant_id',
        'branch_id',
        'name',
        'username',
        'password_hash',
        'must_change_password',
        'pin_hash',
        'role',
        'is_active',
        'last_active_at',
    ];

    protected $hidden = [
        'password_hash',
        'pin_hash',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_active_at' => 'datetime',
        ];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PassTransaction::class);
    }

    public function verifyPin(string $pin): bool
    {
        return $this->pin_hash !== null && Hash::check($pin, $this->pin_hash);
    }

    public function verifyPassword(string $password): bool
    {
        return $this->password_hash !== null && Hash::check($password, $this->password_hash);
    }
}
