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

        // Fixed morph map for attachments.entity_type. Arbitrary PHP class names
        // are never stored or accepted from the client.
        Relation::enforceMorphMap([
            AttachmentEntity::Proposal->value => Proposal::class,
            AttachmentEntity::EAduan->value => EAduan::class,
            AttachmentEntity::LetterheadRequest->value => LetterheadRequest::class,
        ]);

        // Instants are stored in UTC; `$date->local()` renders campus time.
        Carbon::macro('local', function () {
            /** @var Carbon $this */
            return $this->copy()->setTimezone(config('app.display_timezone'));
        });
    }
}
