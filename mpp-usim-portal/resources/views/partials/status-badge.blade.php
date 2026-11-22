{{-- Account status. Colours come from App\Support\StatusTone (one place for every module). --}}
<span class="badge status-badge {{ \App\Support\StatusTone::css('account', $status) }}">{{ \App\Models\User::statusLabel($status) }}</span>
