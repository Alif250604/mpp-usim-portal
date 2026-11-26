<?php

namespace App\Models;

use App\Enums\AttachmentEntity;
use App\Enums\LetterheadStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * One request for an official letterhead. `file_path` is the single canonical
 * private location of the issued PDF; attachments are supporting input only.
 */
class LetterheadRequest extends Model
{
    use HasFactory;

    protected $primaryKey = 'request_id';

    /** status/issued_by/issued_at/file_path are set only by LetterheadService. */
    protected $fillable = ['purpose', 'template_type', 'date_needed'];

    /** Internal storage path, never a public URL. */
    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return [
            'status' => LetterheadStatus::class,
            'date_needed' => 'date',
            'issued_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by', 'user_id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'entity', 'entity_type', 'entity_id', 'request_id');
    }

    /**
     * The pending queue's order, shared by the administrator's list and the dashboard (decision 36): the soonest
     * "date needed" first, requests without one after them, then the oldest.
     */
    public static function orderPendingQueue(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->orderByRaw('date_needed IS NULL')->orderBy('date_needed')->orderBy('created_at');
    }

    public function isIssued(): bool
    {
        return $this->status === LetterheadStatus::Issued;
    }

    public function getMorphClass(): string
    {
        return AttachmentEntity::LetterheadRequest->value;
    }
}
