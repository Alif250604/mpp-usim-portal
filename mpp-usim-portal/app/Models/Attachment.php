<?php

namespace App\Models;

use App\Enums\AttachmentEntity;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Metadata of one stored input file. The (entity_type, entity_id) parent is
 * application-enforced (AttachmentService), not a physical FK. Stored files
 * are immutable, so metadata rows are append-only.
 */
class Attachment extends Model
{
    use AppendOnly, HasFactory;

    protected $primaryKey = 'attachment_id';

    /** uploaded_at only. */
    public $timestamps = false;

    protected $guarded = ['*'];

    /** Internal storage location is never serialised. */
    protected $hidden = ['storage_path'];

    protected function casts(): array
    {
        return [
            'entity_type' => AttachmentEntity::class,
            'submission_version' => 'integer',
            'file_size' => 'integer',
            'uploaded_at' => 'datetime',
        ];
    }

    public function parent(): MorphTo
    {
        return $this->morphTo('entity', 'entity_type', 'entity_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by', 'user_id');
    }
}
