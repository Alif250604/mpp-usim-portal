<?php

namespace App\Http\Controllers\Admin;

use App\Support\ListSearch;
use App\Enums\ProgramStatus;
use App\Exceptions\Domain\DomainException;
use App\Exceptions\Domain\InvalidUploadException;
use App\Exceptions\Domain\StaleRecordException;
use App\Http\Controllers\Controller;
use App\Http\Requests\VolunteerProgramRequest;
use App\Models\VolunteerProgram;
use App\Services\AuditLogger;
use App\Services\Files\AttachmentService;
use App\Services\VolunteerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use App\Support\CsvExport;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Journey 5, administrator side: VOL-01 Create program, VOL-05 Program registrations. */
class VolunteerProgramController extends Controller
{
    public function __construct(
        private readonly VolunteerService $volunteers,
        private readonly AttachmentService $files,
    ) {
    }

    public function index(Request $request): View
    {
        $this->authorize('manage', VolunteerProgram::class);

        $tab = $request->validate(['tab' => ['nullable', Rule::in(ProgramStatus::values())]])['tab'] ?? 'open';

        $search = ListSearch::term($request);
        $query = VolunteerProgram::query()
            ->where('status', $tab)
            ->withCount('capacityRegistrations')
            ->orderBy($tab === 'completed' ? 'event_date' : 'deadline', $tab === 'completed' ? 'desc' : 'asc')
            ->orderBy('program_id');
        ListSearch::apply($query, $search, ['title', 'venue', 'description']);

        \App\Support\QueueReturn::remember($request, 'admin.volunteer.index');

        return view('admin.volunteer.index', [
            'tab' => $tab,
            'counts' => VolunteerProgram::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'programs' => ListSearch::paginate($query, 15),
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        $this->authorize('manage', VolunteerProgram::class);

        return view('admin.volunteer.form');
    }

    public function store(VolunteerProgramRequest $request): RedirectResponse
    {
        $this->authorize('manage', VolunteerProgram::class);

        try {
            $poster = $request->hasFile('poster') ? $this->files->stage($request->file('poster'), 'poster') : null;
            $program = $this->volunteers->createProgram($request->user(), $request->programData(), $poster);
        } catch (InvalidUploadException $e) {
            throw ValidationException::withMessages(['poster' => $e->getMessage()]);
        }

        return redirect()->route('admin.volunteer.show', $program)
            ->with('success', 'Program created and open for registration. Students can see it in Volunteer programs.');
    }

    /** VOL-05 Program registrations. */
    public function show(VolunteerProgram $program): View
    {
        $this->authorize('manage', $program);

        $registrations = $program->registrations()->with('user')->orderBy('registered_at')->orderBy('registration_id')->get();
        $taken = $registrations->filter(fn ($r) => in_array($r->status, VolunteerProgram::CAPACITY_STATUSES, true))->count();

        return view('admin.volunteer.show', [
            'program' => $program->load('creator'),
            'registrations' => $registrations,
            'taken' => $taken,
        ]);
    }

    /**
     * Participant list as a CSV file that Excel and Google Sheets open (decided by the researcher, 20 Nov 2026).
     * The same rows and columns the MPP already sees on the program page; each download is audited.
     */
    public function download(Request $request, VolunteerProgram $program): StreamedResponse
    {
        $this->authorize('manage', $program);

        $registrations = $program->registrations()->with('user')->orderBy('registered_at')->orderBy('registration_id')->get();
        AuditLogger::log($request->user(), 'volunteer_list_downloaded', $program, ['program_id' => $program->getKey()]);

        return CsvExport::download(
            CsvExport::filename('volunteers', $program->title),
            ['No.', 'Name', 'Matric number', 'Faculty', 'Phone number', 'Email', 'Registered at', 'Status'],
            $registrations->values()->map(fn ($reg, $i) => [
                $i + 1, $reg->user->fullName(), $reg->user->matric_no ?? '', $reg->user->facultyName() ?? '', $reg->user->phoneForDisplay() ?? '', $reg->user->email,
                $reg->registered_at->local()->format('j M Y, g:i A'), $reg->status->label(),
            ]),
        );
    }

    public function changeStatus(Request $request, VolunteerProgram $program): RedirectResponse
    {
        $this->authorize('manage', $program);

        $data = $request->validate([
            'expected_status' => ['required', new Enum(ProgramStatus::class)],
            'status' => ['required', Rule::in([ProgramStatus::Closed->value, ProgramStatus::Completed->value])],
        ]);

        try {
            $updated = $this->volunteers->changeProgramStatus(
                $request->user(), $program->getKey(), ProgramStatus::from($data['expected_status']), ProgramStatus::from($data['status']),
            );
        } catch (StaleRecordException) {
            return redirect()->route('admin.volunteer.show', $program)
                ->with('warning', 'This program was changed by someone else after you opened it. Its current state is shown below.');
        } catch (DomainException $e) {
            return redirect()->route('admin.volunteer.show', $program)->with('warning', $e->getMessage());
        }

        return redirect()->route('admin.volunteer.show', $program)->with('success', match ($updated->status) {
            ProgramStatus::Closed => 'Registration closed. Existing registrations are kept; no new students can register.',
            default => 'Program marked as completed.',
        });
    }

    public function updateSlots(Request $request, VolunteerProgram $program): RedirectResponse
    {
        $this->authorize('manage', $program);

        $slots = (int) $request->validate(['slots' => ['required', 'integer', 'min:1', 'max:1000']])['slots'];

        try {
            $this->volunteers->updateSlots($request->user(), $program->getKey(), $slots);
        } catch (DomainException $e) {
            return back()->withErrors(['slots' => $e->getMessage()]);
        }

        return redirect()->route('admin.volunteer.show', $program)->with('success', "Capacity updated to {$slots} ".\Illuminate\Support\Str::plural('slot', $slots).'.');
    }

    /** Poster, message and WhatsApp group link for registered volunteers (VOL-05 page). */
    public function updateDetails(Request $request, VolunteerProgram $program): RedirectResponse
    {
        $this->authorize('manage', $program);

        $request->merge(VolunteerProgramRequest::trimmedDetails($request));
        $request->validate(VolunteerProgramRequest::detailRules() + ['remove_poster' => ['nullable', 'boolean']], VolunteerProgramRequest::detailMessages());

        try {
            $poster = $request->hasFile('poster') ? $this->files->stage($request->file('poster'), 'poster') : null;
            $this->volunteers->updateDetails(
                $request->user(),
                $program->getKey(),
                $request->only(['registered_message', 'group_link']),
                $poster,
                $request->boolean('remove_poster'),
            );
        } catch (InvalidUploadException $e) {
            throw ValidationException::withMessages(['poster' => $e->getMessage()]);
        } catch (DomainException $e) {
            return redirect()->route('admin.volunteer.show', $program)->with('warning', $e->getMessage());
        }

        return redirect()->route('admin.volunteer.show', $program)->with('success', 'Poster and volunteer group details saved.');
    }
}
