<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A submission window the MPP opens for event proposals (20 Nov 2026).
 *
 * It opens and closes by itself on its dates (Malaysia time), and an MPP administrator can open or
 * close it by hand at any time: mode 'auto' follows the dates, 'open' is open now, 'closed' is closed now.
 */
class ProposalPhase extends Model
{
    public const MODES = ['auto', 'open', 'closed'];

    protected $primaryKey = 'phase_id';

    protected $fillable = ['name', 'starts_on', 'ends_on'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class, 'phase_id', 'phase_id');
    }

    /** Today's date in Malaysia time, the clock the dates are written in. */
    public static function today(): string
    {
        return now()->setTimezone(config('app.display_timezone'))->toDateString();
    }

    public function isOpen(?string $today = null): bool
    {
        return match ($this->mode) {
            'open' => true,
            'closed' => false,
            default => $this->starts_on !== null && $this->ends_on !== null
                && $this->starts_on->toDateString() <= ($today ??= self::today())
                && $this->ends_on->toDateString() >= $today,
        };
    }

    /** The phase a new proposal goes into: the one that is open now, or null when submissions are closed. */
    public static function current(): ?self
    {
        $today = self::today();

        // Two open phases should not happen (the portal refuses it), but if the clock makes it so,
        // the one the MPP opened by hand wins, then the earlier start.
        return self::query()->get()->filter(fn (self $p) => $p->isOpen($today))
            ->sortBy(fn (self $p) => [$p->mode === 'open' ? 0 : 1, $p->starts_on?->toDateString() ?? '9999'])->first();
    }

    /** The next phase that will open by its dates, for the "opens on" message. */
    public static function next(): ?self
    {
        return self::query()->where('mode', 'auto')->where('starts_on', '>', self::today())->orderBy('starts_on')->first();
    }

    /** @return Collection<int, self> every phase that is open now */
    public static function openNow(): Collection
    {
        $today = self::today();

        return self::query()->get()->filter(fn (self $p) => $p->isOpen($today))->values();
    }

    /** What a student is told when no phase is open. */
    public static function closedMessage(): string
    {
        $next = self::next();

        return 'Proposal submissions are closed right now. '
            .($next ? "{$next->name} opens on {$next->starts_on->format('d M Y')}." : 'The MPP has not opened a phase yet.');
    }

    /** "01 Dec 2026 to 31 Dec 2026", or a note when no dates are set. */
    public function timeline(): string
    {
        return $this->starts_on && $this->ends_on
            ? $this->starts_on->format('d M Y').' to '.$this->ends_on->format('d M Y')
            : 'No dates set';
    }

    /** @return array{label: string, class: string} what the MPP and students are told about this phase */
    public function state(): array
    {
        $today = self::today();

        return match (true) {
            $this->mode === 'open' => ['label' => 'Open (opened by the MPP)', 'class' => 'text-bg-success'],
            $this->mode === 'closed' => ['label' => 'Closed (closed by the MPP)', 'class' => 'text-bg-secondary'],
            $this->starts_on === null => ['label' => 'Closed (no dates set)', 'class' => 'text-bg-secondary'],
            $this->isOpen($today) => ['label' => 'Open until '.$this->ends_on->format('d M Y'), 'class' => 'text-bg-success'],
            $this->starts_on->toDateString() > $today => ['label' => 'Opens on '.$this->starts_on->format('d M Y'), 'class' => 'text-bg-info'],
            default => ['label' => 'Closed on '.$this->ends_on->format('d M Y'), 'class' => 'text-bg-secondary'],
        };
    }

    /** Suggested name for the Add phase box. */
    public static function nextName(): string
    {
        $n = self::count() + 1;
        while (self::where('name', 'Phase '.$n)->exists()) {
            $n++;
        }

        return 'Phase '.$n;
    }
}
