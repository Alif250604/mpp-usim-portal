<?php

namespace App\Http\Controllers;

use App\Support\CalendarEntries;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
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
        // Shared with the dashboards' "Upcoming events" (decision 35).
        $entries = CalendarEntries::between($request->user(), $from, $to, $type);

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
}
