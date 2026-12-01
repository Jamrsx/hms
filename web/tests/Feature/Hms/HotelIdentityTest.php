<?php

namespace Tests\Feature\Hms;

use App\Models\HotelSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HotelIdentityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A running Vite dev server would render the page itself; these tests cover the plain first load.
        config(['app.name' => 'Laravel', 'inertia.ssr.enabled' => false]);
    }

    private function assertNeutralIdentity(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('<title>Hotel Management</title>', false)
            ->assertDontSee('Laravel')
            ->assertInertia(fn (Assert $page) => $page->where('hotel.name', 'Hotel Management'));
    }

    public function test_unnamed_hotel_uses_the_neutral_name_instead_of_the_app_name(): void
    {
        $this->assertNeutralIdentity();

        // A saved settings row without a name must not bring the app name back.
        $this->assertNotSame('Laravel', HotelSetting::current()->name);
        $this->assertNeutralIdentity();
    }

    public function test_first_load_title_is_the_hotel_name_and_follows_the_setting(): void
    {
        HotelSetting::current()->update(['name' => 'Sun & <Sea>']);

        $this->get(route('login'))
            ->assertSee('<title>Sun &amp; &lt;Sea&gt;</title>', false)
            ->assertInertia(fn (Assert $page) => $page->where('hotel.name', 'Sun & <Sea>'));

        HotelSetting::current()->update(['name' => 'Harbor House']);

        $this->get(route('login'))->assertSee('<title>Harbor House</title>', false);
    }
}
