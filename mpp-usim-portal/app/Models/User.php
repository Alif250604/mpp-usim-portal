<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Jobs\SendAccountEmail;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * One login identity (schema.mysql.sql: users).
 *
 * Authentication mapping: the password column is `password_hash`
 * ($authPasswordName); sign-in accepts a normalised email OR matric number
 * (decision 16 Nov 2026). Laravel's Notifiable trait is deliberately NOT
 * used: in-app notifications use the blueprint `notifications` table via
 * App\Services\NotificationService.
 */
class User extends Authenticatable implements CanResetPassword
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory;

    // Role and status stay plain strings on this model (used widely by Journey 1
    // code); the allowed values are centralised in the UserRole/AccountStatus enums.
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
    /**
     * Placeholder domain for a rejected account whose matric number and email the Owner released
     * (review 17 Nov 2026, impersonated registrations). ".invalid" is reserved and never
     * deliverable (RFC 2606), and public registration only accepts usim.edu.my, so no real
     * account can ever have it.
     */
    public const RELEASED_EMAIL_DOMAIN = 'released.invalid';

    public const MATRIC_RULE = 'digits:7';

    /** Malaysian mobile numbers after normalisePhone(): 01 + 8 or 9 digits (19 Nov 2026). */
    public const PHONE_RULE = 'regex:/^01[0-9]{8,9}$/';

    public const PHONE_RULE_MESSAGE = 'Enter a Malaysian mobile number, for example 012-345 6789.';

    public const MATRIC_RULE_MESSAGE = 'The matric number must be exactly 7 digits, for example 1234567.';

    /** Wrong passwords in a row that lock the account until its password is reset (20 Nov 2026). */
    public const MAX_FAILED_LOGINS = 3;

    public const LOCKED_MESSAGE = 'This account is locked after 3 wrong passwords. Use "Forgot password?" to reset your password, which unlocks it.';

    public function isLockedOut(): bool
    {
        return (int) $this->failed_login_attempts >= self::MAX_FAILED_LOGINS;
    }

    /** Appearance choices in Settings (20 Nov 2026). "Same as my device" was removed on 21 Nov 2026: NULL now shows Light. */
    public const THEMES = ['light' => 'Light', 'dark' => 'Dark'];

    protected $primaryKey = 'user_id';

    /** Blueprint column name for the hashed password. */
    protected $authPasswordName = 'password_hash';

    /**
     * Role, status and verification fields are deliberately NOT mass assignable:
     * they are only set through explicit, authorised service code paths.
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'matric_no',
        'faculty',
        'phone_no',
        'email',
        'password_hash',
    ];

    protected $hidden = [
        'password_hash',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'verified_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'closed_at' => 'datetime',
            'broadcast_emails' => 'boolean',
        ];
    }

    /** Store absent matric numbers as NULL and trim them (blueprint conventions). */
    protected function setMatricNoAttribute(?string $value): void
    {
        $value = $value === null ? null : trim($value);
        $this->attributes['matric_no'] = $value === '' ? null : $value;
    }

    /** Emails are normalised (trimmed, lower-case) before uniqueness checks. */
    protected function setEmailAttribute(string $value): void
    {
        $this->attributes['email'] = self::normaliseEmail($value);
    }

    /** "+60 12-345 6789", "012 345 6789" and "60123456789" all become "0123456789". */
    public static function normalisePhone(?string $value): ?string
    {
        $digits = preg_replace('/[\s\-().]/', '', trim((string) $value));
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '+60')) {
            $digits = '0'.substr($digits, 3);
        } elseif (str_starts_with($digits, '601')) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits;
    }

    public static function normaliseEmail(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    /** Same rule as sign-in: an e-mail (normalised) or a matric number, never a name. */
    public static function findByLoginIdentifier(string $identifier): ?self
    {
        $identifier = trim($identifier);

        if ($identifier === '') {
            return null;
        }

        return str_contains($identifier, '@')
            ? self::query()->where('email', self::normaliseEmail($identifier))->first()
            : self::query()->where('matric_no', $identifier)->first();
    }

    /** Faculty name for display (App\Support\Faculty), or null when none is recorded. */
    public function facultyName(): ?string
    {
        return \App\Support\Faculty::name($this->faculty);
    }

    /** A student account made before 19 Nov 2026 must still add its faculty and phone number. */
    public function profileIncomplete(): bool
    {
        return $this->role === self::ROLE_STUDENT && $this->closed_at === null
            && ($this->faculty === null || $this->phone_no === null);
    }

    /** Shown as 012-345 6789 (or 011-2345 6789). */
    public function phoneForDisplay(): ?string
    {
        $p = $this->phone_no;
        if ($p === null || ! preg_match('/^01[0-9]{8,9}$/', $p)) {
            return $p;
        }

        return substr($p, 0, 3).'-'.substr($p, 3, strlen($p) - 7).' '.substr($p, -4);
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->first_name.' '.$this->last_name)) ?: [];

        return mb_strtoupper(implode('', array_map(fn ($w) => mb_substr($w, 0, 1), array_slice($parts, 0, 2)))) ?: '?';
    }

    // ---- Relationships ---------------------------------------------------

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by', 'user_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'user_id', 'user_id');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class, 'user_id', 'user_id');
    }

    /** Decisions recorded by this administrator. */
    public function proposalReviews(): HasMany
    {
        return $this->hasMany(ProposalReview::class, 'reviewer_id', 'user_id');
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class, 'published_by', 'user_id');
    }

    public function eAduanReports(): HasMany
    {
        return $this->hasMany(EAduan::class, 'user_id', 'user_id');
    }

    public function letterheadRequests(): HasMany
    {
        return $this->hasMany(LetterheadRequest::class, 'user_id', 'user_id');
    }

    public function issuedLetterheads(): HasMany
    {
        return $this->hasMany(LetterheadRequest::class, 'issued_by', 'user_id');
    }

    public function volunteerProgramsCreated(): HasMany
    {
        return $this->hasMany(VolunteerProgram::class, 'created_by', 'user_id');
    }

    public function volunteerRegistrations(): HasMany
    {
        return $this->hasMany(VolunteerRegistration::class, 'user_id', 'user_id');
    }

    public function uploadedAttachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'uploaded_by', 'user_id');
    }

    public function portalNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class, 'user_id', 'user_id');
    }

    // ---- Helpers ---------------------------------------------------------

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /** What to show as this person's sign-in identifier. */
    public function loginIdentifier(): string
    {
        return $this->role === self::ROLE_STUDENT && $this->matric_no ? $this->matric_no : $this->email;
    }

    /** True once the student deleted (closed and anonymised) their own account. */
    public function isClosedByHolder(): bool
    {
        return $this->closed_at !== null;
    }

    /** True once the holder opened the verification link sent to this address (decision 18 Nov 2026). */
    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function markEmailVerified(): void
    {
        $this->forceFill(['email_verified_at' => now()]);
    }

    /** Password broker contract: the reset link goes to the account e-mail. */
    public function getEmailForPasswordReset(): string
    {
        return $this->email;
    }

    /** Password broker contract: the link is e-mailed through the queue (never shown on screen). */
    public function sendPasswordResetNotification($token): void
    {
        SendAccountEmail::dispatch($this->getKey(), SendAccountEmail::RESET, $token);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** True once the Owner released this rejected account's matric number and email. */
    public function identifiersReleased(): bool
    {
        return str_ends_with((string) $this->email, '@'.self::RELEASED_EMAIL_DOMAIN);
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** Active account with the given role: the check every service operation uses. */
    private function activeWithRole(string $role): bool
    {
        return $this->isActive() && $this->role === $role;
    }

    public function isActiveStudent(): bool
    {
        return $this->activeWithRole(self::ROLE_STUDENT);
    }

    public function isActiveAdmin(): bool
    {
        return $this->activeWithRole(self::ROLE_ADMIN);
    }

    public function isActiveOwner(): bool
    {
        return $this->activeWithRole(self::ROLE_OWNER);
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            UserRole::Student->value => 'Student',
            UserRole::Admin->value => 'MPP Administrator',
            UserRole::Owner->value => 'System Owner',
            default => ucfirst($role),
        };
    }

    public static function statusLabel(string $status): string
    {
        return AccountStatus::labelFor($status);
    }
}
