<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use Illuminate\View\View;

/** Journey 4, reader side: ANN-03 Campus announcements, ANN-04 Announcement details. */
class AnnouncementController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewFeed', Announcement::class);

        return view('announcements.index', [
            'announcements' => Announcement::query()->activeFeed()->paginate(10),
        ]);
    }

    /**
     * Only notices currently in the active feed can be opened here. Drafts,
     * archived, future and expired notices are "not available" (404), even
     * by direct URL — the same rule for every role.
     */
    public function show(Announcement $announcement): View
    {
        $this->authorize('viewFeed', Announcement::class);

        $visible = Announcement::query()->activeFeed()->whereKey($announcement->getKey())->exists();
        abort_unless($visible, 404);

        return view('announcements.show', ['announcement' => $announcement]);
    }
}
