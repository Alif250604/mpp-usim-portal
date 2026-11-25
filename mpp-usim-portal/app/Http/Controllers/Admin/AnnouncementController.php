<?php

namespace App\Http\Controllers\Admin;

use App\Support\ListSearch;
use App\Enums\AnnouncementStatus;
use App\Exceptions\Domain\DomainException;
use App\Exceptions\Domain\InvalidUploadException;
use App\Exceptions\Domain\StaleRecordException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnnouncementRequest;
use App\Models\Announcement;
use App\Services\AnnouncementService;
use App\Services\Files\AttachmentService;
use App\Services\Files\StagedFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

/** Journey 4, administrator side: ANN-01, ANN-02, ANN-05. */
class AnnouncementController extends Controller
{
    public function __construct(
        private readonly AnnouncementService $announcements,
        private readonly AttachmentService $files,
    ) {
    }

    /** Validate and store an uploaded poster before any row lock (blueprint file handling). */
    private function stagePoster(AnnouncementRequest $request): ?StagedFile
    {
        return $request->hasFile('poster') ? $this->files->stage($request->file('poster'), 'poster') : null;
    }

    /** ANN-01 Manage announcements: drafts, published and archived notices. */
    public function index(Request $request): View
    {
        $this->authorize('manage', Announcement::class);

        $tab = $request->validate(['tab' => ['nullable', Rule::in(AnnouncementStatus::values())]])['tab'] ?? 'published';

        $counts = Announcement::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $search = ListSearch::term($request);

        $query = Announcement::with('author')
            ->where('status', $tab)
            ->orderByDesc($tab === 'draft' ? 'updated_at' : 'published_at')
            ->orderByDesc('announcement_id');
        ListSearch::apply($query, $search, ['title', 'content', 'author.@name']);

        \App\Support\QueueReturn::remember($request, 'admin.announcements.index');

        return view('admin.announcements.index', [
            'tab' => $tab,
            'counts' => $counts,
            'announcements' => ListSearch::paginate($query, 15),
            'search' => $search,
        ]);
    }

    /** ANN-02 Announcement editor (new). */
    public function create(): View
    {
        $this->authorize('manage', Announcement::class);

        return view('admin.announcements.form', ['announcement' => null]);
    }

    public function store(AnnouncementRequest $request): RedirectResponse
    {
        $this->authorize('manage', Announcement::class);

        try {
            $announcement = $this->announcements->create($request->user(), $request->announcementData(), $request->wantsPublish(), $this->stagePoster($request));
        } catch (InvalidUploadException $e) {
            return back()->withInput()->withErrors(['poster' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['expires_at' => $e->getMessage()]);
        }

        return redirect()->route('admin.announcements.index', ['tab' => $announcement->status->value])
            ->with('success', $announcement->status === AnnouncementStatus::Published
                ? 'Announcement published. Students will see it the next time they load the announcements page.'
                : 'Draft saved. It is not visible to students until you publish it.');
    }

    /** ANN-05 Manage announcement (edit). */
    public function edit(Announcement $announcement): View|RedirectResponse
    {
        $this->authorize('manage', $announcement);

        if ($announcement->status === AnnouncementStatus::Archived) {
            return redirect()->route('admin.announcements.index', ['tab' => 'archived'])
                ->with('warning', 'Archived announcements cannot be edited.');
        }

        return view('admin.announcements.form', ['announcement' => $announcement]);
    }

    public function update(AnnouncementRequest $request, Announcement $announcement): RedirectResponse
    {
        $this->authorize('manage', $announcement);
        $expected = (int) $request->validate(['expected_revision' => ['required', 'integer', 'min:1']])['expected_revision'];

        try {
            $updated = $this->announcements->update(
                $request->user(), $announcement->getKey(), $expected, $request->announcementData(), $request->wantsPublish(),
                $this->stagePoster($request), $request->boolean('remove_poster'),
            );
        } catch (InvalidUploadException $e) {
            return back()->withInput()->withErrors(['poster' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['expires_at' => $e->getMessage()]);
        } catch (StaleRecordException) {
            return redirect()->route('admin.announcements.edit', $announcement)
                ->with('warning', 'Another administrator changed this announcement after you opened it, so your changes were not saved. The latest version is shown below.');
        } catch (DomainException $e) {
            return redirect()->route('admin.announcements.index')->with('warning', $e->getMessage());
        }

        return redirect()->route('admin.announcements.index', ['tab' => $updated->status->value])
            ->with('success', $updated->wasChanged('status')
                ? 'Announcement published. Students will see it the next time they load the announcements page.'
                : 'Announcement saved.');
    }

    public function archive(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->authorize('manage', $announcement);

        try {
            $this->announcements->archive($request->user(), $announcement->getKey(), AnnouncementStatus::Published);
        } catch (DomainException) {
            return redirect()->route('admin.announcements.index')
                ->with('warning', 'This announcement was already changed, so it was not archived. Check its current state.');
        }

        return redirect()->route('admin.announcements.index', ['tab' => 'archived'])
            ->with('success', 'Announcement archived. It no longer appears in the student feed.');
    }
}
