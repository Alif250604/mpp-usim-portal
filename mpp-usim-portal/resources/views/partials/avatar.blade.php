{{-- Profile picture, or the person's initials when there is none. Needs $person (User); $size is 28, 34, 56 or 72 (CSS classes, no inline styles under the CSP). --}}
@php $px = in_array($size ?? 40, [28, 34, 40, 56, 72], true) ? ($size ?? 40) : 40; @endphp
@if ($person->profile_photo_path)
    <img src="{{ route('account.photo', $person) }}?v={{ substr(md5($person->profile_photo_path), 0, 8) }}" alt="Profile picture of {{ $person->fullName() }}"
         class="avatar avatar-{{ $px }} rounded-circle flex-shrink-0" width="{{ $px }}" height="{{ $px }}">
@else
    <span class="avatar avatar-{{ $px }} avatar-initials rounded-circle flex-shrink-0 d-inline-flex align-items-center justify-content-center fw-semibold"
          aria-hidden="true">{{ $person->initials() }}</span>
@endif
