<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recorded action. Append-only; written only through App\Services\AuditLogger,
 * whose details allowlist keeps secrets and complaint content out.
 */
class AuditLog extends Model
{
    use AppendOnly;

    protected $table = 'audit_logs';

    protected $primaryKey = 'log_id';

    /** Uses the `timestamp` column instead of created_at/updated_at. */
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'timestamp' => 'datetime',
            'details' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    /** Human-readable label for an action name. */
    public static function actionLabel(string $action): string
    {
        return match ($action) {
            'account_registered' => 'Account registered',
            'account_approved' => 'Account approved',
            'account_rejected' => 'Account rejected',
            'account_status_changed' => 'Account status changed',
            'account_role_changed' => 'Account role changed',
            'owner_created' => 'Owner account created (setup)',
            'login' => 'Signed in',
            'logout' => 'Signed out',
            default => ucfirst(str_replace('_', ' ', $action)),
        };
    }
}
