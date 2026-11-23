<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Back to the queue as it was left: same filter, same page (UI pass, 24 Nov 2026).
 * Each queue remembers its own address in the session when it is shown; detail pages link back to it.
 * Only addresses of that queue's own route are kept, so the link can never lead elsewhere.
 */
class QueueReturn
{
    private const KEY = 'queue_return.';

    public static function remember(Request $request, string $route): void
    {
        $request->session()->put(self::KEY.$route, $request->getRequestUri());
    }

    public static function url(string $route, array $fallback = []): string
    {
        $base = route($route, [], false);
        $saved = session(self::KEY.$route);

        // Same path, with or without a query string; anything else falls back to the plain queue.
        if (is_string($saved) && (str_starts_with($saved, $base.'?') || $saved === $base)) {
            return url($saved);
        }

        return route($route, $fallback);
    }
}
