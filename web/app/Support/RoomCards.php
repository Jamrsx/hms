<?php

namespace App\Support;

use App\Enums\ProblemReportStatus;
use App\Models\Room;
use Illuminate\Database\Eloquent\Builder;

/**
 * The RoomCard shape every board and list shows for a room. Load rooms with `with()` and `withOpenProblem()`
 * so the builder runs no further queries.
 */
class RoomCards
{
    /**
     * Relations a room needs loaded before {@see self::fromRoom()}.
     *
     * @return list<string>
     */
    public static function eagerLoads(): array
    {
        return ['category:id,name', 'currentHousekeeper:id,name', 'latestChange.user:id,name'];
    }

    /**
     * Adds the `has_open_problem` flag the card reads.
     *
     * @param  Builder<Room>  $query
     * @return Builder<Room>
     */
    public static function withOpenProblem(Builder $query): Builder
    {
        return $query->withExists(['problemReports as has_open_problem' => fn (Builder $problems) => $problems->where('status', ProblemReportStatus::Open)]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function fromRoom(Room $room): array
    {
        $last = $room->latestChange;

        return [
            'id' => $room->id,
            'number' => $room->number,
            'category' => $room->category?->name,
            'status' => $room->status->value,
            'isUrgent' => $room->is_urgent,
            'urgentNote' => $room->urgent_note,
            'urgentUntil' => $room->urgent_until?->toIso8601String(),
            'housekeeper' => $room->currentHousekeeper?->name,
            'etaAt' => $room->eta_at?->toIso8601String(),
            'lastChange' => $last ? ['by' => $last->user->name, 'at' => $last->created_at->toIso8601String()] : null,
            'hasOpenProblem' => (bool) $room->has_open_problem,
        ];
    }
}
