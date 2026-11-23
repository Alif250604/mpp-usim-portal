@extends('layouts.app')

@section('title', 'Account status')

@section('content')
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ \App\Support\QueueReturn::url('owner.users.index') }}">Manage users</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $user->fullName() }}</li>
        </ol>
    </nav>

    @include('partials.detail-head', [
        'title' => $user->fullName(),
        'badges' => ['partials.status-badge' => ['status' => $user->status]],
        'next' => $user->isLockedOut() ? 'Unlock the account if the person asked for it' : null,
        'nextTarget' => null,
        'back' => \App\Support\QueueReturn::url('owner.users.index'),
        'backLabel' => 'Back to users',
    ])

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card mb-4">
                <div class="card-header">Account details</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Role</dt>
                        <dd class="col-sm-8">{{ \App\Models\User::roleLabel($user->role) }}</dd>
                        <dt class="col-sm-4">Current status</dt>
                        <dd class="col-sm-8">@include('partials.status-badge', ['status' => $user->status])</dd>
                        <dt class="col-sm-4">Matric number</dt>
                        <dd class="col-sm-8">{{ $user->matric_no ?? 'Not provided' }}</dd>
                        <dt class="col-sm-4">Faculty</dt>
                        <dd class="col-sm-8">{{ $user->facultyName() ?? 'Not provided' }}</dd>
                        <dt class="col-sm-4">Phone number</dt>
                        <dd class="col-sm-8">{{ $user->phoneForDisplay() ?? 'Not provided' }}</dd>
                        <dt class="col-sm-4">Profile picture</dt>
                        <dd class="col-sm-8">@include('partials.avatar', ['person' => $user, 'size' => 56])</dd>
                        <dt class="col-sm-4">Verified by</dt>
                        <dd class="col-sm-8">{{ $user->verifier?->fullName() ?? '—' }}{{ $user->verified_at ? ' on '.$user->verified_at->local()->format('j M Y, g:i A') : '' }}</dd>
                        <dt class="col-sm-4">Email</dt>
                        <dd class="col-sm-8 text-break">{{ $user->email }}</dd>
                        <dt class="col-sm-4">Registered</dt>
                        <dd class="col-sm-8 mb-0">{{ $user->created_at->local()->format('j M Y, g:i A') }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card">
                <div class="card-header">Account history</div>
                @if ($history->isEmpty())
                    <div class="card-body text-secondary">No account actions recorded.</div>
                @else
                    <ul class="list-group list-group-flush">
                        @foreach ($history as $log)
                            <li class="list-group-item">
                                <div class="d-flex flex-wrap justify-content-between gap-2">
                                    <strong>{{ \App\Models\AuditLog::actionLabel($log->action_performed) }}</strong>
                                    <a href="{{ route('audit.show', $log) }}" class="small">{{ $log->timestamp->local()->format('j M Y, g:i A') }}</a>
                                </div>
                                <div class="small text-secondary">
                                    By {{ $log->user?->fullName() ?? 'System' }}
                                    @if (isset($log->details['from_status'], $log->details['to_status']))
                                        · {{ ucfirst($log->details['from_status']) }} → {{ ucfirst($log->details['to_status']) }}
                                    @elseif (isset($log->details['from_role'], $log->details['to_role']))
                                        · {{ \App\Models\User::roleLabel($log->details['from_role']) }} → {{ \App\Models\User::roleLabel($log->details['to_role']) }}
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        <div class="col-lg-5">
            {{-- Locked after 3 wrong passwords (22 Nov 2026): the Owner can unlock, as well as the reset e-mail. --}}
            @if ($user->isLockedOut())
                <div class="card mb-4">
                    <div class="card-header">Locked after 3 wrong passwords</div>
                    <div class="card-body">
                        <p>Nobody can sign in to this account, even with the right password, until it is unlocked here or its password is reset by e-mail.</p>
                        <p class="small text-secondary">Someone else may have typed the wrong passwords. Unlock it only after {{ $user->first_name }} asks you to. The password does not change.</p>
                        <form method="POST" action="{{ route('owner.users.unlock', $user) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary w-100"
                                    data-confirm="Unlock the account of {{ $user->fullName() }}? They will sign in with their current password." data-confirm-title="Unlock account" data-confirm-ok="Unlock account" data-confirm-cancel="Keep locked"
                                    data-loading-text="Unlocking…">Unlock account</button>
                        </form>
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-header">Change access</div>
                <div class="card-body">
                    @if ($user->status === 'pending')
                        <p class="mb-3">This registration has not been verified yet.</p>
                        <a href="{{ route('owner.verifications.show', $user) }}" class="btn btn-primary w-100">Review registration</a>
                    @elseif ($user->role === 'owner')
                        <p class="text-secondary mb-0">System Owner accounts cannot be changed from this screen.</p>
                    @elseif (empty($targets))
                        <p class="text-secondary mb-0">No status changes are available for this account.</p>
                    @else
                        <form method="POST" action="{{ route('owner.users.status', $user) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="expected_status" value="{{ $user->status }}">
                            <p>Current status: @include('partials.status-badge', ['status' => $user->status])</p>
                            <div class="mb-3">
                                <label for="status" class="form-label">New status</label>
                                <select id="status" name="status" class="form-select @error('status') is-invalid @enderror">
                                    @foreach ($targets as $target)
                                        <option value="{{ $target }}">
                                            {{ \App\Models\User::statusLabel($target) }}
                                            — {{ $target === 'active' ? 'allow sign-in' : 'block sign-in' }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <button type="submit" class="btn btn-primary w-100"
                                    data-confirm="Change the account status for {{ $user->fullName() }}?" data-confirm-title="Change account status" data-confirm-ok="Save account status" data-confirm-cancel="Go back"
                                    data-loading-text="Saving…">Save account status</button>
                        </form>
                    @endif
                </div>
            </div>

            @if (! empty($roleTargets))
                @php $newRole = $roleTargets[0]; @endphp
                <div class="card mt-4">
                    <div class="card-header">Change role</div>
                    <div class="card-body">
                        <p class="mb-2">Current role: <strong>{{ \App\Models\User::roleLabel($user->role) }}</strong></p>
                        <p class="text-secondary small">
                            @if ($newRole === 'admin')
                                As an MPP Administrator they will have administrator access and can sign in with their email or matric number.
                            @else
                                As a Student they will sign in with their matric number
                                ({{ $user->matric_no ?? 'none recorded — this change is not possible' }}).
                            @endif
                            Any open sessions are ended. The change is recorded in the audit log.
                        </p>
                        <form method="POST" action="{{ route('owner.users.role', $user) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="expected_role" value="{{ $user->role }}">
                            <input type="hidden" name="role" value="{{ $newRole }}">
                            @error('role') <div class="alert alert-danger py-2" role="alert">{{ $message }}</div> @enderror
                            <button type="submit" class="btn btn-outline-primary w-100"
                                    data-confirm="Change {{ $user->fullName() }} to {{ \App\Models\User::roleLabel($newRole) }}?" data-confirm-title="Change role" data-confirm-ok="Change role" data-confirm-cancel="Keep current role"
                                    data-loading-text="Saving…">Change to {{ \App\Models\User::roleLabel($newRole) }}</button>
                        </form>
                    </div>
                </div>
            @endif

            @if ($user->isClosedByHolder())
                <div class="alert alert-secondary mt-4 mb-0" role="status">
                    <strong>Deleted by the student</strong> on {{ $user->closed_at->local()->format('j M Y, g:i A') }}.
                    Their name, matric number and email were removed; their records and history are kept.
                    It cannot be reactivated. The person can register again as a new account.
                </div>
            @elseif ($user->identifiersReleased())
                <div class="alert alert-secondary mt-4 mb-0" role="status">
                    This account's matric number and email were released so the genuine student could register.
                    It cannot be reactivated.
                </div>
            @elseif (in_array($user->status, ['rejected', 'suspended'], true) && $user->role !== 'owner')
                <div class="card mt-4">
                    <div class="card-header">Someone else registered with these details?</div>
                    <div class="card-body">
                        <p class="small mb-2">
                            If this {{ $user->status }} account was registered with another student's matric number or email, that student cannot register while
                            this account holds them. Releasing replaces them here with unusable placeholders so the genuine student can register;
                            then they can register again.
                        </p>
                        <p class="small text-secondary">
                            The record and its history are kept. This cannot be undone, and the account can never be reactivated.
                        </p>
                        <p class="small mb-2">
                            <strong>Identity check (MPP rule):</strong> release only when the request comes from the genuine
                            student's own USIM email account. A request from any other email address, or by phone or chat, is not enough.
                        </p>
                        <form method="POST" action="{{ route('owner.users.release', $user) }}" novalidate>
                            @csrf
                            <div class="form-check mb-3">
                                <input class="form-check-input @error('confirm_identity_checked') is-invalid @enderror" type="checkbox"
                                       value="1" id="confirm_identity_checked" name="confirm_identity_checked">
                                <label class="form-check-label small" for="confirm_identity_checked">
                                    I have received this request from the genuine student's own USIM email account.
                                </label>
                                @error('confirm_identity_checked') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <button type="submit" class="btn btn-outline-danger w-100"
                                    data-confirm="Release the matric number and email held by this account? This cannot be undone." data-confirm-title="Release matric number and email" data-confirm-ok="Release them" data-confirm-cancel="Keep them" data-confirm-danger
                                    data-loading-text="Releasing…">Release matric number and email</button>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
