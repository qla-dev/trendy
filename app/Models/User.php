<?php

namespace App\Models;

use App\Support\CustomRoles;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_USER = 'user';
    public const ROLE_KONTROLA = 'kontrola';
    public const ROLE_BRAVARIJA = 'bravarija';
    public const ROLE_PROIZVODNJA = 'proizvodnja';
    public const ROLE_SUPPLIER = 'supplier';
    public const APPLE_REVIEW_USERNAME = 'apple-test-user';

    protected $connection = 'mysql';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
        'google_id',
        'apple_id',
        'email_verified_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'nfc_card_uid',
        'apple_refresh_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'nfc_card_linked_at' => 'datetime',
        'apple_refresh_token' => 'encrypted',
    ];

    public function company(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function cncProfile()
    {
        return $this->hasOne(\App\Models\Cnc\CncUser::class, 'enalog_user_id');
    }

    public function availableCncProfile(): ?\App\Models\Cnc\CncUser
    {
        if (!$this->relationLoaded('cncProfile')) {
            if (!\App\Models\Cnc\CncUser::supportsAccountLinking()) {
                $this->setRelation('cncProfile', null);
            } else {
                $this->load('cncProfile');
            }
        }

        return $this->cncProfile;
    }

    public function isAppleReviewer(): bool
    {
        return strtolower(trim((string) $this->username)) === self::APPLE_REVIEW_USERNAME;
    }

    public function canAccessApplication(string $application): bool
    {
        // The reviewer may only sign in through the restricted mobile API.
        if ($this->isAppleReviewer()) {
            return false;
        }

        // Existing accounts continue to work while the company rollout is pending.
        $company = $this->getAttribute('company_id') === null
            ? ($this->username === 'qla.dev' ? Company::QLA : Company::TRENDY)
            : $this->company?->slug;

        return match ($company) {
            Company::QLA => $this->username === 'qla.dev',
            Company::TRENDY => $application === 'enalog',
            Company::ALKUS => $application === 'alkus',
            default => false,
        };
    }

    public function canManageAlkusUsers(): bool
    {
        return $this->canAccessApplication('alkus') && ($this->username === 'qla.dev' || $this->isAdmin());
    }

    /**
     * Get the user's role
     */
    public function getRole()
    {
        return $this->role ?? 'user';
    }

    /**
     * Check if user has specific role
     */
    public function hasRole($role)
    {
        return $this->getRole() === $role;
    }

    /**
     * Check if user is admin
     */
    public function isAdmin()
    {
        return $this->hasRole(self::ROLE_ADMIN);
    }

    public function canManageRoles(): bool
    {
        return self::isRoleManagerUsername($this->username);
    }

    public function isEnalogSuperadmin(): bool
    {
        return $this->username === 'qla.dev' && $this->isAdmin();
    }

    public function canManageCncAccess(): bool
    {
        return $this->isAdmin() && $this->canAccessApplication('enalog');
    }

    public static function isRoleManagerUsername(?string $username): bool
    {
        return in_array($username, ['Admin', 'admin', 'qla.dev'], true);
    }

    /**
     * Check if user is manager
     */
    public function isManager()
    {
        return $this->hasRole('manager');
    }

    /**
     * Check if user is employee
     */
    public function isEmployee()
    {
        return $this->hasRole('employee');
    }

    /**
     * Kontrola and Bravarija deliberately share the regular Korisnik access
     * profile; their only extra behaviour is the scanner priority transition.
     */
    public function hasRegularUserJurisdiction(): bool
    {
        return in_array($this->getRole(), [
            self::ROLE_USER,
            self::ROLE_KONTROLA,
            self::ROLE_BRAVARIJA,
        ], true);
    }

    /**
     * Roles which assign a Pantheon delivery priority when an existing work
     * order is opened from the QR scanner.
     */
    public function scanWorkOrderPriorityRole(): ?string
    {
        return match ($this->getRole()) {
            self::ROLE_KONTROLA, self::ROLE_BRAVARIJA => $this->getRole(),
            default => null,
        };
    }

    /**
     * FAZA 3 je u probnom radu: nove ekrane (Moj rad, Rad operatera, obračun
     * iz intervala) vidi samo qla.dev korisnik i lokalni korisnici iz
     * config('faza3.preview_users').
     */
    public function canSeeFaza3Preview(): bool
    {
        if ($this->isQlaDevUser()) {
            return true;
        }

        $username = strtolower(trim((string) ($this->username ?? '')));

        return $username !== '' && in_array($username, (array) config('faza3.preview_users', []), true);
    }

    /**
     * FAZA 3, task 01: operateri (uloga Proizvodnja) evidentiraju svoj rad
     * na operacijama RN-a. Admin to može radi provjere i podrške.
     */
    public function canRecordOperatorWork(): bool
    {
        return in_array($this->getRole(), [self::ROLE_PROIZVODNJA, self::ROLE_ADMIN], true)
            && $this->canSeeFaza3Preview();
    }

    /** FAZA 3 task 04: nalaz proizvodne i ulazne kontrole unosi samo Kontrola (i admin). */
    public function canRecordQuality(): bool
    {
        return in_array($this->getRole(), [self::ROLE_KONTROLA, self::ROLE_ADMIN], true)
            && $this->canSeeFaza3Preview();
    }

    /** FAZA 3 task 04/05: pregled kontrole i dorade na RN-u. */
    public function canViewQuality(): bool
    {
        return in_array($this->getRole(), [self::ROLE_KONTROLA, self::ROLE_ADMIN, self::ROLE_PROIZVODNJA], true)
            && $this->canSeeFaza3Preview();
    }

    /**
     * Check if user can access AI order module.
     */
    public function canAccessAiOrderModule(): bool
    {
        return $this->isAdmin()
            || $this->isManager()
            || $this->isEmployee()
            || $this->customRoleCanSeeAny([
                'app-order-ai-scan',
                'app-order-ai-inbox',
                'app-ai-token-history',
                'app-ai-whitelist',
            ]);
    }

    public function customRoleCanSeeAny(array $slugs): bool
    {
        $role = app(CustomRoles::class)->find((string) $this->role);
        return $role !== null && count(array_intersect($role['slugs'] ?? [], $slugs)) > 0;
    }

    public function canAccessSaraAi(): bool
    {
        return $this->isAdmin() || $this->username === 'qla.dev';
    }

    public function isQlaDevUser(): bool
    {
        $username = strtolower(trim((string) ($this->username ?? '')));
        $email = strtolower(trim((string) ($this->email ?? '')));

        return $username === 'qla.dev'
            || $email === 'colakovic.vedad@qla.dev';
    }

    /**
     * Card UIDs arrive as "c3:6e:1c:28" (Web NFC) or "C36E1C28" (POS reader);
     * both are stored as plain lowercase hex.
     */
    public static function normalizeNfcCardUid(?string $uid): string
    {
        return strtolower((string) preg_replace('/[^0-9a-fA-F]/', '', (string) $uid));
    }
}
