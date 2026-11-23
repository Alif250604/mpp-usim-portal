@extends('layouts.app')

@section('title', 'Account settings')

@php
    $isStudent = $user->role === \App\Models\User::ROLE_STUDENT;
    $pw = $errors->getBag('passwordForm');
    // Password and delete forms stay folded until the user asks for them (20 Nov 2026),
    // but reopen after a failed attempt so the error is visible.
    $passwordOpen = $pw->any();
    $deleteOpen = $errors->has('password') || $errors->has('confirm_delete');
@endphp

@section('content')
    <h1 class="h3 page-title mb-4">Account settings</h1>

    <div class="row g-4">
        <div class="col-lg-7">
            @if ($isStudent)
                <div class="card {{ $user->profileIncomplete() ? 'border-warning' : '' }}">
                    <div class="card-header">My profile</div>
                    <div class="card-body">
                        @if ($user->profileIncomplete())
                            <p class="text-warning-emphasis fw-semibold">Complete your profile (faculty and phone number) to continue using the portal.</p>
                        @endif

                        <form method="POST" action="{{ route('account.profile.update') }}" enctype="multipart/form-data" novalidate>
                            @csrf
                            @method('PUT')

                            <div class="d-flex align-items-center gap-3 mb-3">
                                @include('partials.avatar', ['person' => $user, 'size' => 72])
                                <div class="flex-grow-1">
                                    <label for="photo" class="form-label mb-1">Profile picture <span class="text-secondary fw-normal">(optional)</span></label>
                                    <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp"
                                           class="form-control @error('photo') is-invalid @enderror" aria-describedby="photo-help">
                                    <div id="photo-help" class="form-text">JPG, PNG or WebP, up to 2 MB. Only you and the MPP can see it.</div>
                                    @error('photo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    @if ($user->profile_photo_path)
                                        <div class="form-check mt-1">
                                            <input class="form-check-input" type="checkbox" value="1" id="remove_photo" name="remove_photo">
                                            <label class="form-check-label" for="remove_photo">Remove my picture</label>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-sm-6">
                                    <label for="first_name" class="form-label">First name</label>
                                    <input type="text" id="first_name" name="first_name" value="{{ old('first_name', $user->first_name) }}"
                                           class="form-control @error('first_name') is-invalid @enderror" autocomplete="given-name" maxlength="150" required>
                                    @error('first_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-sm-6">
                                    <label for="last_name" class="form-label">Last name <span class="text-secondary fw-normal">(optional)</span></label>
                                    <input type="text" id="last_name" name="last_name" value="{{ old('last_name', $user->last_name) }}"
                                           class="form-control @error('last_name') is-invalid @enderror" autocomplete="family-name" maxlength="150">
                                    @error('last_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="matric_no_view" class="form-label">Matric number</label>
                                <input type="text" id="matric_no_view" value="{{ $user->matric_no }}" class="form-control" readonly aria-describedby="matric-locked">
                                <div id="matric-locked" class="form-text">You sign in with your matric number, so it cannot be changed here. Ask the MPP if it is wrong.</div>
                            </div>

                            <div class="mb-3">
                                <label for="faculty" class="form-label">Faculty</label>
                                <select id="faculty" name="faculty" class="form-select @error('faculty') is-invalid @enderror" required>
                                    <option value="">Choose your faculty…</option>
                                    @foreach (\App\Support\Faculty::ALL as $code => $name)
                                        <option value="{{ $code }}" @selected(old('faculty', $user->faculty) === $code)>{{ $name }}</option>
                                    @endforeach
                                </select>
                                @error('faculty') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="mb-3">
                                <label for="email" class="form-label">Email address</label>
                                <input type="email" id="email" name="email" value="{{ old('email', $user->email) }}"
                                       class="form-control @error('email') is-invalid @enderror" autocomplete="email" maxlength="254" required
                                       aria-describedby="email-help">
                                <div id="email-help" class="form-text">Your USIM email. If you change it, we send a confirmation link to the new address and you must open it before using the portal again.</div>
                                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="mb-3">
                                <label for="phone_no" class="form-label">Phone number</label>
                                <input type="tel" id="phone_no" name="phone_no" value="{{ old('phone_no', $user->phoneForDisplay()) }}"
                                       class="form-control @error('phone_no') is-invalid @enderror" autocomplete="tel" inputmode="tel" maxlength="20" required
                                       aria-describedby="phone-help">
                                <div id="phone-help" class="form-text">Malaysian mobile number, for example 012-345 6789. The MPP may use it to contact you about your requests and volunteer duties.</div>
                                @error('phone_no') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="mb-3">
                                <label for="current_password_profile" class="form-label">Current password <span class="text-secondary fw-normal">(only needed to change your email)</span></label>
                                <input type="password" id="current_password_profile" name="current_password" autocomplete="current-password"
                                       class="form-control @error('current_password') is-invalid @enderror">
                                @error('current_password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <button type="submit" class="btn btn-primary" data-loading-text="Saving…">Save profile</button>
                        </form>
                    </div>
                </div>
            @else
                <div class="card">
                    <div class="card-header">Your account</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-4">Name</dt>
                            <dd class="col-sm-8">{{ $user->fullName() }}</dd>
                            <dt class="col-sm-4">Account type</dt>
                            <dd class="col-sm-8">{{ \App\Models\User::roleLabel($user->role) }}</dd>
                            @if ($user->matric_no)
                                <dt class="col-sm-4">Matric number</dt>
                                <dd class="col-sm-8">{{ $user->matric_no }}</dd>
                            @endif
                            @if ($user->faculty)
                                <dt class="col-sm-4">Faculty</dt>
                                <dd class="col-sm-8">{{ $user->facultyName() }}</dd>
                            @endif
                            <dt class="col-sm-4">Email</dt>
                            <dd class="col-sm-8 text-break">{{ $user->email }}</dd>
                            <dt class="col-sm-4">Member since</dt>
                            <dd class="col-sm-8 mb-0">{{ $user->created_at->local()->format('j M Y') }}</dd>
                        </dl>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-5">
            {{-- Appearance, every role (decided by the researcher, 20 Nov 2026). --}}
            @php $currentTheme = $user->theme_preference ?? 'light'; @endphp
            <div class="card mb-4">
                <div class="card-header">Appearance</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('account.appearance.update') }}">
                        @csrf
                        @method('PUT')
                        <fieldset>
                            <legend class="form-label fs-6 mb-2">Show the portal in</legend>
                            <div class="theme-choices d-flex flex-wrap gap-2 mb-3">
                                @foreach (\App\Models\User::THEMES as $value => $label)
                                    <input type="radio" class="btn-check" name="theme" id="theme-{{ $value }}" value="{{ $value }}" @checked($currentTheme === $value)>
                                    <label class="btn btn-outline-primary btn-sm" for="theme-{{ $value }}">{{ $label }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                        <p class="small text-secondary">Your choice is saved to your account, so it applies wherever you sign in.</p>
                        <button type="submit" class="btn btn-primary" data-loading-text="Saving…">Save appearance</button>
                    </form>
                </div>
            </div>

            {{-- MPP announcement and volunteer e-mails, students only (decision 30, 24 Nov 2026). --}}
            @if ($user->role === \App\Models\User::ROLE_STUDENT)
                <div class="card mb-4">
                    <div class="card-header">E-mail updates</div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('account.email-preference.update') }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="broadcast_emails" value="0">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" role="switch" id="broadcast_emails" name="broadcast_emails" value="1" @checked($user->broadcast_emails)>
                                <label class="form-check-label" for="broadcast_emails">E-mail me the announcements and volunteer programs the MPP sends</label>
                            </div>
                            <p class="small text-secondary">E-mails about your own proposals, letterhead requests and E-Aduan reports always come.</p>
                            <button type="submit" class="btn btn-primary" data-loading-text="Saving…">Save e-mail choice</button>
                        </form>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header">Password</div>
                <div class="card-body">
                    <p class="text-secondary mb-3">Change your password, or get a reset link if you have forgotten it.</p>
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#password-panel"
                            aria-expanded="{{ $passwordOpen ? 'true' : 'false' }}" aria-controls="password-panel">Change password</button>
                    <div class="collapse {{ $passwordOpen ? 'show' : '' }}" id="password-panel">
                    <div class="border-top mt-3 pt-3">
                    <form method="POST" action="{{ route('account.password.update') }}" novalidate>
                        @csrf
                        @method('PUT')
                        <div class="mb-3">
                            <label for="current_password" class="form-label">Current password</label>
                            <input type="password" id="current_password" name="current_password" autocomplete="current-password" required
                                   class="form-control {{ $pw->has('current_password') ? 'is-invalid' : '' }}">
                            @if ($pw->has('current_password')) <div class="invalid-feedback">{{ $pw->first('current_password') }}</div> @endif
                        </div>
                        <div class="mb-3">
                            <label for="new_password" class="form-label">New password</label>
                            <input type="password" id="new_password" name="password" autocomplete="new-password" required aria-describedby="new-password-help"
                                   class="form-control {{ $pw->has('password') ? 'is-invalid' : '' }}">
                            <div id="new-password-help" class="form-text">At least 8 characters, including letters and numbers.</div>
                            @if ($pw->has('password')) <div class="invalid-feedback">{{ $pw->first('password') }}</div> @endif
                        </div>
                        <div class="mb-3">
                            <label for="new_password_confirmation" class="form-label">Confirm new password</label>
                            <input type="password" id="new_password_confirmation" name="password_confirmation" autocomplete="new-password" required class="form-control">
                        </div>
                        <button type="submit" class="btn btn-primary" data-loading-text="Changing…">Save new password</button>
                    </form>

                    <hr>
                    <p class="mb-2"><strong>Forgot your password?</strong> We e-mail a reset link to {{ $user->email }} and sign you out so you can use it.</p>
                    <form method="POST" action="{{ route('account.password.forgot') }}">
                        @csrf
                        <button type="submit" class="btn btn-link p-0"
                                data-confirm="Send a password reset link to your e-mail and sign out now?" data-confirm-title="Reset your password" data-confirm-ok="Send link and sign out" data-confirm-cancel="Stay signed in">Send me a reset link</button>
                    </form>
                    </div>
                    </div>
                </div>
            </div>

            @if ($isStudent)
                <div class="card border-danger mt-4">
                    <div class="card-header text-danger fw-semibold">Delete my account</div>
                    <div class="card-body">
                        <p class="text-secondary mb-3">Permanently remove your account and personal details from the portal.</p>
                        <button type="button" class="btn btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#delete-panel"
                                aria-expanded="{{ $deleteOpen ? 'true' : 'false' }}" aria-controls="delete-panel">Delete account</button>
                        <div class="collapse {{ $deleteOpen ? 'show' : '' }}" id="delete-panel">
                        <div class="border-top mt-3 pt-3">
                        <p>Deleting your account:</p>
                        <ul>
                            <li>stops you signing in, straight away and on every device;</li>
                            <li>removes your name, matric number, email, phone number and picture from the portal;</li>
                            <li>cancels your upcoming volunteer registrations, so the places go to others.</li>
                        </ul>
                        <p>
                            The MPP must keep its records, so proposals, letterhead requests, E-Aduan reports and their history
                            <strong>stay in the portal without your details</strong>, shown as "Deleted student".
                            You can register again later with the same matric number and email, but you will start with a new, empty account.
                        </p>

                        @php $openTotal = array_sum($openItems ?? []); @endphp
                        @if ($openTotal > 0)
                            <div class="alert alert-warning" role="status">
                                <strong>You still have work in progress:</strong>
                                <ul class="mb-0 mt-1">
                                    @if ($openItems['proposals']) <li>{{ $openItems['proposals'] }} event {{ Str::plural('proposal', $openItems['proposals']) }} not yet decided</li> @endif
                                    @if ($openItems['letterheads']) <li>{{ $openItems['letterheads'] }} letterhead {{ Str::plural('request', $openItems['letterheads']) }} waiting to be processed</li> @endif
                                    @if ($openItems['reports']) <li>{{ $openItems['reports'] }} open E-Aduan {{ Str::plural('report', $openItems['reports']) }}</li> @endif
                                    @if ($openItems['volunteer']) <li>{{ $openItems['volunteer'] }} upcoming volunteer {{ Str::plural('registration', $openItems['volunteer']) }} (will be cancelled)</li> @endif
                                </ul>
                                <span class="d-block mt-1 small">You can still delete your account; the MPP will see these without your details and cannot contact you about them.</span>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('account.destroy') }}" novalidate>
                            @csrf
                            <div class="mb-3">
                                <label for="password" class="form-label">Enter your password to confirm</label>
                                <input type="password" id="password" name="password"
                                       class="form-control @error('password') is-invalid @enderror"
                                       autocomplete="current-password" required
                                       @error('password') aria-describedby="password-error" @enderror>
                                @error('password')
                                    <div id="password-error" class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="form-check mb-3">
                                <input class="form-check-input @error('confirm_delete') is-invalid @enderror" type="checkbox" value="1"
                                       id="confirm_delete" name="confirm_delete"
                                       @error('confirm_delete') aria-describedby="confirm-error" @enderror>
                                <label class="form-check-label" for="confirm_delete">I understand that this cannot be undone.</label>
                                @error('confirm_delete')
                                    <div id="confirm-error" class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>
                            <button type="submit" class="btn btn-danger w-100"
                                    data-confirm="Delete your account now? You will be signed out and this cannot be undone." data-confirm-title="Delete your account" data-confirm-ok="Delete my account" data-confirm-cancel="Keep my account" data-confirm-danger
                                    data-loading-text="Deleting…">Delete my account</button>
                        </form>
                        </div>
                        </div>
                    </div>
                </div>
            @else
                <div class="card mt-4">
                    <div class="card-header">Closing this account</div>
                    <div class="card-body">
                        <p class="mb-0">
                            @if ($user->role === \App\Models\User::ROLE_OWNER)
                                The System Owner account cannot be closed from the portal; it is managed on the server.
                            @else
                                MPP Administrator accounts are managed by the System Owner. Ask the System Owner if this account should be suspended.
                            @endif
                        </p>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
