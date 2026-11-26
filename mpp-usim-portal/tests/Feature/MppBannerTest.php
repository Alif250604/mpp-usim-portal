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

    /** Decision 36: the banner sits beside the heading (after it in the page), before the first panel. */
    public function test_each_role_sees_the_banner_beside_the_title_before_the_first_panel(): void
    {
        $pages = [
            // Decision 35: the student home greets by name.
            'student.home' => [User::factory()->create(['first_name' => 'Siti', 'last_name' => 'Aminah']), 'Selamat datang, Siti Aminah</h1>', 'id="todo-title"'],
            'admin.dashboard' => [User::factory()->admin()->create(), 'MPP Administrator dashboard</h1>', 'id="queue-title"'],
            'owner.dashboard' => [User::factory()->owner()->create(), 'System Owner dashboard</h1>', 'Account overview'],
        ];

        foreach ($pages as $route => [$user, $title, $firstPanel]) {
            $this->actingAs($user)->get(route($route))->assertOk()
                ->assertSee(self::FILE, false)
                ->assertSee(self::ALT)
                ->assertSeeInOrder([$title, 'class="mpp-banner"', $firstPanel], false);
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
