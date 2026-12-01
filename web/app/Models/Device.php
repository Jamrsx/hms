<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * A hotel phone or tablet that may use the mobile app. Only hashes of its setup code and token are stored.
 *
 * @property int $id
 * @property string $name
 * @property string|null $setup_code_hash
 * @property Carbon|null $setup_code_expires_at
 * @property string|null $token_hash
 * @property Carbon|null $activated_at
 * @property Carbon|null $blocked_at
 * @property Carbon|null $last_seen_at
 * @property int $created_by
 */
class Device extends Model
{
    public const CODE_MINUTES = 15;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'setup_code_expires_at' => 'datetime',
            'activated_at' => 'datetime',
            'blocked_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * Make a new one-time setup code. The device keeps working as it is until the code is used.
     */
    public function issueSetupCode(): string
    {
        $code = str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT);

        $this->forceFill([
            'setup_code_hash' => self::hashSecret($code),
            'setup_code_expires_at' => now()->addMinutes(self::CODE_MINUTES),
        ])->save();

        return $code;
    }

    /**
     * Use a setup code. Returns the device and its new token, or null when the code is wrong, used or expired.
     *
     * @return array{0: self, 1: string}|null
     */
    public static function activate(string $code): ?array
    {
        return DB::transaction(function () use ($code) {
            $device = self::query()
                ->where('setup_code_hash', self::hashSecret($code))
                ->where('setup_code_expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($device === null) {
                return null;
            }

            $token = Str::random(64);
            $device->signOutEveryone();
            $device->forceFill([
                'setup_code_hash' => null,
                'setup_code_expires_at' => null,
                'token_hash' => self::hashSecret($token),
                'activated_at' => now(),
                'blocked_at' => null,
                'last_seen_at' => now(),
            ])->save();

            return [$device, $token];
        });
    }

    public static function findByToken(string $token): ?self
    {
        if ($token === '') {
            return null;
        }

        return self::query()
            ->where('token_hash', self::hashSecret($token))
            ->whereNull('blocked_at')
            ->first();
    }

    public function block(): void
    {
        DB::transaction(function () {
            $this->signOutEveryone();
            $this->forceFill([
                'blocked_at' => now(),
                'token_hash' => null,
                'setup_code_hash' => null,
                'setup_code_expires_at' => null,
            ])->save();
        });
    }

    /**
     * The name given to every login token made on this device.
     */
    public function tokenName(): string
    {
        return "device:{$this->id}";
    }

    public function signOutEveryone(): void
    {
        PersonalAccessToken::query()->where('name', $this->tokenName())->delete();
    }

    private static function hashSecret(string $secret): string
    {
        return hash_hmac('sha256', $secret, (string) config('app.key'));
    }
}
