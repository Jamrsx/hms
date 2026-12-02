<?php

namespace App\Http\Controllers;

use App\Models\CleaningPhoto;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shows one before or after photo to Front Office and supervisors. Photos stay on the private disk,
 * so this is the only way to see them.
 */
class CleaningPhotoController extends Controller
{
    public function __invoke(CleaningPhoto $photo): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($photo->path), 404);

        return Storage::disk('local')->response($photo->path, null, [
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
