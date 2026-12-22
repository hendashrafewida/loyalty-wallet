<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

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
        $cert = $this->resolvedAppleCertPath();
        $wwdr = $this->resolvedAppleWwdrPath();
        $passTypeId = $this->resolvedApplePassTypeId();
        $teamId = $this->resolvedAppleTeamId();

        return $this->wallet_mode === 'production'
            && $cert !== null
            && $wwdr !== null
            && $passTypeId !== ''
            && $teamId !== ''
            && $teamId !== 'TEAMID1234';
    }

    public function hasGoogleProductionCredentials(): bool
    {
        $sa = $this->resolvedGoogleServiceAccountPath();
        $issuerId = $this->resolvedGoogleIssuerId();

        return $this->wallet_mode === 'production'
            && $sa !== null
            && $issuerId !== ''
            && $issuerId !== '3388000000022222222';
    }

    public function resolvedAppleCertPath(): ?string
    {
        return $this->resolveWalletFilePath($this->apple_cert_path, config('wallet.apple.cert_path'));
    }

    public function resolvedAppleWwdrPath(): ?string
    {
        return $this->resolveWalletFilePath($this->apple_wwdr_path, config('wallet.apple.wwdr_path'));
    }

    public function resolvedGoogleServiceAccountPath(): ?string
    {
        return $this->resolveWalletFilePath($this->google_service_account_path, config('wallet.google.service_account_path'));
    }

    public function resolvedApplePassTypeId(): string
    {
        return trim((string) ($this->apple_pass_type_id ?: config('wallet.apple.pass_type_identifier')));
    }

    public function resolvedAppleTeamId(): string
    {
        return trim((string) ($this->apple_team_id ?: config('wallet.apple.team_identifier')));
    }

    public function resolvedGoogleIssuerId(): string
    {
        return trim((string) ($this->google_issuer_id ?: config('wallet.google.issuer_id')));
    }

    public function googleServiceAccountEmail(): ?string
    {
        $saPath = $this->resolvedGoogleServiceAccountPath();
        if ($saPath === null) {
            return null;
        }

        $decoded = json_decode((string) @file_get_contents($saPath), true);

        return is_array($decoded) && is_string($decoded['client_email'] ?? null)
            ? $decoded['client_email']
            : null;
    }

    /**
     * @return array<int, string>
     */
    public function appleReadinessIssues(): array
    {
        $issues = [];
        if ($this->wallet_mode !== 'production') {
            $issues[] = 'وضع التشغيل ما زال Sandbox (للمعاينة فقط).';
        }
        if ($this->resolvedApplePassTypeId() === '') {
            $issues[] = 'Pass Type Identifier غير مُدخل.';
        }
        if ($this->resolvedAppleTeamId() === '' || $this->resolvedAppleTeamId() === 'TEAMID1234') {
            $issues[] = 'Apple Team ID الفعلي غير مُدخل.';
        }
        if ($this->resolvedAppleCertPath() === null) {
            $issues[] = 'ملف شهادة Pass Type (.p12) غير مرفوع أو غير موجود.';
        }
        if ($this->resolvedAppleWwdrPath() === null) {
            $issues[] = 'ملف Apple WWDR CA (.pem) غير مرفوع أو غير موجود.';
        }
        if (! str_starts_with(strtolower((string) config('app.url')), 'https://')) {
            $issues[] = 'رابط الموقع APP_URL ليس HTTPS؛ أجهزة iPhone تشترط HTTPS لتحديث البطاقات.';
        }

        return $issues;
    }

    /**
     * @return array<int, string>
     */
    public function googleReadinessIssues(): array
    {
        $issues = [];
        if ($this->wallet_mode !== 'production') {
            $issues[] = 'وضع التشغيل ما زال Sandbox (للمعاينة فقط).';
        }
        if ($this->resolvedGoogleIssuerId() === '' || $this->resolvedGoogleIssuerId() === '3388000000022222222') {
            $issues[] = 'Google Issuer ID الفعلي غير مُدخل.';
        }
        if ($this->resolvedGoogleServiceAccountPath() === null) {
            $issues[] = 'ملف Google Service Account (.json) غير مرفوع أو غير موجود.';
        }
        if (! str_starts_with(strtolower((string) config('app.url')), 'https://')) {
            $issues[] = 'رابط الموقع APP_URL ليس HTTPS؛ خوادم Google ترفض روابط الشعارات المحلية أو غير المشفرة.';
        }

        return $issues;
    }

    private function resolveWalletFilePath(?string $primary, ?string $fallback): ?string
    {
        foreach ([$primary, $fallback] as $candidate) {
            if (! is_string($candidate) || trim($candidate) === '') {
                continue;
            }
            $candidate = trim($candidate);

            if (is_file($candidate)) {
                return $candidate;
            }

            if (Storage::disk('local')->exists($candidate)) {
                $resolved = Storage::disk('local')->path($candidate);
                if (is_file($resolved)) {
                    return $resolved;
                }
            }

            $legacyStoragePath = storage_path('app/'.ltrim($candidate, '/\\'));
            if (is_file($legacyStoragePath)) {
                return $legacyStoragePath;
            }

            // Recover paths previously saved with storage_path('app/...') while stored on local disk (app/private/...).
            $appPrefix = storage_path('app').DIRECTORY_SEPARATOR;
            $normalizedCandidate = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $candidate);
            if (str_starts_with($normalizedCandidate, $appPrefix)) {
                $relative = substr($normalizedCandidate, strlen($appPrefix));
                if (Storage::disk('local')->exists($relative)) {
                    $resolved = Storage::disk('local')->path($relative);
                    if (is_file($resolved)) {
                        return $resolved;
                    }
                }
            }
        }

        return null;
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
