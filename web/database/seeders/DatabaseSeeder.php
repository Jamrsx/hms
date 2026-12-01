<?php

namespace Database\Seeders;

use App\Support\LocalUse;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database. Only APP_ENV=local seeds anything. FrontOfficeSeeder then creates the
     * account, or stops with an error when the address is not local and no details are set. Demo rooms also
     * need a local address (see LocalUse). Elsewhere, create the first account with
     * `db:seed --class=FrontOfficeSeeder` or hms:install.
     */
    public function run(): void
    {
        if (app()->environment('local')) {
            $this->call(FrontOfficeSeeder::class);
        }

        if (LocalUse::isActive()) {
            $this->call(HmsDemoSeeder::class);
        }
    }
}
