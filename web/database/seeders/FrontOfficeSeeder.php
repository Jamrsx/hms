<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use App\Support\LocalUse;
use Illuminate\Database\Seeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Random\Engine\Secure;
use Random\Randomizer;
use RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * One active Front Office account, from HMS_FO_EMAIL and HMS_FO_PASSWORD. Without them, local use gets an
 * account with a random password, shown once in the console, and anywhere else is refused. An email that is
 * already taken is left alone.
 */
class FrontOfficeSeeder extends Seeder
{
    public const DEVELOPMENT_EMAIL = 'frontoffice@hms.test';

    public function run(): void
    {
        // Stack traces can include the start of the password, for example when the leaked-password check is offline.
        $ignoreArguments = ini_set('zend.exception_ignore_args', '1');

        try {
            $this->createAccount();
        } finally {
            if ($ignoreArguments !== false) {
                ini_set('zend.exception_ignore_args', $ignoreArguments);
            }
        }
    }

    private function createAccount(): void
    {
        $details = $this->configuredDetails();
        $email = $details['email'] ?? self::DEVELOPMENT_EMAIL;

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $this->sayAlreadyExists($email);

            return;
        }

        if ($details === null && ! $this->hasConsole()) {
            throw new RuntimeException(
                'No Front Office account was created: there is no console to show its password on. Run '
                .'`php artisan db:seed --class=FrontOfficeSeeder` without --quiet, or set HMS_FO_EMAIL and HMS_FO_PASSWORD.',
            );
        }

        $password = $details['password'] ?? $this->generatePassword();

        try {
            (new User)->forceFill([
                'name' => $details['name'] ?? $this->name(),
                'email' => $email,
                'password' => $password,
                'role' => Role::FrontOffice,
                'is_active' => true,
                'must_change_password' => ! LocalUse::isActive(),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            // Another run created it after the check above.
            $this->sayAlreadyExists($email);

            return;
        } catch (Throwable) {
            // Not passed on, not even as the previous exception: its message includes the password's hash.
            throw new RuntimeException(
                'The Front Office account could not be saved. Check the database connection and that every '
                .'migration has run. Details are left out because they include the password hash.',
            );
        }

        $this->say("Front Office account created for {$email}.");

        if ($details === null) {
            $this->say("Email: {$email}");
            $this->say("Password: {$password}");
            $this->say('Save this password now. It is not shown again.');
        }
    }

    /**
     * The details set in the environment, or null when neither the email nor the password is set.
     *
     * @return array{name: string, email: string, password: string}|null
     */
    private function configuredDetails(): ?array
    {
        $email = Str::lower(Str::trim((string) config('hms.front_office.email')));
        $password = (string) config('hms.front_office.password');
        $hasPassword = Str::trim($password) !== '';

        if ($email === '' && ! $hasPassword) {
            if (! LocalUse::isActive()) {
                throw new RuntimeException(
                    'No Front Office account was created. Set HMS_FO_EMAIL and HMS_FO_PASSWORD first: an account '
                    .'without them is only created when APP_ENV is local and APP_URL is a local address.',
                );
            }

            return null;
        }

        if ($email === '' || ! $hasPassword) {
            throw new RuntimeException(
                'No Front Office account was created. Set both HMS_FO_EMAIL and HMS_FO_PASSWORD, or neither.',
            );
        }

        $details = ['name' => $this->name(), 'email' => $email, 'password' => $password];

        $validator = Validator::make($details, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', Password::defaults()],
        ]);

        if ($validator->fails()) {
            throw new RuntimeException(
                'No Front Office account was created. Check HMS_FO_NAME, HMS_FO_EMAIL and HMS_FO_PASSWORD. '
                .implode(' ', $validator->errors()->all()),
            );
        }

        return $details;
    }

    private function name(): string
    {
        return Str::trim((string) config('hms.front_office.name')) ?: 'Front Office';
    }

    /**
     * 20 random characters with at least one of each kind the strictest password rules ask for. Look-alike
     * characters are left out, because someone has to type this.
     */
    private function generatePassword(): string
    {
        $randomizer = new Randomizer(new Secure);
        $kinds = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!#$%&*+-=?@_'];
        $password = $randomizer->getBytesFromString(implode('', $kinds), 20 - count($kinds));

        foreach ($kinds as $kind) {
            $password .= $randomizer->getBytesFromString($kind, 1);
        }

        return $randomizer->shuffleBytes($password);
    }

    /**
     * Whether messages reach someone: not when run from code without a command, or with --quiet or --silent.
     */
    private function hasConsole(): bool
    {
        return isset($this->command)
            && $this->command->getOutput()->getVerbosity() >= OutputInterface::VERBOSITY_NORMAL;
    }

    private function sayAlreadyExists(string $email): void
    {
        $this->say("An account for {$email} already exists. Nothing was changed.");
    }

    private function say(string $message): void
    {
        if (isset($this->command)) {
            $this->command->info(OutputFormatter::escape($message));
        }
    }
}
