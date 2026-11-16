<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken as BaseValidateCsrfToken;

/**
 * Laravel's CSRF check, unchanged, except that it does not send the extra XSRF-TOKEN cookie.
 *
 * That cookie exists so JavaScript frameworks can read the token; it cannot be HttpOnly, and
 * the Nikto scan reports it. The portal never needs it: every form carries the token in a
 * hidden _token field (Blade's @csrf), which is what this middleware checks.
 */
class ValidateCsrfToken extends BaseValidateCsrfToken
{
    protected $addHttpCookie = false;
}
