<?php

use App\Http\Controllers\Admin\AnnouncementController as AdminAnnouncementController;
use App\Http\Controllers\Admin\LetterheadProcessController;
use App\Http\Controllers\Admin\EAduanReviewController;
use App\Http\Controllers\Admin\ProposalPhaseController;
use App\Http\Controllers\Admin\ProposalReviewController;
use App\Http\Controllers\Admin\TemplateDocumentController as AdminTemplateDocumentController;
use App\Http\Controllers\TemplateDocumentDownloadController;
use App\Http\Controllers\Admin\EmailBroadcastController;
use App\Http\Controllers\EmailPreferenceController;
use App\Http\Controllers\Student\EAduanController as StudentEAduanController;
use App\Http\Controllers\Admin\VolunteerProgramController;
use App\Http\Controllers\Student\VolunteerController as StudentVolunteerController;
use App\Http\Controllers\Student\LetterheadController as StudentLetterheadController;
use App\Http\Controllers\AccountSettingsController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\Student\ProposalController as StudentProposalController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Owner\UserController;
use App\Http\Controllers\Owner\VerificationController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('home') : redirect()->route('login'));

// AUTH-01 .. AUTH-05: signed-out pages
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])
        ->middleware('throttle:10,1')->name('register.store');
    Route::get('/register/submitted', [RegisterController::class, 'submitted'])->name('register.submitted');

    // Forgot password (decided by the researcher, 18 Nov 2026)
    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])
        ->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:5,1')->name('password.update');

    // New confirmation link for someone who cannot sign in yet (an administrator request)
    Route::get('/verify-email/resend', [EmailVerificationController::class, 'resendForm'])->name('verification.resend-form');
});

// "Stop these e-mails" link in MPP e-mails (decision 30): signed, works without signing in; the page has a button.
Route::get('/email/stop/{user}', [EmailPreferenceController::class, 'confirm'])
    ->middleware(['signed', 'throttle:20,1'])->whereNumber('user')->name('email.unsubscribe');
Route::post('/email/stop/{user}', [EmailPreferenceController::class, 'unsubscribe'])
    ->middleware(['signed', 'throttle:20,1'])->whereNumber('user')->name('email.unsubscribe.confirm');

// E-mail confirmation link: works signed in or signed out (signature checked in the controller).
Route::get('/verify-email/{user}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware('throttle:10,1')->where('hash', '[0-9a-f]{40}')->name('verification.verify');
// Signed-in: resend for the current account. Signed-out: by matric number or e-mail.
Route::post('/verify-email/resend', [EmailVerificationController::class, 'resend'])
    ->middleware('throttle:3,10')->name('verification.resend');

Route::middleware(['auth', 'active', 'verified.email', 'profile.complete'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/verify-email', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/home', [HomeController::class, 'redirect'])->name('home');
    // Calendar of announcements and volunteer programs, every role (20 Nov 2026).
    Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');

    // Account settings (every role); students can delete their own account (19 Nov 2026).
    Route::get('/account', [AccountSettingsController::class, 'show'])->name('account.settings');
    Route::put('/account/profile', [AccountSettingsController::class, 'updateProfile'])
        ->middleware('throttle:20,1')->name('account.profile.update');
    Route::put('/account/appearance', [AccountSettingsController::class, 'updateAppearance'])
        ->middleware('throttle:20,1')->name('account.appearance.update');
    Route::put('/account/email-preference', [EmailPreferenceController::class, 'update'])
        ->middleware(['throttle:20,1', 'role:student'])->name('account.email-preference.update');
    Route::put('/account/password', [AccountSettingsController::class, 'updatePassword'])
        ->middleware('throttle:5,1')->name('account.password.update');
    Route::post('/account/password/forgot', [AccountSettingsController::class, 'forgotPassword'])
        ->middleware('throttle:3,10')->name('account.password.forgot');
    Route::get('/account/photo/{user}', [AccountSettingsController::class, 'photo'])->name('account.photo');
    Route::post('/account/delete', [AccountSettingsController::class, 'destroy'])
        ->middleware('throttle:5,1')->name('account.destroy');

    // AUTH-06 Student home
    Route::middleware('role:student')->group(function () {
        Route::get('/student', [HomeController::class, 'student'])->name('student.home');

        // Journey 2: PROP-01, 02, 04, 05, 06
        Route::get('/proposals', [StudentProposalController::class, 'index'])->name('proposals.index');
        Route::get('/proposals/new', [StudentProposalController::class, 'create'])->name('proposals.create');
        Route::post('/proposals', [StudentProposalController::class, 'store'])
            ->middleware('throttle:20,1')->name('proposals.store');
        Route::get('/proposals/{proposal}', [StudentProposalController::class, 'show'])->name('proposals.show');
        Route::get('/proposals/{proposal}/revise', [StudentProposalController::class, 'edit'])->name('proposals.edit');
        Route::post('/proposals/{proposal}/resubmit', [StudentProposalController::class, 'resubmit'])
            ->middleware('throttle:20,1')->name('proposals.resubmit');
        // Post-program report after the approved programme (decision 34, 26 Nov 2026).
        Route::post('/proposals/{proposal}/report', [StudentProposalController::class, 'submitReport'])
            ->middleware('throttle:20,1')->name('proposals.report.store');

        // Journey 3: LTR-01, 02, 03, 05, 06
        Route::get('/letterheads', [StudentLetterheadController::class, 'index'])->name('letterheads.index');
        Route::get('/letterheads/new', [StudentLetterheadController::class, 'create'])->name('letterheads.create');
        Route::post('/letterheads', [StudentLetterheadController::class, 'store'])
            ->middleware('throttle:20,1')->name('letterheads.store');
        Route::get('/letterheads/{letterhead}', [StudentLetterheadController::class, 'show'])->name('letterheads.show');

        // Journey 5: VOL-02, 03, 04, 06
        Route::get('/volunteer', [StudentVolunteerController::class, 'index'])->name('volunteer.index');
        Route::get('/volunteer/{program}', [StudentVolunteerController::class, 'show'])->name('volunteer.show');
        Route::post('/volunteer/{program}/register', [StudentVolunteerController::class, 'register'])
            ->middleware('throttle:20,1')->name('volunteer.register');
        Route::post('/volunteer/{program}/cancel', [StudentVolunteerController::class, 'cancel'])
            ->middleware('throttle:20,1')->name('volunteer.cancel');

        // Journey 6: ADU-01, 02, 03, 05, 06
        Route::get('/aduan', [StudentEAduanController::class, 'index'])->name('aduan.index');
        Route::get('/aduan/new', [StudentEAduanController::class, 'create'])->name('aduan.create');
        Route::post('/aduan', [StudentEAduanController::class, 'store'])
            ->middleware('throttle:10,1')->name('aduan.store');
        Route::get('/aduan/{report}', [StudentEAduanController::class, 'show'])->name('aduan.show');
    });

    // MPP Administrator
    Route::middleware('role:admin')->group(function () {
        Route::get('/admin', [HomeController::class, 'admin'])->name('admin.dashboard');

        // Journey 2: PROP-03
        Route::get('/admin/proposals', [ProposalReviewController::class, 'index'])->name('admin.proposals.index');
        // Proposal phases and the per-phase report (20 Nov 2026).
        Route::get('/admin/phases', [ProposalPhaseController::class, 'index'])->name('admin.phases.index');
        Route::post('/admin/phases', [ProposalPhaseController::class, 'store'])->middleware('throttle:20,1')->name('admin.phases.store');
        Route::get('/admin/phases/{phase}/edit', [ProposalPhaseController::class, 'edit'])->name('admin.phases.edit');
        Route::put('/admin/phases/{phase}', [ProposalPhaseController::class, 'update'])->middleware('throttle:20,1')->name('admin.phases.update');
        Route::post('/admin/phases/{phase}/mode', [ProposalPhaseController::class, 'mode'])->middleware('throttle:20,1')->name('admin.phases.mode');
        Route::get('/admin/phases/{phase}/report', [ProposalPhaseController::class, 'report'])->name('admin.phases.report');
        Route::get('/admin/phases/{phase}/report/download', [ProposalPhaseController::class, 'download'])->middleware('throttle:20,1')->name('admin.phases.download');
        Route::post('/admin/proposals/{proposal}/phase', [ProposalPhaseController::class, 'assign'])->name('admin.proposals.phase');
        Route::get('/admin/proposals/{proposal}', [ProposalReviewController::class, 'show'])->name('admin.proposals.show');
        Route::post('/admin/proposals/{proposal}/start-review', [ProposalReviewController::class, 'startReview'])->name('admin.proposals.start-review');
        Route::post('/admin/proposals/{proposal}/decision', [ProposalReviewController::class, 'decide'])->name('admin.proposals.decide');
        Route::post('/admin/proposals/{proposal}/approval-document', [ProposalReviewController::class, 'attachApprovalDocument'])->name('admin.proposals.approval-document');

        // Journey 3: LTR-04
        Route::get('/admin/letterheads', [LetterheadProcessController::class, 'index'])->name('admin.letterheads.index');
        Route::get('/admin/letterheads/report/download', [LetterheadProcessController::class, 'report'])->middleware('throttle:20,1')->name('admin.letterheads.report');
        Route::get('/admin/letterheads/{letterhead}', [LetterheadProcessController::class, 'show'])->name('admin.letterheads.show');
        Route::post('/admin/letterheads/{letterhead}/issue', [LetterheadProcessController::class, 'issue'])->name('admin.letterheads.issue');
        Route::post('/admin/letterheads/{letterhead}/reject', [LetterheadProcessController::class, 'reject'])->name('admin.letterheads.reject');

        // Journey 5: VOL-01, VOL-05
        Route::get('/admin/volunteer', [VolunteerProgramController::class, 'index'])->name('admin.volunteer.index');
        Route::get('/admin/volunteer/new', [VolunteerProgramController::class, 'create'])->name('admin.volunteer.create');
        Route::post('/admin/volunteer', [VolunteerProgramController::class, 'store'])->name('admin.volunteer.store');
        Route::get('/admin/volunteer/{program}', [VolunteerProgramController::class, 'show'])->name('admin.volunteer.show');
        Route::get('/admin/volunteer/{program}/download', [VolunteerProgramController::class, 'download'])
            ->middleware('throttle:20,1')->name('admin.volunteer.download');
        Route::post('/admin/volunteer/{program}/status', [VolunteerProgramController::class, 'changeStatus'])->name('admin.volunteer.status');
        Route::post('/admin/volunteer/{program}/slots', [VolunteerProgramController::class, 'updateSlots'])->name('admin.volunteer.slots');
        Route::post('/admin/volunteer/{program}/details', [VolunteerProgramController::class, 'updateDetails'])->name('admin.volunteer.details');

        // Journey 6: ADU-04
        Route::get('/admin/aduan', [EAduanReviewController::class, 'index'])->name('admin.aduan.index');
        Route::get('/admin/aduan/{report}', [EAduanReviewController::class, 'show'])->name('admin.aduan.show');
        Route::post('/admin/aduan/{report}/update', [EAduanReviewController::class, 'update'])->name('admin.aduan.update');

        // E-mail an announcement or volunteer program to students, now or later (decision 30, 24 Nov 2026).
        Route::get('/admin/email', [EmailBroadcastController::class, 'index'])->name('admin.email.index');
        Route::get('/admin/email/new', [EmailBroadcastController::class, 'create'])->name('admin.email.create');
        Route::post('/admin/email', [EmailBroadcastController::class, 'store'])->middleware('throttle:20,1')->name('admin.email.store');
        Route::get('/admin/email/{broadcast}/edit', [EmailBroadcastController::class, 'edit'])->name('admin.email.edit');
        Route::put('/admin/email/{broadcast}', [EmailBroadcastController::class, 'update'])->middleware('throttle:20,1')->name('admin.email.update');
        Route::post('/admin/email/{broadcast}/cancel', [EmailBroadcastController::class, 'cancel'])->middleware('throttle:20,1')->name('admin.email.cancel');

        // Official forms and templates that students download (decision 29, 23 Nov 2026).
        Route::get('/admin/documents', [AdminTemplateDocumentController::class, 'index'])->name('admin.documents.index');
        // Adding new documents through the portal was removed by decision 31 (no store route); Replace and Hide remain.
        Route::post('/admin/documents/{document}/replace', [AdminTemplateDocumentController::class, 'replace'])->middleware('throttle:20,1')->name('admin.documents.replace');
        Route::post('/admin/documents/{document}/visibility', [AdminTemplateDocumentController::class, 'visibility'])->middleware('throttle:20,1')->name('admin.documents.visibility');

        // Journey 4: ANN-01, ANN-02, ANN-05
        Route::get('/admin/announcements',[AdminAnnouncementController::class, 'index'])->name('admin.announcements.index');
        Route::get('/admin/announcements/new', [AdminAnnouncementController::class, 'create'])->name('admin.announcements.create');
        Route::post('/admin/announcements', [AdminAnnouncementController::class, 'store'])->name('admin.announcements.store');
        Route::get('/admin/announcements/{announcement}/edit', [AdminAnnouncementController::class, 'edit'])->name('admin.announcements.edit');
        Route::put('/admin/announcements/{announcement}', [AdminAnnouncementController::class, 'update'])->name('admin.announcements.update');
        Route::post('/admin/announcements/{announcement}/archive', [AdminAnnouncementController::class, 'archive'])->name('admin.announcements.archive');
    });

    // Journey 4: ANN-03, ANN-04 — every active role reads the feed (thesis Table 4.1).
    Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::get('/announcements/{announcement}', [AnnouncementController::class, 'show'])->name('announcements.show');

    // OWN-01 .. OWN-05 System Owner
    Route::middleware('role:owner')->prefix('owner')->name('owner.')->group(function () {
        Route::get('/', [HomeController::class, 'owner'])->name('dashboard');

        Route::get('/verifications', [VerificationController::class, 'index'])->name('verifications.index');
        Route::get('/verifications/{user}', [VerificationController::class, 'show'])->name('verifications.show');
        Route::post('/verifications/{user}', [VerificationController::class, 'decide'])->name('verifications.decide');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::put('/users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');
        Route::put('/users/{user}/role', [UserController::class, 'updateRole'])->name('users.role');
        Route::post('/users/{user}/release-identifiers', [UserController::class, 'releaseIdentifiers'])->name('users.release');
        Route::post('/users/{user}/unlock', [UserController::class, 'unlock'])->name('users.unlock');
    });

    // Official forms and templates in Word format (decision 29, 23 Nov 2026): students and MPP administrators.
    Route::middleware('role:student,admin')->group(function () {
        Route::get('/documents/{document}', [TemplateDocumentDownloadController::class, 'download'])
            ->whereNumber('document')->middleware('throttle:60,1')->name('documents.download');
    });

    // OWN-06 Audit log (admin + owner, thesis Table 4.1)
    Route::middleware('role:admin,owner')->group(function () {
        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit.index');
        Route::get('/audit-log/{log}', [AuditLogController::class, 'show'])->name('audit.show');
    });

    // Journey 8: SUP-01, SUP-02 — every active role has its own notification list.
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/open', [NotificationController::class, 'open'])
        ->whereUuid('notification')->name('notifications.open');

    // Protected downloads: authorised per record by policy, never public URLs.
    Route::get('/files/{attachment}', [DownloadController::class, 'attachment'])->name('files.download');
    Route::get('/files/{attachment}/image', [DownloadController::class, 'image'])->name('files.image');
    Route::get('/letterheads/{letterhead}/pdf', [DownloadController::class, 'issuedLetterhead'])->name('letterheads.download');
});
