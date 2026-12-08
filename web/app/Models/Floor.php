<?php

namespace App\Models;

use Database\Factories\FloorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property int $sort_order
 * @property int|null $housekeeper_id The housekeeper who looks after this floor's rooms
 */
#[Fillable(['name', 'sort_order', 'housekeeper_id'])]
class Floor extends Model
{
    /** @use HasFactory<FloorFactory> */
    use HasFactory;

    /**
     * The floor with this name in any letter case, created when there is none. A new floor is ordered by the
     * first number in its name ("2nd floor" is 2), or 0 without one; Setup can change it. Names are not unique,
     * so a room's `$current` floor wins when its name matches.
     */
    public static function findOrCreateByName(string $name, ?self $current = null): self
    {
        if ($current !== null && mb_strtolower($current->name) === mb_strtolower($name)) {
            return $current;
        }

        $floor = self::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($floor !== null) {
            return $floor;
        }

        preg_match('/\d+/', $name, $matches);

        return self::create(['name' => $name, 'sort_order' => min((int) ($matches[0] ?? 0), 1000)]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function housekeeper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'housekeeper_id');
    }

    /**
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }
}
