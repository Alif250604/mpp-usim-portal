<?php

namespace App\Support;

use App\Models\EAduan;
use App\Models\LetterheadRequest;
use App\Models\Proposal;
use App\Models\User;
use App\Models\VolunteerProgram;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Resolves a stored (entity_type, entity_id) reference to the CURRENT record
 * and the page the given user may open for it. Used by notifications and the
 * audit log. A link is produced only when the user's normal policy allows
 * viewing the record, so neither feature ever widens module privacy.
 */
final class RecordLinks
{
    private const MODELS = [
        'proposal' => Proposal::class,
        'letterhead_request' => LetterheadRequest::class,
        'e_aduan' => EAduan::class,
        'volunteer_program' => VolunteerProgram::class,
        'user' => User::class,
    ];

    public static function find(?string $type, mixed $id): ?Model
    {
        $class = self::MODELS[$type] ?? null;

        return $class && $id ? $class::query()->find($id) : null;
    }

    /** URL of the record for this user, or null when it no longer exists or is not theirs to see. */
    public static function urlFor(User $user, ?string $type, mixed $id): ?string
    {
        $record = self::find($type, $id);

        if (! $record) {
            return null;
        }

        if ($record instanceof User) {
            // Account records: the user themself goes home; the owner may open the account page.
            if ($record->is($user)) {
                return route('home');
            }

            return $user->isActiveOwner() ? route('owner.users.show', $record) : null;
        }

        if (Gate::forUser($user)->denies('view', $record)) {
            return null;
        }

        $admin = $user->isActiveAdmin();

        return match (true) {
            $record instanceof Proposal => $admin ? route('admin.proposals.show', $record) : route('proposals.show', $record),
            $record instanceof LetterheadRequest => $admin ? route('admin.letterheads.show', $record) : route('letterheads.show', $record),
            $record instanceof EAduan => $admin ? route('admin.aduan.show', $record) : route('aduan.show', $record),
            $record instanceof VolunteerProgram => $admin ? route('admin.volunteer.show', $record) : route('volunteer.show', $record),
            default => null,
        };
    }

    /** Title of the record, only for a user allowed to open it. */
    public static function titleFor(User $user, ?string $type, mixed $id): ?string
    {
        if (self::urlFor($user, $type, $id) === null) {
            return null;
        }

        $record = self::find($type, $id);

        return match (true) {
            $record instanceof LetterheadRequest => 'Letterhead request #'.$record->getKey(),
            $record instanceof User => $record->fullName(),
            default => $record->title ?? null,
        };
    }
}
