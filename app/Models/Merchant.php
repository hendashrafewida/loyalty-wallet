<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Merchant extends Model
{
    protected $fillable = [
        'plan_id',
        'name',
        'slug',
        'category',
        'phone',
        'email',
        'logo_path',
        'google_review_url',
        'subscription_status',
        'trial_ends_at',
        'subscription_started_at',
        'subscription_renews_at',
        'renewal_reminder_sent_at',
        'wallet_mode',
        'apple_pass_type_id',
        'apple_team_id',
        'apple_cert_path',
        'apple_cert_password',
        'apple_wwdr_path',
        'google_issuer_id',
        'google_class_id',
        'google_service_account_path',
        'is_active',
        'is_featured_demo',
    ];

    protected $hidden = [
        'apple_cert_password',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'subscription_started_at' => 'datetime',
            'subscription_renews_at' => 'datetime',
            'renewal_reminder_sent_at' => 'datetime',
            'is_active' => 'boolean',
            'is_featured_demo' => 'boolean',
            'apple_cert_password' => 'encrypted',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function loyaltyPrograms(): HasMany
    {
        return $this->hasMany(LoyaltyProgram::class);
    }

    public function activeProgram(): HasOne
    {
        return $this->hasOne(LoyaltyProgram::class)->where('is_active', true)->latestOfMany();
    }

    public function staffMembers(): HasMany
    {
        return $this->hasMany(StaffMember::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function passes(): HasMany
    {
        return $this->hasMany(CustomerPass::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PassTransaction::class);
    }

    public function automations(): HasMany
    {
        return $this->hasMany(Automation::class);
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }

    public function categoryLabel(): string
    {
        return match ($this->category) {
            'cafe' => 'كافيه',
            'restaurant' => 'مطعم',
            'retail' => 'متجر / بوتيك',
            'salon' => 'صالون تجميل / حلاقة',
            default => 'نشاط تجاري',
        };
    }

    public function hasAppleProductionCredentials(): bool
    {
        $cert = $this->apple_cert_path ?: config('wallet.apple.cert_path');
        $wwdr = $this->apple_wwdr_path ?: config('wallet.apple.wwdr_path');

        return $this->wallet_mode === 'production'
            && is_string($cert) && is_file($cert)
            && is_string($wwdr) && is_file($wwdr);
    }

    public function hasGoogleProductionCredentials(): bool
    {
        $sa = $this->google_service_account_path ?: config('wallet.google.service_account_path');

        return $this->wallet_mode === 'production'
            && is_string($sa) && is_file($sa);
    }

    public function enforceExpiredSubscription(): bool
    {
        $renewalDate = $this->subscription_status === 'trial'
            ? $this->trial_ends_at
            : $this->subscription_renews_at;

        if ($renewalDate && $renewalDate->isPast() && in_array($this->subscription_status, ['trial', 'active'], true)) {
            $this->update([
                'subscription_status' => 'suspended',
                'is_active' => false,
            ]);

            $this->notificationLogs()->create([
                'channel' => 'dashboard_subscription',
                'title' => 'انتهت صلاحية الاشتراك',
                'message' => "انتهى اشتراكك في باقة {$this->plan?->name}. يرجى تجديد الاشتراك لاستعادة الخدمة.",
                'status' => 'sent',
                'sent_at' => now(),
            ]);

            return true;
        }

        return false;
    }
}
