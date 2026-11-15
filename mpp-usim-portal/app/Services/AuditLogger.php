<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /**
     * Record an action. Never pass passwords or other secrets in $details.
     */
    public static function log(?User $actor, string $action, ?Model $target = null, array $details = []): AuditLog
    {
        $request = request();

        if ($request && ! app()->runningInConsole()) {
            $details['ip'] = $request->ip();
        }

        return AuditLog::create([
            'user_id' => $actor?->getKey(),
            'action_performed' => $action,
            'target_entity' => $target ? $target->getTable() : null,
            'target_id' => $target?->getKey(),
            'timestamp' => now(),
            'details' => $details ?: null,
        ]);
    }
}
