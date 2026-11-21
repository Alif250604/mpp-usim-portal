<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\VolunteerProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 20 Nov 2026: light/dark choice in Settings, and the MPP's participant list download. */
class AppearanceAndVolunteerListTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_role_can_choose_light_or_dark(): void
    {
        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)->get(route('account.settings'))->assertOk()
                ->assertSee('Appearance')->assertSee('data-mpp-theme="light"', false)
                ->assertSee('id="theme-light" value="light" checked', false)->assertDontSee('Same as my device');

            $this->put(route('account.appearance.update'), ['theme' => 'dark'])
                ->assertRedirect(route('account.settings'))->assertSessionHas('success');
            $this->assertSame('dark', $user->fresh()->theme_preference);
            $this->get(route('account.settings'))->assertSee('data-mpp-theme="dark"', false)
                ->assertSee('id="theme-dark" value="dark" checked', false);

            $this->put(route('account.appearance.update'), ['theme' => 'light']);
            $this->assertSame('light', $user->fresh()->theme_preference);

            // "Same as my device" is no longer offered (21 Nov 2026).
            $this->put(route('account.appearance.update'), ['theme' => 'device'])->assertSessionHasErrors('theme');
            $this->put(route('account.appearance.update'), ['theme' => 'purple'])->assertSessionHasErrors('theme');
            $this->assertSame('light', $user->fresh()->theme_preference);
        }
    }

    public function test_mpp_downloads_the_participant_list_safely(): void
    {
        $admin = User::factory()->admin()->create();
        $program = VolunteerProgram::factory()->create(['created_by' => $admin->user_id, 'title' => 'Gotong-Royong Kolej', 'slots' => 5]);
        $alia = User::factory()->create(['first_name' => 'Alia', 'last_name' => 'Rahman', 'faculty' => 'FST', 'phone_no' => '0123456789']);
        $sneaky = User::factory()->create(['first_name' => '=HYPERLINK("http://x")', 'last_name' => '']);
        $this->actingAs($alia)->post(route('volunteer.register', $program))->assertSessionHas('success');
        $this->actingAs($sneaky)->post(route('volunteer.register', $program))->assertSessionHas('success');

        // Students cannot download it.
        $this->actingAs($alia)->get(route('admin.volunteer.download', $program))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.volunteer.show', $program))->assertSee('Download list');
        $response = $this->get(route('admin.volunteer.download', $program))->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('volunteers-gotong-royong-kolej-', $response->headers->get('Content-Disposition'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_map('str_getcsv', array_filter(explode("\n", substr($csv, 3))));
        $this->assertSame(['No.', 'Name', 'Matric number', 'Faculty', 'Phone number', 'Email', 'Registered at', 'Status'], $lines[0]);
        $this->assertSame(['1', 'Alia Rahman', $alia->matric_no, 'Faculty of Science and Technology (FST)', '012-345 6789', $alia->email], array_slice($lines[1], 0, 6));
        $this->assertSame("'=HYPERLINK(\"http://x\")", $lines[2][1], 'formula text is neutralised');

        $this->assertSame(1, AuditLog::where('action_performed', 'volunteer_list_downloaded')->count());
    }
}
