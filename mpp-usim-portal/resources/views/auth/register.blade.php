@extends('layouts.auth')

@section('title', 'Create account')

@php
    $field = function (string $name) use ($errors) {
        return $errors->has($name) ? 'is-invalid' : '';
    };
@endphp

@section('content')
    <h1 class="h4 page-title mb-1">Create account</h1>
    <p class="text-secondary mb-4">
        All fields are required unless marked optional. Student accounts are active straight away. An MPP Administrator request stays <strong>pending</strong> until the System Owner approves it.
    </p>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            Please correct the {{ $errors->count() === 1 ? 'field' : $errors->count().' fields' }} marked below.
        </div>
    @endif

    <form method="POST" action="{{ route('register.store') }}" enctype="multipart/form-data" novalidate>
        @csrf

        <div class="row g-3 mb-3">
            <div class="col-sm-6">
                <label for="first_name" class="form-label">First name</label>
                <input type="text" id="first_name" name="first_name" value="{{ old('first_name') }}"
                       class="form-control {{ $field('first_name') }}" autocomplete="given-name" maxlength="150" required>
                @error('first_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-sm-6">
                <label for="last_name" class="form-label">Last name <span class="text-secondary fw-normal">(optional)</span></label>
                <input type="text" id="last_name" name="last_name" value="{{ old('last_name') }}"
                       class="form-control {{ $field('last_name') }}" autocomplete="family-name" maxlength="150">
                @error('last_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>

        <fieldset class="mb-3">
            <legend class="form-label fs-6 mb-2">Account type</legend>
            @foreach (['student' => 'Student', 'admin' => 'MPP Administrator'] as $value => $label)
                <div class="form-check">
                    <input class="form-check-input {{ $field('role') }}" type="radio" name="role" id="role_{{ $value }}"
                           value="{{ $value }}" @checked(old('role', 'student') === $value)>
                    <label class="form-check-label" for="role_{{ $value }}">{{ $label }}</label>
                </div>
            @endforeach
            <div class="form-text">An MPP Administrator request gives no access until the System Owner approves the appointment.</div>
            @error('role') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
        </fieldset>

        <div class="mb-3">
            <label for="matric_no" class="form-label">Matric number</label>
            <input type="text" id="matric_no" name="matric_no" value="{{ old('matric_no') }}"
                   class="form-control {{ $field('matric_no') }}" maxlength="7" inputmode="numeric" pattern="[0-9]{7}"
                   aria-describedby="matric-help">
            <div id="matric-help" class="form-text">7 digits, for example 1234567. Required for students; optional for MPP administrators.</div>
            @error('matric_no') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label for="faculty" class="form-label">Faculty</label>
            <select id="faculty" name="faculty" class="form-select {{ $field('faculty') }}" aria-describedby="faculty-help">
                <option value="">Choose your faculty…</option>
                @foreach (\App\Support\Faculty::ALL as $code => $name)
                    <option value="{{ $code }}" @selected(old('faculty') === $code)>{{ $name }}</option>
                @endforeach
            </select>
            <div id="faculty-help" class="form-text">Required for students; optional for MPP administrators.</div>
            @error('faculty') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label for="email" class="form-label">Email address</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}"
                   class="form-control {{ $field('email') }}" autocomplete="email" maxlength="255" required
                   aria-describedby="email-help">
            <div id="email-help" class="form-text">Your USIM email address, ending in usim.edu.my (for example @raudah.usim.edu.my).</div>
            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label for="phone_no" class="form-label">Phone number</label>
            <input type="tel" id="phone_no" name="phone_no" value="{{ old('phone_no') }}"
                   class="form-control {{ $field('phone_no') }}" autocomplete="tel" inputmode="tel" maxlength="20"
                   aria-describedby="phone-help">
            <div id="phone-help" class="form-text">Malaysian mobile number, for example 012-345 6789. Required for students; optional for MPP administrators.</div>
            @error('phone_no') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label for="photo" class="form-label">Profile picture <span class="text-secondary fw-normal">(optional)</span></label>
            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp"
                   class="form-control {{ $field('photo') }}" aria-describedby="photo-help">
            <div id="photo-help" class="form-text">JPG, PNG or WebP, up to 2 MB. You can add or change it later in Settings.</div>
            @error('photo') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <input type="password" id="password" name="password"
                   class="form-control {{ $field('password') }}" autocomplete="new-password" required
                   aria-describedby="password-help">
            <div id="password-help" class="form-text">At least 8 characters, including letters and numbers.</div>
            @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="mb-4">
            <label for="password_confirmation" class="form-label">Confirm password</label>
            <input type="password" id="password_confirmation" name="password_confirmation"
                   class="form-control" autocomplete="new-password" required>
        </div>

        <button type="submit" class="btn btn-primary w-100" data-loading-text="Submitting…">Submit registration</button>
    </form>

    <hr class="my-4">
    <p class="mb-0 text-center">
        Already registered? <a href="{{ route('login') }}" class="fw-semibold">Back to sign in</a>
    </p>
@endsection
