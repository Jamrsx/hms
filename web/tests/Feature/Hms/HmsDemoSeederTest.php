<?php

namespace Tests\Feature\Hms;

use App\Models\Category;
use App\Models\Floor;
use App\Models\HotelSetting;
use App\Models\Room;
use Database\Seeders\HmsDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class HmsDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->runningAs('local', 'http://127.0.0.1:8000');
    }

    private function runningAs(string $environment, string $url): void
    {
        $this->app['env'] = $environment;
        config(['app.url' => $url]);
    }

    private function seedDemo(): void
    {
        (new HmsDemoSeeder)->setContainer($this->app)->__invoke();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function notLocalUse(): array
    {
        return [
            'production' => ['production', 'http://localhost'],
            'staging' => ['staging', 'http://hms.test'],
            'testing' => ['testing', 'http://localhost'],
            'local with a public address' => ['local', 'https://hotel.example.com'],
        ];
    }

    #[DataProvider('notLocalUse')]
    public function test_it_refuses_to_run_outside_local_use(string $environment, string $url): void
    {
        $this->runningAs($environment, $url);
        $refused = false;

        try {
            $this->seedDemo();
        } catch (RuntimeException) {
            $refused = true;
        }

        $this->assertTrue($refused);

        foreach (['hotel_settings', 'floors', 'categories', 'rooms'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_a_new_hotel_gets_the_demo_name_and_address(): void
    {
        $this->seedDemo();

        $this->assertSame('Demo Hotel', HotelSetting::current()->name);
        $this->assertSame('1 Demo Street', HotelSetting::current()->address);
    }

    public function test_a_saved_name_or_address_is_never_overwritten(): void
    {
        $saved = [
            ['name' => 'Seaview', 'address' => '1 Beach Rd'],
            ['name' => 'Seaview', 'address' => null],
            ['name' => null, 'address' => '1 Beach Rd'],
        ];

        foreach ($saved as $details) {
            HotelSetting::current()->update($details);

            $this->seedDemo();

            foreach (array_filter($details) as $field => $value) {
                $this->assertSame($value, HotelSetting::current()->{$field});
            }
        }
    }

    public function test_running_it_again_leaves_existing_records_unchanged(): void
    {
        $this->seedDemo();
        Floor::query()->where('name', '2nd floor')->sole()->update(['sort_order' => 9]);
        Category::query()->where('name', 'Suite')->sole()->update(['max_guests' => 6]);
        Room::query()->where('number', '101')->sole()->update([
            'floor_id' => Floor::query()->where('name', '3rd floor')->sole()->id,
            'category_id' => Category::query()->where('name', 'Suite')->sole()->id,
        ]);
        $records = fn (): array => [
            Floor::query()->toBase()->orderBy('id')->get()->toArray(),
            Category::query()->toBase()->orderBy('id')->get()->toArray(),
            Room::query()->toBase()->orderBy('id')->get()->toArray(),
        ];
        $before = $records();
        $this->travel(1)->hours();

        $this->seedDemo();

        $this->assertEquals($before, $records());
    }
}
