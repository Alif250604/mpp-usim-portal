{{-- Letterhead request label; colours: App\Support\StatusTone. --}}
<span class="badge status-badge {{ \App\Support\StatusTone::css('letterhead', $status) }}">{{ \App\Enums\LetterheadStatus::labelFor($status instanceof \BackedEnum ? $status->value : $status) }}</span>
