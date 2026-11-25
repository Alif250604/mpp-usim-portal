<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Decision 33 (26 Nov 2026): the MPP banner on each role's main page only. */
class MppBannerTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = 'images/mpp-banner-2025-2026-wide.webp';

    private const ALT = 'Majlis Perwakilan Pelajar, Universiti Sains Islam Malaysia, Sesi 2025/2026: the MPP committee';

    public function test_the_banner_file_is_published(): void
    {
        $this->assertFileExists(public_path(self::FILE));
    }

    public function test_each_role_sees_the_banner_on_its_main_page_above_the_title(): void
    {
        $pages = [
            // Decision 35: the student home greets by name.
            'student.home' => [User::factory()->create(['first_name' => 'Siti', 'last_name' => 'Aminah']), 'Selamat datang, Siti Aminah</h1>'],
            'admin.dashboard' => [User::factory()->admin()->create(), 'MPP Administrator dashboard</h1>'],
            'owner.dashboard' => [User::factory()->owner()->create(), 'System Owner dashboard</h1>'],
        ];

        foreach ($pages as $route => [$user, $title]) {
            $this->actingAs($user)->get(route($route))->assertOk()
                ->assertSee(self::FILE, false)
                ->assertSee(self::ALT)
                ->assertSeeInOrder(['class="mpp-banner"', $title], false);
        }
    }

    public function test_other_pages_do_not_show_the_banner(): void
    {
        $pages = [
            'proposals.index' => User::factory()->create(),
            'admin.proposals.index' => User::factory()->admin()->create(),
            'owner.users.index' => User::factory()->owner()->create(),
        ];

        foreach ($pages as $route => $user) {
            $this->actingAs($user)->get(route($route))->assertOk()->assertDontSee('mpp-banner', false);
        }
    }

    public function test_signed_out_pages_do_not_show_the_banner(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('mpp-banner', false);
        $this->get(route('register'))->assertOk()->assertDontSee('mpp-banner', false);
    }
}
