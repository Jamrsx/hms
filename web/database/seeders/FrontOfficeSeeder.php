<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The Front Office account. Running it again resets the account to these details.
 */
class FrontOfficeSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->firstOrNew(['email' => 'frontoffice@hms.test'])->forceFill([
            'name' => 'Front Office',
            'password' => 'Password',
            'role' => Role::FrontOffice,
            'is_active' => true,
            'deactivated_at' => null,
            'must_change_password' => false,
        ])->save();
    }
}
