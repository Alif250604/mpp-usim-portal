<?php

namespace App\Models;

use App\Enums\AduanPriority;
use App\Enums\AduanStatus;
use App\Enums\AttachmentEntity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * One private complaint/feedback report. Readable only by the submitting
 * student and active MPP administrators (EAduanPolicy) — not the System Owner.
 */
class EAduan extends Model
{
    use HasFactory;

    protected $table = 'e_aduan';

    protected $primaryKey = 'complaint_id';

    /** priority and status are set by an administrator through EAduanService. */
    protected $fillable = ['title', 'description', 'category', 'location'];

    protected function casts(): array
    {
        return [
            'priority' => AduanPriority::class,
            'status' => AduanStatus::class,
            'revision' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'entity', 'entity_type', 'entity_id', 'complaint_id');
    }

    public function getMorphClass(): string
    {
        return AttachmentEntity::EAduan->value;
    }
}
