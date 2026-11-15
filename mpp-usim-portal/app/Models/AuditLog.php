<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    protected $primaryKey = 'log_id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'action_performed',
        'target_entity',
        'target_id',
        'timestamp',
        'details',
    ];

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
