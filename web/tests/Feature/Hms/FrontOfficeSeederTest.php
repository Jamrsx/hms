<?php

namespace Tests\Feature\Hms;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\FrontOfficeSeeder;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class FrontOfficeSeederTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG_PASSWORD = 'Lobby-Lantern-47!';

    private string $output = '';

    protected function setUp(): void
    {
        parent::setUp();

        // Production password rules ask an outside service about leaked passwords.
        Http::preventStrayRequests();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);

        $this->runningAs('local', 'http://127.0.0.1:8000');
        $this->details();
    }

    private function runningAs(string $environment, ?string $url): void
    {
        $this->app['env'] = $environment;
        config(['app.url' => $url]);
    }

    private function details(?string $email = null, ?string $password = null, ?string $name = null): void
    {
        config(['hms.front_office' => ['name' => $name, 'email' => $email, 'password' => $password]]);
    }

    private function seedFrontOffice(): void
    {
        Artisan::call('db:seed', ['--class' => FrontOfficeSeeder::class, '--force' => true]);

        $this->output .= Artisan::output();
    }

    private function seedWithoutConsole(): void
    {
        (new FrontOfficeSeeder)->setContainer($this->app)->__invoke();
    }

    private function failureOf(callable $seed): ?Throwable
    {
        try {
            $seed();
        } catch (Throwable $exception) {
            return $exception;
        }

        return null;
    }

    private function assertRefused(string $message): void
    {
        $failure = $this->failureOf(fn () => $this->seedFrontOffice());

        $this->assertInstanceOf(RuntimeException::class, $failure);
        $this->assertStringContainsString($message, $failure->getMessage());

        $password = (string) config('hms.front_office.password');

        if (filled($password)) {
            $this->assertStringNotContainsString($password, $failure.$this->output.Artisan::output());
        }

        $this->assertDatabaseCount('users', 0);
    }

    private function shownPassword(): string
    {
        $this->assertSame(1, preg_match_all('/^\s*Password: (\S+)\s*$/m', $this->output, $matches));

        return $matches[1][0];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function localUrls(): array
    {
        return [
            'localhost' => ['http://localhost:8000'],
            'IPv4 loopback' => ['http://127.0.0.1:8000'],
            'IPv6 loopback' => ['http://[::1]:8000'],
            '.localhost' => ['http://hms.localhost'],
            '.test' => ['http://HMS.test'],
        ];
    }

    #[DataProvider('localUrls')]
    public function test_local_use_gets_an_account_with_a_password_that_logs_in(string $url): void
    {
        $this->runningAs('local', $url);

        $this->seedFrontOffice();

        $user = User::query()->sole();
        $password = $this->shownPassword();
        $this->assertSame(FrontOfficeSeeder::DEVELOPMENT_EMAIL, $user->email);
        $this->assertStringContainsString("Email: {$user->email}", $this->output);
        $this->assertSame(Role::FrontOffice, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertFalse($user->must_change_password);
        $this->assertNotContains($password, $user->getAttributes());

        // Requests skip the CSRF check only in the testing environment.
        $this->app['env'] = 'testing';
        $this->post(route('login.store'), ['email' => $user->email, 'password' => $password])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_generated_password_is_strong_and_different_every_time(): void
    {
        $passwords = [];

        for ($i = 0; $i < 5; $i++) {
            $this->output = '';
            $this->seedFrontOffice();
            $passwords[] = $this->shownPassword();
            User::query()->delete();
        }

        $this->assertCount(5, array_unique($passwords));

        $this->app['env'] = 'production';

        foreach ($passwords as $password) {
            $this->assertGreaterThanOrEqual(16, strlen($password));
            $this->assertTrue(Validator::make(['password' => $password], ['password' => Password::defaults()])->passes());
        }
    }

    public function test_running_it_again_changes_nothing_and_shows_no_password(): void
    {
        $this->seedFrontOffice();
        $password = $this->shownPassword();
        $before = User::query()->sole()->getAttributes();
        $this->output = '';

        $this->seedFrontOffice();

        $this->assertSame($before, User::query()->sole()->getAttributes());
        $this->assertStringContainsString('already exists', $this->output);
        $this->assertStringNotContainsString('Password', $this->output);
        $this->assertStringNotContainsString($password, $this->output);
    }

    public function test_generated_password_needs_a_console_to_show_it_on(): void
    {
        $withoutConsole = $this->failureOf(fn () => $this->seedWithoutConsole());
        $quiet = $this->failureOf(fn () => Artisan::call('db:seed', [
            '--class' => FrontOfficeSeeder::class, '--force' => true, '--quiet' => true,
        ]));

        foreach ([$withoutConsole, $quiet] as $failure) {
            $this->assertInstanceOf(RuntimeException::class, $failure);
            $this->assertStringContainsString('console', $failure->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_own_details_do_not_need_a_console(): void
    {
        $this->details('maria@example.com', self::STRONG_PASSWORD);

        $this->seedWithoutConsole();

        $this->assertTrue(Hash::check(self::STRONG_PASSWORD, User::query()->sole()->password));
    }

    public function test_seeder_has_no_fixed_password(): void
    {
        $seeder = new ReflectionClass(FrontOfficeSeeder::class);
        $source = file_get_contents((string) $seeder->getFileName());

        $this->assertSame(['DEVELOPMENT_EMAIL'], array_keys(array_filter($seeder->getConstants(), fn ($value) => is_string($value) && str_contains($value, '@'))));
        $this->assertSame([], array_filter(array_keys($seeder->getConstants()), fn (string $name) => str_contains($name, 'PASSWORD')));
        $this->assertDoesNotMatchRegularExpression('/password\'?\s*=>?\s*[\'"](?!string)[^\'"]+[\'"]\s*[,;\]]/i', (string) $source);
    }

    public function test_existing_account_is_left_alone_whatever_its_letter_case_role_or_state(): void
    {
        $user = User::factory()->supervisor()->inactive()->create(['email' => 'Maria@Example.com']);
        $before = $user->fresh()->getAttributes();
        $this->details('mARIA@example.COM', self::STRONG_PASSWORD, 'Someone Else');

        $this->seedFrontOffice();

        $this->assertSame($before, User::query()->sole()->getAttributes());
        $this->assertStringContainsString('already exists', $this->output);
        $this->assertStringNotContainsString(self::STRONG_PASSWORD, $this->output);
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function notLocalUse(): array
    {
        return [
            'production' => ['production', 'https://hotel.example.com'],
            'production on localhost' => ['production', 'http://localhost'],
            'staging on a .test host' => ['staging', 'http://hms.test'],
            'live server left on local' => ['local', 'https://hotel.example.com'],
            'lookalike host' => ['local', 'https://localhost.example.com'],
            'host ending in test without a dot' => ['local', 'https://hoteltest'],
            'local name only as user info' => ['local', 'https://localhost@hotel.example.com'],
            'no usable host' => ['local', 'not a url'],
            'backslash before .test' => ['local', 'https://evil.com\\.test'],
            'backslash before userinfo' => ['local', 'https://evil.com\\@localhost'],
            'empty first label' => ['local', 'http://.test'],
            'empty middle label' => ['local', 'http://hms..test'],
            'label starting with a hyphen' => ['local', 'http://-hms.test'],
            'no scheme' => ['local', '//localhost'],
            'host and port only' => ['local', 'localhost:8000'],
            'other scheme' => ['local', 'ftp://localhost'],
            'trailing dot' => ['local', 'http://localhost.'],
            'trailing dot after .test' => ['local', 'http://hms.test.'],
            'loopback as a prefix' => ['local', 'http://127.0.0.1.example.com'],
            'userinfo on a local host' => ['local', 'http://someone@localhost'],
            'space in the host' => ['local', 'http://evil.com .test'],
            'line break at the end' => ['local', "http://localhost\n"],
            'port out of range' => ['local', 'http://localhost:99999'],
            'empty' => ['local', ''],
            'null' => ['local', null],
        ];
    }

    #[DataProvider('notLocalUse')]
    public function test_development_account_is_refused_outside_local_use(string $environment, ?string $url): void
    {
        $this->runningAs($environment, $url);

        $this->assertRefused('HMS_FO_EMAIL and HMS_FO_PASSWORD');
    }

    #[DataProvider('notLocalUse')]
    public function test_own_details_outside_local_use_must_change_the_password(string $environment, ?string $url): void
    {
        $this->runningAs($environment, $url);
        $this->details(' Maria@Example.com ', self::STRONG_PASSWORD, 'Maria Santos');

        $this->seedFrontOffice();

        $user = User::query()->sole();
        $this->assertSame('Maria Santos', $user->name);
        $this->assertSame('maria@example.com', $user->email);
        $this->assertTrue(Hash::check(self::STRONG_PASSWORD, $user->password));
        $this->assertSame(Role::FrontOffice, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue($user->must_change_password);
        $this->assertStringNotContainsString(self::STRONG_PASSWORD, $this->output);
    }

    public function test_own_details_in_local_use_do_not_force_a_password_change(): void
    {
        $this->details('maria@example.com', self::STRONG_PASSWORD);

        $this->seedFrontOffice();

        $user = User::query()->sole();
        $this->assertSame('maria@example.com', $user->email);
        $this->assertSame('Front Office', $user->name);
        $this->assertFalse($user->must_change_password);
    }

    public function test_weak_password_is_refused(): void
    {
        $this->details('maria@example.com', 'Qx7#z');
        $this->assertRefused('password');

        $this->runningAs('production', 'https://hotel.example.com');
        $this->details('maria@example.com', 'quitelongbutplain');
        $this->assertRefused('password');
    }

    public function test_invalid_email_is_refused(): void
    {
        $this->details('not-an-email', self::STRONG_PASSWORD);

        $this->assertRefused('email');
    }

    public function test_only_one_value_set_is_refused_even_in_local_use(): void
    {
        $this->details(email: 'maria@example.com');
        $this->assertRefused('both');

        $this->details(password: self::STRONG_PASSWORD);
        $this->assertRefused('both');

        $this->details(email: '', password: self::STRONG_PASSWORD);
        $this->assertRefused('both');
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function blankPasswords(): array
    {
        $cases = [];

        foreach (['local' => 'https://hotel.example.com', 'staging' => 'https://staging.example.com', 'production' => 'https://hotel.example.com'] as $environment => $url) {
            foreach (['one space' => ' ', 'three spaces' => '   ', 'tabs' => "\t\t", 'twenty spaces and tabs' => str_repeat(" \t", 10)] as $name => $password) {
                $cases["{$name} in {$environment}"] = [$environment, $url, $password];
            }
        }

        return $cases + ['one space in local use' => ['local', 'http://localhost', ' ']];
    }

    #[DataProvider('blankPasswords')]
    public function test_blank_password_counts_as_not_set(string $environment, string $url, string $password): void
    {
        $this->runningAs($environment, $url);
        $this->details('maria@example.com', $password);

        $failure = $this->failureOf(fn () => $this->seedFrontOffice());

        $this->assertInstanceOf(RuntimeException::class, $failure);
        $this->assertStringContainsString('both', $failure->getMessage());
        $this->assertDatabaseCount('users', 0);
    }

    public function test_spaces_around_a_real_password_are_kept(): void
    {
        $password = '  '.self::STRONG_PASSWORD.' ';
        $this->details('maria@example.com', $password);

        $this->seedFrontOffice();

        $this->assertTrue(Hash::check($password, User::query()->sole()->password));
        $this->assertStringNotContainsString(self::STRONG_PASSWORD, $this->output);
    }

    public function test_account_created_by_an_overlapping_run_is_reported_as_existing(): void
    {
        $attempt = [];
        User::creating(function (User $user) use (&$attempt): void {
            $attempt = $user->getAttributes();
            DB::table('users')->insert(['name' => 'Other run', 'email' => $user->email, 'password' => 'theirs']);
        });

        $this->seedFrontOffice();

        $this->assertSame('Other run', User::query()->sole()->name);
        $this->assertStringContainsString('already exists', $this->output);
        $this->assertStringNotContainsString('Password', $this->output);
        $this->assertStringNotContainsString($attempt['password'], $this->output);
    }

    public function test_other_database_errors_do_not_reveal_the_password_or_its_hash(): void
    {
        DB::statement("CREATE TRIGGER refuse_users BEFORE INSERT ON users BEGIN SELECT RAISE(ABORT, 'refused'); END");
        $logged = [];
        Log::listen(function (MessageLogged $message) use (&$logged): void {
            $logged[] = $message->message.print_r(array_map('strval', $message->context), true);
        });
        $hash = '';
        User::creating(function (User $user) use (&$hash): void {
            $hash = $user->getAttributes()['password'];
        });

        foreach ([null, self::STRONG_PASSWORD] as $password) {
            $this->details($password === null ? null : 'maria@example.com', $password);

            $failure = $this->failureOf(fn () => $this->seedFrontOffice());

            $this->assertInstanceOf(RuntimeException::class, $failure);
            $this->assertNotInstanceOf(QueryException::class, $failure);
            $this->assertNull($failure->getPrevious());
            report($failure);

            $seen = $failure.$this->output.Artisan::output().implode('', $logged);
            $this->assertNotSame('', $hash);
            $this->assertNotSame([], $logged);
            $this->assertStringNotContainsString($hash, $seen);
            $this->assertStringNotContainsString('insert into', $seen);
            $this->assertStringNotContainsString('Password: ', $seen);
            $this->assertStringNotContainsString(self::STRONG_PASSWORD, $seen);
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_failed_leaked_password_check_does_not_log_the_password(): void
    {
        $setting = ini_set('zend.exception_ignore_args', '0');
        $this->runningAs('production', 'https://hotel.example.com');
        $this->details('maria@example.com', 'Tiny-Lamp-47!');
        Http::swap(new HttpFactory);
        Http::fake(fn () => throw new ConnectionException('offline'));
        $reported = [];
        $this->app->make(ExceptionHandler::class)->reportable(function (Throwable $exception) use (&$reported): bool {
            $reported[] = (string) $exception;

            return false;
        });

        try {
            $this->seedFrontOffice();

            $this->assertSame('0', ini_get('zend.exception_ignore_args'));
        } finally {
            ini_set('zend.exception_ignore_args', (string) $setting);
        }

        $this->assertNotSame([], $reported);
        $this->assertStringNotContainsString('Tiny-Lamp-47!', implode('', $reported).$this->output);
    }
}
