<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Floor;
use App\Models\HotelSetting;
use App\Models\Room;
use App\Support\LocalUse;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Synthetic demo data for local use only: 3 floors x 8 rooms, 3 categories. Existing records are left unchanged.
 */
class HmsDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! LocalUse::isActive()) {
            throw new RuntimeException(
                'No demo data was created. It is only for local use: APP_ENV must be local and APP_URL a local address.',
            );
        }

        $setting = HotelSetting::current();

        // A hotel with either detail saved is in use, so it gets neither demo value.
        if (blank($setting->name) && blank($setting->address)) {
            $setting->update(['name' => 'Demo Hotel', 'address' => '1 Demo Street']);
        }

        $categories = collect([
            ['name' => 'Standard', 'bed_type' => 'Double', 'max_guests' => 2],
            ['name' => 'Deluxe', 'bed_type' => 'King', 'max_guests' => 3],
            ['name' => 'Suite', 'bed_type' => 'King', 'max_guests' => 4],
        ])->map(fn (array $attributes) => Category::query()->firstOrCreate(['name' => $attributes['name']], $attributes))->values();

        foreach (['Ground floor', '2nd floor', '3rd floor'] as $index => $name) {
            $floor = Floor::query()->firstOrCreate(['name' => $name], ['sort_order' => $index + 1]);

            for ($i = 1; $i <= 8; $i++) {
                $number = (string) ($index * 100 + 100 + $i);

                Room::query()->firstOrCreate(['number' => $number], [
                    'floor_id' => $floor->id,
                    'category_id' => $categories[($i - 1) % 3]->id,
                ]);
            }
        }
    }
}
