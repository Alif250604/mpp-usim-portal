<?php

namespace Tests\Feature;

use App\Enums\AduanPriority;
use App\Enums\AduanStatus;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\EAduan;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Journey 6 through the real screens: ADU-01..06, TC-13, TC-15 and the storyboard error paths. */
class EAduanJourneyTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->student = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
    }

    private function submit(array $o = []): EAduan
    {
        $this->actingAs($this->student)->post(route('aduan.store'), $o + [
            'title' => 'Broken street light near the library', 'category' => 'Safety and security',
            'location' => 'Path behind Sample Library', 'description' => 'The light has been off for a week; the path is very dark at night.',
        ])->assertRedirect();

        return EAduan::latest('complaint_id')->firstOrFail();
    }

    private function update(EAduan $r, string $from, string $to, string $priority = 'medium', ?string $reason = null)
    {
        return $this->actingAs($this->admin)->post(route('admin.aduan.update', $r), array_filter([
            'expected_status' => $from, 'expected_revision' => $r->fresh()->revision, 'status' => $to, 'priority' => $priority, 'reason_code' => $reason,
        ]));
    }

    public function test_adu01_empty_state_and_form(): void
    {
        $this->actingAs($this->student)->get(route('aduan.index'))->assertOk()->assertSee('No reports yet')->assertSee('Submit E-Aduan');
        $this->get(route('aduan.create'))->assertOk()->assertSee('Category')->assertSee('Location')->assertSee('Evidence');
    }

    /** Confirmed 16 Nov 2026: exactly five categories are offered and accepted. */
    public function test_only_the_five_confirmed_categories_are_available(): void
    {
        $page = $this->actingAs($this->student)->get(route('aduan.create'));
        foreach (['Facilities', 'Safety and security', 'Student welfare', 'Feedback and suggestions', 'Other'] as $category) {
            $page->assertSee('<option value="'.$category.'"', false);
        }
        $page->assertDontSee('Cleanliness')->assertDontSee('Transport and parking');

        $this->post(route('aduan.store'), ['title' => 'T', 'category' => 'Cleanliness', 'description' => 'Long enough description here'])
            ->assertSessionHasErrors(['category' => 'Choose a category from the list.']);
        $this->assertDatabaseCount('e_aduan', 0);
    }

    /** TC-13 and ADU-02/03 */
    public function test_tc13_report_is_saved_open_and_appears_in_admin_list(): void
    {
        $r = $this->submit(['attachments' => [$this->fakePdf('photo-evidence.pdf')]]);

        $this->assertSame(AduanStatus::Open, $r->status);
        $this->assertSame(AduanPriority::Medium, $r->priority);
        $this->assertSame(1, Attachment::where('entity_type', 'e_aduan')->count());
        $this->assertSame(1, UserNotification::where('user_id', $this->admin->user_id)->where('type', 'e_aduan_submitted')->count());

        $this->get(route('aduan.show', $r))->assertOk()->assertSee('Submission recorded.')->assertSee('photo-evidence.pdf');
        $this->get(route('aduan.index'))->assertSee('Broken street light');

        $this->actingAs($this->admin)->get(route('admin.aduan.index'))->assertOk()->assertSee('Broken street light')->assertSee($this->student->fullName());
        $this->get(route('admin.aduan.show', $r))->assertOk()->assertSee('The light has been off for a week')->assertSee('Update status');
    }

    public function test_missing_fields_and_invalid_attachments_are_refused(): void
    {
        $this->actingAs($this->student)->post(route('aduan.store'), ['title' => '', 'category' => '', 'description' => 'short'])
            ->assertSessionHasErrors(['title', 'category', 'description']);
        $this->post(route('aduan.store'), [
            'title' => 'T', 'category' => 'Other', 'description' => 'Long enough description here',
            'attachments' => [UploadedFile::fake()->create('x.exe', 5, 'application/x-msdownload')],
        ])->assertSessionHasErrors('attachments.0');
        $this->post(route('aduan.store'), [
            'title' => 'T', 'category' => 'Other', 'description' => 'Long enough description here',
            'attachments' => [$this->fakePdf(), $this->fakePdf(), $this->fakePdf(), $this->fakePdf()],
        ])->assertSessionHasErrors('attachments');

        $this->assertDatabaseCount('e_aduan', 0);
        $this->assertDatabaseCount('attachments', 0);
    }

    /** ADU-04/05/06: open -> in progress (priority set) -> resolved -> closed, visible to the student. */
    public function test_status_progress_is_shown_to_the_student(): void
    {
        $r = $this->submit();

        $this->update($r, 'open', 'in_progress', 'high')->assertSessionHas('success', fn ($m) => str_contains($m, 'In progress'));
        $this->assertSame(AduanPriority::High, $r->fresh()->priority);
        $this->assertSame(1, UserNotification::where('user_id', $this->student->user_id)->where('type', 'e_aduan_status_changed')->count());
        $this->actingAs($this->student)->get(route('aduan.show', $r))->assertSee('In progress')->assertSee('There is no need to submit it again');

        $this->update($r, 'in_progress', 'resolved');
        $this->update($r, 'resolved', 'closed')->assertSessionHas('success'); // no reason needed after resolving

        $this->actingAs($this->student)->get(route('aduan.show', $r))->assertSee('Closed')->assertSee('My original report');
        $this->get(route('aduan.index'))->assertSee('Closed');
    }

    public function test_closing_without_resolving_requires_a_reason(): void
    {
        $r = $this->submit();

        $this->update($r, 'open', 'closed')->assertSessionHasErrors('reason_code');
        $this->assertSame(AduanStatus::Open, $r->fresh()->status);

        $this->update($r, 'open', 'closed', 'low', 'duplicate')->assertSessionHas('success');
        $this->assertSame(AduanStatus::Closed, $r->fresh()->status);
        $this->assertSame('duplicate', AuditLog::where('action_performed', 'e_aduan_updated')->latest('log_id')->first()->details['reason_code']);

        // Closed reports cannot be reopened.
        $this->update($r, 'closed', 'open')->assertSessionHas('warning');
        $this->actingAs($this->admin)->get(route('admin.aduan.show', $r))->assertSee('cannot be reopened');
    }

    public function test_invalid_jump_and_priority_only_change(): void
    {
        $r = $this->submit();

        $this->update($r, 'open', 'resolved')->assertSessionHas('warning');
        $this->assertSame(AduanStatus::Open, $r->fresh()->status);

        $this->update($r, 'open', 'open', 'high')->assertSessionHas('success', 'Priority updated.');
        $this->assertSame(0, UserNotification::where('type', 'e_aduan_status_changed')->count(), 'priority alone does not notify');
    }

    public function test_update_from_an_outdated_page_is_refused(): void
    {
        $r = $this->submit();
        $this->update($r, 'open', 'in_progress');

        $this->actingAs(User::factory()->admin()->create())->post(route('admin.aduan.update', $r), [
            'expected_status' => 'open', 'expected_revision' => 1, 'status' => 'closed', 'priority' => 'low', 'reason_code' => 'invalid',
        ])->assertSessionHas('warning', fn ($m) => str_contains($m, 'changed this report'));

        $this->assertSame(AduanStatus::InProgress, $r->fresh()->status);
    }

    /** TC-15 and storyboard privacy: other students and the Owner cannot read reports or files. */
    public function test_tc15_privacy_for_other_students_and_owner(): void
    {
        $r = $this->submit(['attachments' => [$this->fakePdf()]]);
        $file = Attachment::firstOrFail();
        $intruder = User::factory()->create();
        $owner = User::factory()->owner()->create();

        foreach ([$intruder, $owner] as $user) {
            $this->actingAs($user)->get(route('aduan.show', $r))->assertForbidden()->assertDontSee('Broken street light');
            $this->get(route('files.download', $file))->assertForbidden();
            $this->get(route('admin.aduan.show', $r))->assertForbidden();
        }
        $this->actingAs($intruder)->get(route('aduan.index'))->assertDontSee('Broken street light');
        $this->actingAs($owner)->get(route('admin.aduan.index'))->assertForbidden();

        $this->actingAs($this->student)->post(route('admin.aduan.update', $r), ['expected_status' => 'open', 'expected_revision' => 1, 'status' => 'closed', 'priority' => 'low', 'reason_code' => 'invalid'])->assertForbidden();
        $this->assertSame(AduanStatus::Open, $r->fresh()->status);
    }

    /** TC-17 (Table 5.1): a script typed into an E-Aduan report is stored as text and shown as text, never run. */
    public function test_tc17_script_in_eaduan_is_displayed_as_text_not_executed(): void
    {
        $payload = '<script>alert("xss")</script>';
        $r = $this->submit([
            'title' => 'Lamp '.$payload,
            'description' => 'Description with '.$payload.' and <img src=x onerror=alert(1)> inside.',
        ]);

        // Stored exactly as typed: nothing is stripped or altered on the way in.
        $this->assertStringContainsString($payload, $r->description);

        $escaped = '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;';
        $pages = [
            $this->actingAs($this->student)->get(route('aduan.show', $r)),
            $this->get(route('aduan.index')),
            $this->actingAs($this->admin)->get(route('admin.aduan.index')),
            $this->get(route('admin.aduan.show', $r)),
        ];
        foreach ($pages as $page) {
            $page->assertOk()
                ->assertDontSee($payload, false)
                ->assertDontSee('<img src=x onerror=alert(1)>', false)
                ->assertSee($escaped, false);
        }
    }

    public function test_report_text_never_reaches_audit_or_notifications_and_is_escaped(): void
    {
        $r = $this->submit(['description' => '<script>alert(1)</script> SECRET-DETAIL about the issue']);
        $this->update($r, 'open', 'in_progress');

        foreach (AuditLog::all() as $log) {
            $this->assertStringNotContainsString('SECRET-DETAIL', json_encode($log->details));
        }
        foreach (UserNotification::all() as $n) {
            $this->assertStringNotContainsString('SECRET-DETAIL', json_encode($n->data));
        }

        $this->actingAs($this->admin)->get(route('admin.aduan.show', $r))
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }
}
