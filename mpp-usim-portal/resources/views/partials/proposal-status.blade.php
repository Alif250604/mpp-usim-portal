{{-- Proposal / decision label. Colour is always paired with the words (shared rule 4). --}}
@php
    $value = $status instanceof \BackedEnum ? $status->value : $status;
    $class = match ($value) {
        'pending' => 'text-bg-secondary',
        'under_review' => 'text-bg-info',
        'revision_requested' => 'text-bg-warning',
        'approved' => 'text-bg-success',
        'rejected' => 'text-bg-danger',
        default => 'text-bg-light border',
    };
@endphp
<span class="badge status-badge {{ $class }}">{{ \App\Enums\ProposalStatus::labelFor($value) }}</span>
