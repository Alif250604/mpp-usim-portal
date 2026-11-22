{{-- Proposal / decision label. Colour is always paired with the words (shared rule 4); colours: App\Support\StatusTone. --}}
<span class="badge status-badge {{ \App\Support\StatusTone::css('proposal', $status) }}">{{ \App\Enums\ProposalStatus::labelFor($status instanceof \BackedEnum ? $status->value : $status) }}</span>
