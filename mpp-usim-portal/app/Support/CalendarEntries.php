<?php

namespace App\Support;

use App\Enums\ProgramStatus;
use App\Models\Announcement;
use App\Models\User;
use App\Models\VolunteerProgram;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Dated entries for the Calendar and the dashboards' "Upcoming events" (decision 35, 26 Nov 2026).
 * Each person sees only what they can already see elsewhere: announcements in the live feed that have
 * an event date, and the volunteer programs the volunteer pages show them (students: open and closed
 * programs plus their own registrations).
 *
 * Each entry: type (announcement|volunteer), date (Y-m-d), title, url (null for the System Owner's
 * programs), venue (programs only; announcements have none), mine (true for a program the student is
 * registered for or attended).
 */
final class CalendarEntries
{
    public static function between(User $user, CarbonImmutable $from, CarbonImmutable $to, string $type = 'all'): Collection
    {
        $entries = collect();
        if ($type !== 'volunteer') {
            $entries = $entries->merge(self::announcements($from, $to));
        }
        if ($type !== 'announcement') {
            $entries = $entries->merge(self::programs($user, $from, $to));
        }

        return $entries;
    }

    /** The next $limit entries from today (Malaysia time) up to $days ahead, soonest first; the user's own duties first on a tie. */
    public static function upcoming(User $user, int $limit = 5, int $days = 60): Collection
    {
        $today = CarbonImmutable::now(config('app.display_timezone'))->startOfDay();

        return self::between($user, $today, $today->addDays($days))
            ->sortBy(fn (array $e) => $e['date'].'|'.($e['mine'] ? 0 : 1).'|'.$e['title'])
            ->take($limit)
            ->values();
    }

    private static function announcements(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Announcement::query()->activeFeed()
            ->whereBetween('event_date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->map(fn (Announcement $a) => [
                'type' => 'announcement',
                'date' => $a->event_date->toDateString(),
                'title' => $a->title,
                'url' => route('announcements.show', $a),
                'venue' => null,
                'mine' => false,
            ]);
    }

    private static function programs(User $user, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $query = VolunteerProgram::query()->whereBetween('event_date', [$from->toDateString(), $to->toDateString()]);
        $taking = collect();
        if ($user->role === User::ROLE_STUDENT) {
            $mine = $user->volunteerRegistrations()->pluck('status', 'program_id');
            $taking = $mine->filter(fn ($s) => in_array($s instanceof \BackedEnum ? $s->value : $s, ['registered', 'attended'], true))->keys();
            $query->where(fn ($q) => $q->whereIn('status', [ProgramStatus::Open->value, ProgramStatus::Closed->value])
                ->orWhereIn('program_id', $mine->keys()));
        }

        return $query->get()->map(fn (VolunteerProgram $p) => [
            'type' => 'volunteer',
            'date' => $p->event_date->toDateString(),
            'title' => $p->title,
            // The System Owner has no volunteer pages, so their entry is not a link.
            'url' => match ($user->role) {
                User::ROLE_STUDENT => route('volunteer.show', $p),
                User::ROLE_ADMIN => route('admin.volunteer.show', $p),
                default => null,
            },
            'venue' => $p->venue,
            'mine' => $taking->contains($p->program_id),
        ]);
    }
}
