<?php

namespace App\Http\Controllers;

use App\Enums\ProgramStatus;
use App\Models\Announcement;
use App\Models\User;
use App\Models\VolunteerProgram;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Calendar of announcements and volunteer programs (decided by the researcher, 20 Nov 2026), for every role.
 * Each person sees only what they can already see elsewhere: announcements in the live feed that have an
 * event date, and the volunteer programs the volunteer pages show them.
 */
class CalendarController extends Controller
{
    public const TYPES = ['all', 'announcement', 'volunteer'];

    public function index(Request $request): View
    {
        $valid = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'type' => ['nullable', Rule::in(self::TYPES)],
        ]);
        $tz = config('app.display_timezone');
        $month = isset($valid['month'])
            ? CarbonImmutable::createFromFormat('!Y-m', $valid['month'], $tz)
            : CarbonImmutable::now($tz)->startOfMonth();
        $type = $valid['type'] ?? 'all';

        $from = $month->startOfMonth();
        $to = $month->endOfMonth();
        $entries = collect();
        if ($type !== 'volunteer') {
            $entries = $entries->merge($this->announcements($from, $to));
        }
        if ($type !== 'announcement') {
            $entries = $entries->merge($this->programs($request->user(), $from, $to));
        }

        // Days of the month grid, Monday first, in rows of seven.
        $days = [];
        for ($day = $from->startOfWeek(CarbonImmutable::MONDAY); $day <= $to->endOfWeek(CarbonImmutable::SUNDAY); $day = $day->addDay()) {
            $days[] = $day;
        }

        return view('calendar.index', [
            'month' => $month,
            'type' => $type,
            'weeks' => array_chunk($days, 7),
            'byDate' => $entries->sortBy(fn (array $e) => $e['type'].'|'.$e['title'])->groupBy('date'),
            'today' => CarbonImmutable::now($tz)->toDateString(),
        ]);
    }

    private function announcements(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Announcement::query()->activeFeed()
            ->whereBetween('event_date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->map(fn (Announcement $a) => [
                'type' => 'announcement',
                'date' => $a->event_date->toDateString(),
                'title' => $a->title,
                'url' => route('announcements.show', $a),
            ]);
    }

    /** The same programs the volunteer pages show: students see open and closed ones plus their own. */
    private function programs(User $user, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $query = VolunteerProgram::query()->whereBetween('event_date', [$from->toDateString(), $to->toDateString()]);
        if ($user->role === User::ROLE_STUDENT) {
            $mine = $user->volunteerRegistrations()->pluck('program_id');
            $query->where(fn ($q) => $q->whereIn('status', [ProgramStatus::Open->value, ProgramStatus::Closed->value])
                ->orWhereIn('program_id', $mine));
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
        ]);
    }
}
