<?php

namespace App\Http\Controllers;

use App\Models\ProblemReportPhoto;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shows a problem report photo to signed-in staff. Served by the app itself, so it works on hosting where
 * the public/storage shortcut (php artisan storage:link) can't be made.
 */
class ProblemPhotoController extends Controller
{
    public function __invoke(ProblemReportPhoto $photo): StreamedResponse
    {
        abort_unless(Storage::disk('public')->exists($photo->path), 404);

        return Storage::disk('public')->response($photo->path, null, [
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
