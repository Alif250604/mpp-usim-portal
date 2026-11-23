{{-- Lobby card for the admin dashboard and the student home (option C, decided by the researcher, 20 Nov 2026).
     Needs $tile: icon, label, value (int or null), note, action, route (or href), waiting (bool: gold edge and filled button). --}}
<div class="col-sm-6 col-lg-4">
    <div class="card stat-card module-tile dash-tile {{ $tile['waiting'] ? 'is-waiting' : '' }}">
        <div class="card-body d-flex flex-column">
            <h2 class="h6 mb-2 d-flex align-items-center gap-2 tile-label">@include('partials.icon', ['name' => $tile['icon'], 'size' => 20]){{ $tile['label'] }}</h2>
            @if ($tile['value'] !== null)
                <div class="stat-value">{{ $tile['value'] }}</div>
            @endif
            <div class="small text-secondary mb-3 flex-grow-1">{{ $tile['note'] }}</div>
            <div>
                <a href="{{ $tile['href'] ?? route($tile['route']) }}" class="btn {{ $tile['waiting'] ? 'btn-primary' : 'btn-outline-primary' }} btn-sm stretched-link">{{ $tile['action'] }}</a>
            </div>
        </div>
    </div>
</div>
