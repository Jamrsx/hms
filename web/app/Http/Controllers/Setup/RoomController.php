<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Http\Requests\Setup\StoreRoomRequest;
use App\Http\Requests\Setup\UpdateRoomRequest;
use App\Models\Category;
use App\Models\Floor;
use App\Models\HotelSetting;
use App\Models\Room;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RoomController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manageSetup', Room::class);

        return Inertia::render('setup/rooms', [
            'rooms' => Room::query()
                ->with(['floor:id,name', 'category:id,name'])
                ->get()
                ->sortBy('number', SORT_NATURAL)
                ->values()
                ->map(fn (Room $room) => [
                    'id' => $room->id,
                    'number' => $room->number,
                    'floor_id' => $room->floor_id,
                    'category_id' => $room->category_id,
                    'notes' => $room->notes,
                    'status' => $room->status->value,
                    'status_label' => $room->status->label(),
                    'floor' => $room->floor->name,
                    'category' => $room->category?->name,
                ]),
            'floors' => Floor::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * A printable sheet of every room's fixed QR code, for the stickers housekeepers scan.
     */
    public function qrCodes(): View
    {
        Gate::authorize('manageSetup', Room::class);

        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd));

        $rooms = Room::query()->with('floor:id,name')->get()
            ->sort(fn (Room $a, Room $b) => strnatcmp($a->number, $b->number))
            ->map(fn (Room $room) => [
                'number' => $room->number,
                'floor' => $room->floor->name,
                'svg' => preg_replace('/^<\?xml[^>]*>\s*/', '', $writer->writeString($room->qrPayload())),
            ]);

        return view('room-qr-codes', ['rooms' => $rooms, 'hotel' => HotelSetting::query()->value('name') ?: config('hms.hotel_name')]);
    }

    public function store(StoreRoomRequest $request): RedirectResponse
    {
        $room = Room::create($request->validated());

        return $this->backWithSuccess("Room {$room->number} added.");
    }

    public function update(UpdateRoomRequest $request, Room $room): RedirectResponse
    {
        $room->update($request->validated());

        return $this->backWithSuccess("Room {$room->number} updated.");
    }

    public function destroy(Room $room): RedirectResponse
    {
        Gate::authorize('manageSetup', Room::class);

        if ($room->statusRecords()->exists()) {
            return back()->withErrors([
                'number' => "Room {$room->number} has history; set it Out of order instead.",
            ]);
        }

        $room->delete();

        return $this->backWithSuccess("Room {$room->number} deleted.");
    }
}
