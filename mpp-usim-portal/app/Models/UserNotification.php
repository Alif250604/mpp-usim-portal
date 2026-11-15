<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One event notice for one recipient (blueprint `notifications` table:
 * notification_id CHAR(36) + user_id). Not Laravel's stock notification
 * schema; written only through App\Services\NotificationService.
 */
class UserNotification extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'notifications';

    protected $primaryKey = 'notification_id';

    protected $keyType = 'string';

    public $incrementing = false;

    /** created_at only. */
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function isUnread(): bool
    {
        return $this->read_at === null;
    }
}
