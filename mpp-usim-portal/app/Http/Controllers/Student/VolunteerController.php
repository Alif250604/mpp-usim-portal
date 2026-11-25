<?php

namespace App\Http\Controllers\Student;

use App\Support\ListSearch;
use App\Enums\ProgramStatus;
use App\Exceptions\Domain\AlreadyRegisteredException;
use App\Exceptions\Domain\DomainException;
use App\Exceptions\Domain\ProgramFullException;
use App\Exceptions\Domain\RegistrationClosedException;
use App\Http\Controllers\Controller;
use App\Models\VolunteerProgram;
use App\Models\VolunteerRegistration;
use App\Services\VolunteerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Journey 5, student side: VOL-02 programs, VOL-03 opportunity, VOL-04 outcome, VOL-06 full/closed. */
class VolunteerController extends Controller
{
    public function __construct(private readonly VolunteerService $volunteers)
    {
    }

    /** The three views of the programs list (UI pass, 24 Nov 2026). */
    public const VIEWS = ['open' => 'Open for registration', 'mine' => 'My registrations', 'all' => 'All programs'];

    /** VOL-02 / VOL-06: open and closed programs (completed ones only if I took part), in three views. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $mine = $user->volunteerRegistrations()->pluck('status', 'program_id');
        $taking = $mine->filter(fn ($s) => in_array($s instanceof \BackedEnum ? $s->value : $s, ['registered', 'attended'], true))->keys();

        $view = $request->query('view');
        if (! is_string($view) || ! array_key_exists($view, self::VIEWS)) {
            $view = 'open';
        }

        $query = VolunteerProgram::query()->withCount('capacityRegistrations');
        match ($view) {
            'open' => $query->where('status', ProgramStatus::Open->value),
            'mine' => $query->whereIn('program_id', $taking),
            default => $query->where(fn ($q) => $q->whereIn('status', [ProgramStatus::Open->value, ProgramStatus::Closed->value])
                ->orWhereIn('program_id', $mine->keys())),
        };

        $today = now()->setTimezone(config('app.display_timezone'))->toDateString();
        if ($view === 'mine') {
            // Upcoming duties first, soonest at the top; past ones after, most recent first.
            $query->orderByRaw('event_date < ?', [$today])
                ->orderByRaw('CASE WHEN event_date >= ? THEN event_date END ASC', [$today])
                ->orderBy('event_date', 'desc');
        } else {
            $query->orderByRaw("FIELD(status, 'open', 'closed', 'completed')")->orderBy('event_date');
        }

        $search = ListSearch::term($request);
        ListSearch::apply($query, $search, ['title', 'venue', 'description']);
        $programs = ListSearch::paginate($query->orderBy('program_id'), 12);

        return view('volunteer.index', [
            'programs' => $programs,
            'mine' => $mine,
            'view' => $view,
            'views' => self::VIEWS,
            'myCount' => $taking->count(),
            'search' => $search,
        ]);
    }

    /** VOL-03 Volunteer opportunity. */
    public function show(Request $request, VolunteerProgram $program): View
    {
        $this->authorize('view', $program);

        $registration = VolunteerRegistration::where('program_id', $program->getKey())
            ->where('user_id', $request->user()->getKey())->first();

        abort_if($program->status === ProgramStatus::Completed && ! $registration, 404);

        $taken = $program->capacityRegistrations()->count();

        return view('volunteer.show', [
            'program' => $program,
            'registration' => $registration,
            'taken' => $taken,
            'availability' => $program->availabilityFor($taken),
        ]);
    }

    /** VOL-03 -> VOL-04: register; capacity and deadline are re-checked under lock. */
    public function register(Request $request, VolunteerProgram $program): RedirectResponse
    {
        $this->authorize('register', $program);

        try {
            $this->volunteers->register($request->user(), $program->getKey());
        } catch (AlreadyRegisteredException) {
            return redirect()->route('volunteer.show', $program)->with('warning', 'You are already registered for this program.');
        } catch (ProgramFullException) {
            return redirect()->route('volunteer.show', $program)->with('warning', 'This program is full, so no place was reserved.');
        } catch (RegistrationClosedException) {
            return redirect()->route('volunteer.show', $program)->with('warning', 'Registration for this program has closed. No place was reserved.');
        } catch (DomainException $e) {
            return redirect()->route('volunteer.show', $program)->with('warning', $e->getMessage());
        }

        return redirect()->route('volunteer.show', $program)
            ->with('success', 'Registration recorded. You are registered as a volunteer for this program.');
    }

    /** VOL-04: the student cancels their own registration; the place is released. */
    public function cancel(Request $request, VolunteerProgram $program): RedirectResponse
    {
        $this->authorize('register', $program);

        try {
            $this->volunteers->cancel($request->user(), $program->getKey());
        } catch (DomainException $e) {
            return redirect()->route('volunteer.show', $program)->with('warning', $e->getMessage());
        }

        return redirect()->route('volunteer.show', $program)
            ->with('success', 'Your registration was cancelled and your place was released.');
    }
}
