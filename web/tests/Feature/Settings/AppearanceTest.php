<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_old_appearance_page_redirects_to_profile(): void
    {
        $this->actingAs(User::factory()->frontOffice()->create())
            ->get('/settings/appearance')
            ->assertRedirect('/settings/profile');
    }

    public function test_the_old_appearance_page_still_requires_a_login(): void
    {
        $this->get('/settings/appearance')->assertRedirect(route('login'));
    }

    public function test_a_saved_dark_choice_still_gives_a_light_page(): void
    {
        // A running Vite dev server would render the page itself; this covers the plain first load.
        config(['inertia.ssr.enabled' => false]);

        $html = $this->withUnencryptedCookie('appearance', 'dark')
            ->get(route('login'))
            ->assertOk()
            ->assertDontSee('prefers-color-scheme', false)
            ->getContent();

        $this->assertMatchesRegularExpression('/<html lang="en"\s*>/', $html);
    }
}
