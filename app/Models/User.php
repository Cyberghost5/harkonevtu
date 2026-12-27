<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Database\Eloquent\SoftDeletes;

use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'username', 'email', 'phone', 'password', 'google_id', 'user_type', 'role', 'role_id', 'is_admin', 'is_super_admin', 'is_active', 'referral_code', 'referred_by', 'transaction_pin', 'low_balance_notification', 'kyc_status', 'avatar', 'bank_name', 'bank_account_number', 'bank_account_name', 'fcm_device_token', 'device_type'])]
#[Hidden(['password', 'remember_token', 'transaction_pin'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $appends = [
        'has_pin',
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (empty($user->referral_code)) {
                do {
                    $refCode = strtoupper(Str::random(8));
                } while (static::where('referral_code', $refCode)->exists());
                $user->referral_code = $refCode;
            }
        });

        static::deleting(function (User $user) {
            if (!$user->isForceDeleting()) {
                $user->forceFill([
                    'is_active'        => false,
                    'remember_token'   => null,
                    'fcm_device_token' => null,
                ])->saveQuietly();
            }

            $user->tokens()->delete();

            if (\Illuminate\Support\Facades\Schema::hasTable('sessions')) {
                \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $user->id)->delete();
            }
        });
    }

    // ─── Relationships ────────────────────────────────────────────────────────

    public function assignedRole(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function serviceTransactions(): HasMany
    {
        return $this->hasMany(ServiceTransaction::class);
    }

    public function webauthnCredentials(): HasMany
    {
        return $this->hasMany(WebauthnCredential::class);
    }

    public function airtimeToCashRequests(): HasMany
    {
        return $this->hasMany(AirtimeToCashRequest::class);
    }

    public function printedVouchers(): HasMany
    {
        return $this->hasMany(PrintedVoucher::class);
    }

    public function loginLogs(): HasMany
    {
        return $this->hasMany(UserLoginLog::class);
    }

    public function virtualAccounts(): HasMany
    {
        return $this->hasMany(VirtualAccount::class);
    }

    public function beneficiaries(): HasMany
    {
        return $this->hasMany(Beneficiary::class);
    }

    public function bulkSmsCampaigns(): HasMany
    {
        return $this->hasMany(BulkSmsCampaign::class);
    }

    // ─── PIN Helpers ──────────────────────────────────────────────────────────

    public function hasPinSet(): bool
    {
        return !is_null($this->transaction_pin);
    }

    public function getHasPinAttribute(): bool
    {
        return !empty($this->transaction_pin);
    }

    public function verifyPin(string $pin): bool
    {
        $verifiedAt = session('biometric_verified_at');
        if ($verifiedAt && now()->diffInSeconds($verifiedAt) < 30) {
            session()->forget('biometric_verified_at');
            return true;
        }
        return $this->transaction_pin && Hash::check($pin, $this->transaction_pin);
    }

    public function hasVerifiedPhone(): bool
    {
        return !is_null($this->phone_verified_at);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    public function isAgent(): bool
    {
        return $this->user_type === 'agent' || $this->role === 'agent';
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin || $this->role === 'super_admin';
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin || $this->isSuperAdmin();
    }

    public function isStaffAdmin(): bool
    {
        return (bool) $this->is_admin && !$this->isSuperAdmin();
    }

    public function roleName(): string
    {
        if ($this->isSuperAdmin()) {
            return 'Super Admin';
        }
        if ($this->assignedRole) {
            return $this->assignedRole->name;
        }
        if ($this->isStaffAdmin()) {
            return 'Admin';
        }
        if ($this->isAgent()) {
            return 'Agent';
        }
        return 'User';
    }

    /**
     * Check if user has a specific permission slug.
     */
    public function hasPermission(string $permission): bool
    {
        // 1. Super Admin has all permissions unconditionally
        if ($this->isSuperAdmin()) {
            return true;
        }

        // 2. Non-admins have no admin permissions
        if (!$this->isAdmin()) {
            return false;
        }

        // 3. Check assigned role permissions
        $role = $this->assignedRole;
        if (!$role && $this->role_id) {
            $role = Role::with('permissions')->find($this->role_id);
        }

        if ($role) {
            return $role->hasPermission($permission);
        }

        // 4. Fallback for staff admins without a role assigned yet
        return !in_array($permission, ['roles.delete', 'admins.delete', 'settings.api-keys']);
    }

    /**
     * Check if user can perform a specific CRUD action on a module.
     * e.g. canAccess('users', 'create') or canAccess('funding', 'update')
     */
    public function canAccess(string $module, string $action = 'read'): bool
    {
        return $this->hasPermission(strtolower($module) . '.' . strtolower($action));
    }

    /**
     * Check if user has an assigned role by slug or name.
     */
    public function hasRole(string|array $roles): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $roles = (array) $roles;
        $currentRoleSlug = $this->assignedRole?->slug ?? $this->role;

        return in_array($currentRoleSlug, $roles);
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    public function displayName(): string
    {
        return $this->username ?? $this->name;
    }

    public function initials(): string
    {
        $parts = array_values(array_filter(explode(' ', trim($this->name ?? ''))));
        if (count($parts) >= 2) {
            return strtoupper(
                mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1)
            );
        }
        $fallback = $parts[0] ?? $this->username ?? 'U';
        return strtoupper(mb_substr($fallback, 0, 2));
    }

    /**
     * Get full URL for user avatar or null if not set.
     */
    public function getAvatarAttribute($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return $value;
        }

        $cleanPath = ltrim(preg_replace('#^storage/#', '', $value), '/');
        return asset('storage/' . $cleanPath);
    }

    // ─── Custom Notifications ─────────────────────────────────────────────────

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification());
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    // ─── Casts ───────────────────────────────────────────────────────────────

    protected function casts(): array
    {
        return [
            'email_verified_at'         => 'datetime',
            'phone_verified_at'         => 'datetime',
            'password'                  => 'hashed',
            'is_admin'                  => 'boolean',
            'is_super_admin'            => 'boolean',
            'is_active'                 => 'boolean',
            'low_balance_notification'  => 'boolean',
            'referral_commission_paid'  => 'boolean',
        ];
    }
}
