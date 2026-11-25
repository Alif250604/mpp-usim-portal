<?php

namespace App\Http\Controllers\Admin;

use App\Support\ListSearch;
use App\Models\Announcement;
use App\Models\VolunteerProgram;
use App\Exceptions\Domain\InvalidTransitionException;
use App\Exceptions\Domain\StaleRecordException;
use App\Http\Controllers\Controller;
use App\Models\EmailBroadcast;
use App\Services\BroadcastService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** MPP administrators e-mail an announcement or volunteer program to students, now or later (decision 30). */
class EmailBroadcastController extends Controller
{
    public function __construct(private readonly BroadcastService $broadcasts)
    {
    }

    public function index(Request $request): View
    {
        $search = ListSearch::term($request);
        $query = EmailBroadcast::query()->with('creator')
            ->orderByRaw("FIELD(status, 'sending', 'scheduled', 'sent', 'cancelled')")
            ->orderByDesc('scheduled_at')->orderByDesc('broadcast_id');
        // What the list shows: the item's title and type, and who sent it (decision 34).
        ListSearch::apply($query, $search, [
            'creator.@name',
            ListSearch::labelled('entity_type', EmailBroadcast::ENTITY_TYPES),
            function ($or, string $like) {
                $or->orWhere(fn ($q) => $q->where('entity_type', 'announcement')->whereIn('entity_id',
                    Announcement::query()->select('announcement_id')->whereRaw('LOWER(title) LIKE ?', [$like])))
                    ->orWhere(fn ($q) => $q->where('entity_type', 'volunteer_program')->whereIn('entity_id',
                        VolunteerProgram::query()->select('program_id')->whereRaw('LOWER(title) LIKE ?', [$like])));
            },
        ]);

        return view('admin.email.index', [
            'broadcasts' => ListSearch::paginate($query, 20),
            'search' => $search,
            'eligible' => BroadcastService::eligibleStudents()->count(),
            'cap' => (int) config('portal.broadcast.daily_cap'),
            'queuedToday' => BroadcastService::queuedToday(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(EmailBroadcast::ENTITY_TYPES))],
            'id' => ['required', 'integer'],
        ]);
        $item = EmailBroadcast::findItem($data['type'], (int) $data['id']);
        abort_if($item === null, 404);

        return view('admin.email.form', [
            'broadcast' => null,
            'type' => $data['type'],
            'item' => $item,
            'sendable' => EmailBroadcast::itemIsSendable($item),
            'eligible' => BroadcastService::eligibleStudents()->count(),
            'cap' => (int) config('portal.broadcast.daily_cap'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(EmailBroadcast::ENTITY_TYPES))],
            'id' => ['required', 'integer'],
            'when' => ['required', Rule::in(['now', 'later'])],
            'send_at' => ['required_if:when,later', 'nullable', 'date_format:Y-m-d\TH:i'],
        ], [
            'send_at.required_if' => 'Choose the date and time to send.',
            'send_at.date_format' => 'Choose a valid date and time.',
        ]);

        $at = $this->sendTime($data);
        if ($at === false) {
            return back()->withInput()->withErrors(['send_at' => 'Choose a time that has not passed yet (Malaysia time).']);
        }

        try {
            $broadcast = $this->broadcasts->schedule($request->user(), $data['type'], (int) $data['id'], $at);
        } catch (InvalidTransitionException $e) {
            return back()->withInput()->withErrors(['when' => $e->getMessage()]);
        }

        return redirect()->route('admin.email.index')->with('success', $data['when'] === 'now'
            ? 'Sending started. It goes out within a minute or two; large sends continue over the next days within the daily limit.'
            : 'Email scheduled for '.$broadcast->scheduled_at->local()->format('j M Y, g:i A').'.');
    }

    public function edit(EmailBroadcast $broadcast): View|RedirectResponse
    {
        if (! $broadcast->isEditable()) {
            return redirect()->route('admin.email.index')->with('warning', 'Only a scheduled e-mail can be changed.');
        }

        return view('admin.email.form', [
            'broadcast' => $broadcast,
            'type' => $broadcast->entity_type,
            'item' => $broadcast->item(),
            'sendable' => EmailBroadcast::itemIsSendable($broadcast->item()),
            'eligible' => BroadcastService::eligibleStudents()->count(),
            'cap' => (int) config('portal.broadcast.daily_cap'),
        ]);
    }

    public function update(Request $request, EmailBroadcast $broadcast): RedirectResponse
    {
        $data = $request->validate([
            'when' => ['required', Rule::in(['now', 'later'])],
            'send_at' => ['required_if:when,later', 'nullable', 'date_format:Y-m-d\TH:i'],
        ], ['send_at.required_if' => 'Choose the date and time to send.', 'send_at.date_format' => 'Choose a valid date and time.']);

        $at = $this->sendTime($data);
        if ($at === false) {
            return back()->withInput()->withErrors(['send_at' => 'Choose a time that has not passed yet (Malaysia time).']);
        }

        try {
            $this->broadcasts->reschedule($request->user(), $broadcast->getKey(), $at);
        } catch (StaleRecordException) {
            return redirect()->route('admin.email.index')->with('warning', 'That e-mail already started or was cancelled, so it was not changed.');
        }

        return redirect()->route('admin.email.index')->with('success', $data['when'] === 'now'
            ? 'Sending started. It goes out within a minute or two; large sends continue over the next days within the daily limit.'
            : 'Email scheduled for '.$at->copy()->setTimezone(config('app.display_timezone'))->format('j M Y, g:i A').'.');
    }

    public function cancel(Request $request, EmailBroadcast $broadcast): RedirectResponse
    {
        try {
            $this->broadcasts->cancel($request->user(), $broadcast->getKey());
        } catch (StaleRecordException) {
            return redirect()->route('admin.email.index')->with('warning', 'That e-mail already started or was cancelled, so it was not changed.');
        }

        return redirect()->route('admin.email.index')->with('success', 'Scheduled e-mail cancelled. Nothing was sent.');
    }

    /** null = now; Carbon = later (UTC); false = a time in the past. */
    private function sendTime(array $data): Carbon|null|false
    {
        if ($data['when'] === 'now') {
            return null;
        }
        $at = Carbon::createFromFormat('Y-m-d\TH:i', $data['send_at'], config('app.display_timezone'))->utc();

        return $at->lt(now()->subMinute()) ? false : $at;
    }
}
