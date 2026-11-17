<?php

namespace App\Models;

use App\Enums\ProgramStatus;
use App\Enums\RegistrationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One recruitment opportunity. There is no stored "slots remaining": capacity
 * is always computed from registered + attended rows.
 */
class VolunteerProgram extends Model
{
    use HasFactory;

    protected $primaryKey = 'program_id';

    protected $fillable = ['title', 'description', 'venue', 'event_date', 'slots', 'deadline', 'registered_message', 'group_link'];

    /** Registration statuses that consume a place. */
    public const CAPACITY_STATUSES = [RegistrationStatus::Registered, RegistrationStatus::Attended];

    protected function casts(): array
    {
        return [
            'status' => ProgramStatus::class,
            'event_date' => 'date',
            'deadline' => 'date',
            'slots' => 'integer',
            'poster_attachment_id' => 'integer',
        ];
    }

    /** The current poster image, if any (attachments row of this program). */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'poster_attachment_id', 'attachment_id');
    }

    /** True when registered volunteers have a message or a group link to see. */
    public function hasVolunteerInfo(): bool
    {
        return filled($this->registered_message) || filled($this->group_link);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(VolunteerRegistration::class, 'program_id', 'program_id');
    }

    public function capacityRegistrations(): HasMany
    {
        return $this->registrations()->whereIn('status', array_map(fn ($s) => $s->value, self::CAPACITY_STATUSES));
    }

    /**
     * The deadline is an inclusive campus date: registration closes at the start
     * of the following date in Asia/Kuala_Lumpur. Returned as a UTC instant.
     */
    public function registrationClosesAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->deadline->toDateString(), config('app.display_timezone'))
            ->addDay()
            ->utc();
    }

    public function deadlineHasPassed(): bool
    {
        return ! now()->utc()->lt($this->registrationClosesAt());
    }

    /** True from the start of the event's campus date (Asia/Kuala_Lumpur). */
    public function eventDateReached(): bool
    {
        $today = now()->setTimezone(config('app.display_timezone'))->toDateString();

        return $this->event_date->toDateString() <= $today;
    }

    /** Places still available, from the actual registered + attended count. */
    public function placesLeft(int $taken): int
    {
        return max(0, $this->slots - $taken);
    }

    /**
     * What a student sees for this program (VOL-02/03/06), in priority order.
     * Full is computed from the live count; there is no stored "full" status.
     */
    public function availabilityFor(int $taken): string
    {
        return match (true) {
            $this->status === ProgramStatus::Completed => 'completed',
            $this->status === ProgramStatus::Closed => 'closed',
            $this->deadlineHasPassed() => 'deadline_passed',
            $taken >= $this->slots => 'full',
            default => 'open',
        };
    }
}
