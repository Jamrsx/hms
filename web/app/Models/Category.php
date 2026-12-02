<?php

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string|null $bed_type
 * @property int|null $max_guests
 * @property string|null $description
 * @property string|null $photo_areas Comma-separated photo areas; empty means the hotel's list
 */
#[Fillable(['name', 'bed_type', 'max_guests', 'description', 'photo_areas'])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /**
     * The category with this name in any letter case, created when there is none. Names are not unique, so a
     * room's `$current` category wins when its name matches.
     */
    public static function findOrCreateByName(string $name, ?self $current = null): self
    {
        if ($current !== null && mb_strtolower($current->name) === mb_strtolower($name)) {
            return $current;
        }

        return self::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()
            ?? self::create(['name' => $name]);
    }

    /**
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }
}
