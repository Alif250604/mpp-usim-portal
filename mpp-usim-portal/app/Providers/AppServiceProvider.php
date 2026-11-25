<?php

namespace App\Providers;

use App\Enums\AttachmentEntity;
use App\Models\EAduan;
use App\Models\LetterheadRequest;
use App\Models\Proposal;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();
        // One pager for every list: at most 10 numbered pages that slide with the current page (decision 34).
        Paginator::defaultView('partials.pagination');

        // Verify the real database server (version + CHECK enforcement) before the first
        // migration of any migrate/rollback run, so an unsupported server fails before any
        // schema change rather than part-way through a migration (review finding 4).
        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Database\Events\MigrationsStarted::class,
            fn () => \App\Support\Database\CheckConstraints::assertSupported(),
        );

        // Fixed morph map for attachments.entity_type. Arbitrary PHP class names
        // are never stored or accepted from the client.
        Relation::enforceMorphMap([
            AttachmentEntity::Proposal->value => Proposal::class,
            AttachmentEntity::EAduan->value => EAduan::class,
            AttachmentEntity::LetterheadRequest->value => LetterheadRequest::class,
            AttachmentEntity::VolunteerProgram->value => \App\Models\VolunteerProgram::class,
            AttachmentEntity::Announcement->value => \App\Models\Announcement::class,
            AttachmentEntity::ProposalReview->value => \App\Models\ProposalReview::class,
        ]);

        // Instants are stored in UTC; `$date->local()` renders campus time.
        Carbon::macro('local', function () {
            /** @var Carbon $this */
            return $this->copy()->setTimezone(config('app.display_timezone'));
        });
    }
}
