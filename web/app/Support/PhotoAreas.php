<?php

namespace App\Support;

use App\Models\HotelSetting;
use App\Models\Room;

/**
 * The room areas the mobile app suggests for before and after photos, such as "Bed" or "Balcony".
 *
 * Front Office types them as a comma-separated list: one list for the hotel, and optionally one per room
 * category (a category's own list wins when it has one).
 */
class PhotoAreas
{
    public const DEFAULT = ['CR / Bathroom', 'Bed', 'Living area', 'TV area', 'Balcony'];

    /** Longest area name, in characters. */
    public const MAX_LENGTH = 40;

    /**
     * @return list<string>
     */
    public static function parse(?string $text): array
    {
        $areas = [];

        foreach (explode(',', (string) $text) as $area) {
            $area = mb_substr(trim(preg_replace('/\s+/', ' ', $area)), 0, self::MAX_LENGTH);

            if ($area !== '' && ! in_array(mb_strtolower($area), array_map('mb_strtolower', $areas), true)) {
                $areas[] = $area;
            }
        }

        return array_slice($areas, 0, 12);
    }

    /**
     * @return list<string>
     */
    public static function hotel(): array
    {
        return self::parse(HotelSetting::query()->value('photo_areas')) ?: self::DEFAULT;
    }

    /**
     * @return list<string>
     */
    public static function forRoom(Room $room): array
    {
        return self::parse($room->category?->photo_areas) ?: self::hotel();
    }
}
