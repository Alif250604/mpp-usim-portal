<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An official MPP/JkPA Word document that students download (decision 29, 23 Nov 2026):
 * proposal forms and guides, and the general and sponsorship letterhead templates.
 * Managed by MPP administrators; replaced versions are kept, never deleted.
 */
class TemplateDocument extends Model
{
    protected $table = 'template_documents';

    protected $primaryKey = 'document_id';

    /** Every column is set explicitly by TemplateDocumentService. */
    protected $guarded = ['*'];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_HIDDEN = 'hidden';

    public const STATUS_REPLACED = 'replaced';

    /** Category => label, in the order the groups are shown. */
    public const CATEGORIES = [
        'proposal_form' => 'Proposal forms (Borang)',
        'proposal_guide' => 'Proposal formats and guides',
        'letterhead_general' => 'Letterhead template: general official letter',
        'letterhead_sponsorship' => 'Letterhead template: sponsorship request',
    ];

    /** Categories offered on the event proposal pages (and in the proposal zip). */
    public const PROPOSAL_CATEGORIES = ['proposal_form', 'proposal_guide'];

    /** Letterhead request type (config portal.letterhead_templates) => template category. */
    public const LETTERHEAD_CATEGORIES = [
        'general' => 'letterhead_general',
        'sponsorship' => 'letterhead_sponsorship',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by', 'user_id');
    }

    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_id', 'document_id');
    }

    /** Documents currently offered, in display order. */
    public function scopeOffered(Builder $query, string ...$categories): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE)
            ->when($categories !== [], fn (Builder $q) => $q->whereIn('category', $categories))
            ->orderByRaw("FIELD(category, '".implode("','", array_keys(self::CATEGORIES))."')")
            ->orderBy('sort_order')->orderBy('title')->orderBy('document_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    /** "45 KB" / "1.0 MB". */
    public function sizeLabel(): string
    {
        return $this->file_size < 1048576
            ? max(1, (int) round($this->file_size / 1024)).' KB'
            : number_format($this->file_size / 1048576, 1).' MB';
    }
}
