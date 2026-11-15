<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_STUDENT = 'student';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_OWNER = 'owner';

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_SUSPENDED = 'suspended';

    public const ROLES = [self::ROLE_STUDENT, self::ROLE_ADMIN, self::ROLE_OWNER];
    public const STATUSES = [self::STATUS_PENDING, self::STATUS_ACTIVE, self::STATUS_REJECTED, self::STATUS_SUSPENDED];

    /**
     * USIM email addresses only: usim.edu.my and its subdomains
     * (e.g. raudah.usim.edu.my for students). Decided 16 Nov 2026.
     */
    public const EMAIL_RULE = 'regex:/@([a-z0-9-]+\.)*usim\.edu\.my$/i';

    public const EMAIL_RULE_MESSAGE = 'Use your USIM email address (ending in usim.edu.my, for example @raudah.usim.edu.my).';

    /** USIM matric numbers are exactly 7 digits, e.g. 1234567. */
    public const MATRIC_RULE = 'digits:7';

    public const MATRIC_RULE_MESSAGE = 'The matric number must be exactly 7 digits, for example 1234567.';

    protected $primaryKey = 'user_id';

    /** Thesis column name for the hashed password. */
    protected $authPasswordName = 'password_hash';

    /** "Remember me" is not offered, so no remember-token column exists. */
    protected $rememberTokenName = '';

    /**
     * Role, status and portal_id are deliberately NOT mass assignable:
     * they are only set through explicit, authorised code paths.
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'matric_no',
        'email',
        'password_hash',
    ];

    protected $hidden = [
        'password_hash',
    ];

    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
        ];
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'user_id', 'user_id');
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /** The identifier this user signs in with. */
    public function loginIdentifier(): ?string
    {
        return $this->role === self::ROLE_STUDENT ? $this->matric_no : $this->portal_id;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            self::ROLE_STUDENT => 'Student',
            self::ROLE_ADMIN => 'MPP Administrator',
            self::ROLE_OWNER => 'System Owner',
            default => ucfirst($role),
        };
    }

    public static function statusLabel(string $status): string
    {
        return ucfirst($status);
    }

    /**
     * Next portal ID for a privileged role, e.g. ADM0001 / OWN0001.
     * Called inside a transaction with a lock by the caller.
     */
    public static function nextPortalId(string $role): string
    {
        $prefix = $role === self::ROLE_OWNER ? 'OWN' : 'ADM';

        $last = static::query()
            ->where('portal_id', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('portal_id')
            ->value('portal_id');

        $next = $last ? ((int) substr($last, 3)) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
