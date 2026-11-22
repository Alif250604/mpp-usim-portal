{{-- Proposal / decision label. Colour is always paired with the words (shared rule 4). --}}
@php
    $value = $status instanceof \BackedEnum ? $status->value : $status;
    $class = match ($value) {
        'pending' => 'status-waiting',
        'under_review' => 'status-progress',
        'revision_requested' => 'status-action',
        'approved' => 'status-done',
        'rejected' => 'status-refused',
        default => 'status-closed',
    };
@endphp
<span class="badge status-badge {{ $class }}">{{ \App\Enums\ProposalStatus::labelFor($value) }}</span>
