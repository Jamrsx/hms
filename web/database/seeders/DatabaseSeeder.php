<?php

namespace Database\Seeders;

use App\Support\LocalUse;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the Front Office account and demo rooms, for local use only.
     */
    public function run(): void
    {
        if (LocalUse::isActive()) {
            $this->call([FrontOfficeSeeder::class, HmsDemoSeeder::class]);
        }
    }
}
