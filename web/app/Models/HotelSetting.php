<?php

namespace App\Models;

use Database\Factories\HotelSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $name
 * @property string|null $address
 * @property string|null $photo_areas Comma-separated areas the app suggests for photos
 */
#[Fillable(['name', 'address', 'photo_areas'])]
class HotelSetting extends Model
{
    /** @use HasFactory<HotelSettingFactory> */
    use HasFactory;

    /**
     * The single settings row, created on first access.
     */
    public static function current(): self
    {
        return self::query()->first() ?? self::query()->create([]);
    }

    /**
     * The name shown to staff: the saved one, or a neutral name until there is one. Never the app's own name.
     */
    public static function displayName(): string
    {
        return self::query()->value('name') ?: config('hms.hotel_name');
    }
}
