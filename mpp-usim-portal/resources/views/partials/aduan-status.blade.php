{{-- E-Aduan labels: consistent wording, colour always paired with text; colours: App\Support\StatusTone. --}}
<span class="badge status-badge {{ \App\Support\StatusTone::css('aduan', $status) }}">{{ \App\Enums\AduanStatus::labelFor($status instanceof \BackedEnum ? $status->value : $status) }}</span>
