<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\HomeController;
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
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/home', [HomeController::class, 'redirect'])->name('home');

    // AUTH-06 Student home
    Route::middleware('role:student')->group(function () {
        Route::get('/student', [HomeController::class, 'student'])->name('student.home');
    });

    // MPP Administrator
    Route::middleware('role:admin')->group(function () {
        Route::get('/admin', [HomeController::class, 'admin'])->name('admin.dashboard');
    });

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
    });

    // OWN-06 Audit log (admin + owner, thesis Table 4.1)
    Route::middleware('role:admin,owner')->group(function () {
        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit.index');
        Route::get('/audit-log/{log}', [AuditLogController::class, 'show'])->name('audit.show');
    });

    // Protected downloads: authorised per record by policy, never public URLs.
    Route::get('/files/{attachment}', [DownloadController::class, 'attachment'])->name('files.download');
    Route::get('/letterheads/{letterhead}/pdf', [DownloadController::class, 'issuedLetterhead'])->name('letterheads.download');
});
