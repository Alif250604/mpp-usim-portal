<?php

namespace App\Models;

use App\Enums\AnnouncementStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One notice, including its draft/publication state. */
class Announcement extends Model
{
    use HasFactory;

    protected $primaryKey = 'announcement_id';

    protected $fillable = ['title', 'content', 'expires_at', 'event_date'];

    protected function casts(): array
    {
        return [
            'status' => AnnouncementStatus::class,
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'event_date' => 'date',
            'revision' => 'integer',
            'poster_attachment_id' => 'integer',
        ];
    }

    /** The current poster image, if any (attachments row of this announcement). */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'poster_attachment_id', 'attachment_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by', 'user_id');
    }

    /**
     * Active student feed (blueprint): published, published_at <= now, not
     * expired, newest publication first then ID. Expiry needs no status update.
     */
    public function scopeActiveFeed(Builder $query): Builder
    {
        $now = now();

        return $query->where('status', AnnouncementStatus::Published->value)
            ->where('published_at', '<=', $now)
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->orderByDesc('published_at')
            ->orderByDesc('announcement_id');
    }
}
