<?php

namespace App\Http\Controllers;

use App\Support\ListSearch;
use App\Support\NotificationText;
use App\Models\UserNotification;
use App\Services\NotificationService;
use App\Support\RecordLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Journey 8: SUP-01 Notification list, SUP-02 Related submission.
 * Notifications are recipient-only; opening one checks the current record
 * through its normal policy, never a status or link stored in the notification.
 */
class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications)
    {
    }

    public function index(Request $request): View
    {
        $user = $request->user();

        $search = ListSearch::term($request);
        $query = UserNotification::query()
            ->where('user_id', $user->getKey())
            ->orderByDesc('created_at')
            ->orderByDesc('notification_id');
        // Own notifications only. Message and module are fixed wording per type (decision 34).
        ListSearch::apply($query, $search, [
            ListSearch::labelled('type', NotificationText::searchLabels()),
        ]);
        $notifications = ListSearch::paginate($query, 20);

        return view('notifications.index', [
            'notifications' => $notifications,
            'unread' => $this->notifications->unreadCount($user),
            'search' => $search,
        ]);
    }

    /** SUP-02: mark as read (recipient only) and go to the current, authorised record. */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $user = $request->user();

        $n = UserNotification::query()
            ->where('user_id', $user->getKey())
            ->whereKey($notification)
            ->firstOrFail(); // someone else's ID behaves exactly like a missing one

        $this->notifications->markRead($user, $n->notification_id);

        $url = RecordLinks::urlFor($user, $n->data['entity_type'] ?? null, $n->data['entity_id'] ?? null);

        if ($url === null) {
            return redirect()->route('notifications.index')
                ->with('warning', 'The record for this notification is no longer available to you.');
        }

        return redirect()->to($url);
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $count = UserNotification::query()
            ->where('user_id', $request->user()->getKey())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return redirect()->route('notifications.index')
            ->with('success', $count ? 'All notifications marked as read.' : 'You are up to date.');
    }
}
