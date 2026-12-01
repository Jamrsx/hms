<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('hms:install {--name=} {--email=} {--password=}')]
#[Description('Create the first Front Office account')]
class HmsInstall extends Command
{
    public function handle(): int
    {
        if (User::where('role', Role::FrontOffice)->exists()) {
            $this->error('A Front Office account already exists.');

            return self::FAILURE;
        }

        $data = [
            'name' => $this->option('name') ?: text('Name', required: true),
            'email' => strtolower($this->option('email') ?: text('Email', required: true)),
            'password' => $this->option('password') ?: password('Password', required: true),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = new User;
        $user->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => Role::FrontOffice,
            'must_change_password' => false,
            'is_active' => true,
        ])->save();

        $this->info("Front Office account created for {$user->email}.");

        return self::SUCCESS;
    }
}
