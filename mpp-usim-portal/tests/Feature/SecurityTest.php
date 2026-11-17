<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use App\Http\Middleware\ValidateCsrfToken as PortalValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TC-16 and the pre-scan hardening from the testing-phase plan (Part B1). */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Laravel skips CSRF checking while unit tests run. Swap in the real middleware with only
     * that skip removed, so the check below exercises the same code the live server runs.
     */
    private function enforceCsrf(): void
    {
        $this->app->bind(PortalValidateCsrfToken::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends PortalValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    /** TC-16 (Table 5.1): a form submitted without a CSRF token is refused with 419 and nothing happens. */
    public function test_tc16_form_without_csrf_token_is_refused_with_419(): void
    {
        $this->enforceCsrf();
        User::factory()->create(['matric_no' => '1234567']);

        $this->withSession(['_token' => 'real-session-token'])
            ->post('/login', ['login' => '1234567', 'password' => $this->pw()])
            ->assertStatus(419);
        $this->assertGuest();
        $this->assertDatabaseMissing('audit_logs', ['action_performed' => 'login']);

        // A wrong token is refused the same way.
        $this->post('/login', ['_token' => 'forged-token', 'login' => '1234567', 'password' => $this->pw()])
            ->assertStatus(419);
        $this->assertGuest();
    }

    public function test_tc16_signed_in_action_without_token_saves_nothing(): void
    {
        $this->enforceCsrf();
        Storage::fake('local');
        $student = User::factory()->create();

        $this->actingAs($student)->withSession(['_token' => 'real-session-token'])
            ->post(route('aduan.store'), [
                'title' => 'Forged report', 'category' => 'Other', 'description' => 'Sent from another site without a token',
            ])->assertStatus(419);
        $this->assertDatabaseCount('e_aduan', 0);
    }

    /** Control case: the same requests succeed with the session's token, so the 419 above is the CSRF check. */
    public function test_tc16_control_with_valid_token_succeeds(): void
    {
        $this->enforceCsrf();
        $student = User::factory()->create(['matric_no' => '1234567']);

        $this->withSession(['_token' => 'real-session-token'])
            ->post('/login', ['_token' => 'real-session-token', 'login' => '1234567', 'password' => $this->pw()])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($student);
    }

    public function test_security_headers_on_pages_errors_and_downloads(): void
    {
        Storage::fake('local');
        $student = User::factory()->create();
        $this->actingAs($student)->post(route('aduan.store'), [
            'title' => 'T', 'category' => 'Other', 'description' => 'Long enough description here',
            'attachments' => [$this->fakePdf('evidence.pdf')],
        ]);
        $file = \App\Models\Attachment::firstOrFail();

        $responses = [
            'sign-in page' => $this->get('/login'),
            'signed-in page' => $this->get(route('student.home')),
            'file download' => $this->get(route('files.download', $file)),
            '403 page' => $this->get(route('admin.dashboard')),
            '404 page' => $this->get('/no-such-page'),
        ];

        foreach ($responses as $label => $response) {
            $this->assertSame(SecurityHeaders::CONTENT_SECURITY_POLICY, $response->headers->get('Content-Security-Policy'), $label);
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'), $label);
            $this->assertSame('DENY', $response->headers->get('X-Frame-Options'), $label);
            $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'), $label);
            $this->assertNotNull($response->headers->get('Permissions-Policy'), $label);
            $this->assertNull($response->headers->get('X-Powered-By'), $label);
            $this->assertNull($response->headers->get('Strict-Transport-Security'), $label.' (plain HTTP)');
        }
        $responses['file download']->assertOk();
        $responses['403 page']->assertForbidden();
        $responses['404 page']->assertNotFound();
    }

    /** Nikto finding (trial scan 16 Nov 2026): no script-readable XSRF-TOKEN cookie; the session cookie stays HttpOnly. */
    public function test_no_script_readable_csrf_cookie_and_session_cookie_is_httponly(): void
    {
        $response = $this->get('/login')->assertOk()->assertSee('name="_token"', false);

        $names = array_map(fn ($c) => $c->getName(), $response->headers->getCookies());
        $this->assertNotContains('XSRF-TOKEN', $names);

        $session = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === config('session.cookie'));
        $this->assertNotNull($session, 'session cookie is set');
        $this->assertTrue($session->isHttpOnly());
        $this->assertSame('lax', $session->getSameSite());
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->get('https://localhost/login')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    /** Server failures show the portal's own page, which works under the policy (no inline CSS). */
    public function test_500_page_is_the_portal_page_with_the_policy_when_debug_is_off(): void
    {
        config(['app.debug' => false]);
        \Illuminate\Support\Facades\Route::middleware('web')->get('/__test-failure', fn () => throw new \RuntimeException('boom'));

        $response = $this->get('/__test-failure')->assertStatus(500)
            ->assertSee('Something went wrong')->assertDontSee('boom')
            ->assertSee('css/app.css', false)->assertDontSee('<style', false);
        $this->assertSame(SecurityHeaders::CONTENT_SECURITY_POLICY, $response->headers->get('Content-Security-Policy'));
    }

    public function test_debug_error_page_in_development_is_left_without_the_policy(): void
    {
        config(['app.debug' => true]);
        \Illuminate\Support\Facades\Route::middleware('web')->get('/__test-failure', fn () => throw new \RuntimeException('boom'));

        $response = $this->get('/__test-failure')->assertStatus(500);
        $this->assertNull($response->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    /** The CSP forbids inline script and inline style, so no view may rely on either. */
    /**
     * HTTPS scan on staging, 17 Nov 2026: a forged Host header was echoed into redirect URLs.
     * TrustHosts is global; Laravel only switches it off for local and unit-test runs, so the
     * check below forces it on and runs the same middleware the server runs.
     */
    public function test_only_the_application_host_is_trusted(): void
    {
        $this->assertTrue(app(\Illuminate\Contracts\Http\Kernel::class)->hasMiddleware(\Illuminate\Http\Middleware\TrustHosts::class));
        config(['app.url' => 'https://portal.example.edu.my']);

        $middleware = new class($this->app) extends \Illuminate\Http\Middleware\TrustHosts
        {
            protected function shouldSpecifyTrustedHosts()
            {
                return true;
            }
        };

        $forged = \Illuminate\Http\Request::create('https://attacker.example/login');
        $middleware->handle($forged, fn ($r) => response('ok'));
        try {
            $forged->getHost();
            $this->fail('A forged Host header must be rejected.');
        } catch (\Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException) {
        }

        $real = \Illuminate\Http\Request::create('https://portal.example.edu.my/login');
        $middleware->handle($real, fn ($r) => response('ok'));
        $this->assertSame('portal.example.edu.my', $real->getHost());
        \Illuminate\Http\Request::setTrustedHosts([]);
    }

    /**
     * Staging browser check, 17 Nov 2026: a 405 (for example GET /logout) showed Laravel's built-in
     * page, whose inline <style> the CSP blocks. Every error status now has a portal page.
     */
    public function test_every_error_status_uses_a_portal_page_without_inline_styles(): void
    {
        \Illuminate\Support\Facades\Route::get('/__status/{code}', fn (int $code) => abort($code));

        $this->get('/logout')->assertStatus(405)->assertSee('Request not accepted')->assertDontSee('<style', false)->assertSee('/css/app.css', false);
        $this->get('/__status/400')->assertStatus(400)->assertSee('Request not accepted')->assertDontSee('<style', false);
        $this->get('/__status/418')->assertStatus(418)->assertSee('418')->assertDontSee('<style', false);
        $this->get('/__status/502')->assertStatus(502)->assertSee('Something went wrong')->assertDontSee('<style', false);
    }

    /** HTTPS scan on staging, 17 Nov 2026: the portal has no API, so no path sends CORS headers. */
    public function test_no_cors_headers_are_sent_even_on_api_paths(): void
    {
        $this->get('/api/anything', ['Origin' => 'https://evil.example'])
            ->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->call('OPTIONS', '/api/anything', [], [], [], ['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_no_view_contains_inline_script_or_event_handlers(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $html = file_get_contents($file->getPathname());
            $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)[^>]*>/i', $html, $file->getFilename().' has an inline <script>');
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $html, $file->getFilename().' has an inline event handler');
            $this->assertStringNotContainsString('javascript:', $html, $file->getFilename());

            // E-mail templates (views/mail) are never served as web pages, so the CSP does not
            // apply; e-mail clients ignore external stylesheets, so they need inline styles.
            if (str_contains(str_replace('\\', '/', $file->getPathname()), '/views/mail/')) {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $html, $file->getFilename().' has an inline style attribute');
            $this->assertDoesNotMatchRegularExpression('/<style[\s>]/i', $html, $file->getFilename().' has an inline <style> block');
        }
    }
}
