<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Sends the visitor straight to the newest housekeeping app (APK) on the releases page. */
class DownloadAppController extends Controller
{
    private const FEED = 'https://github.com/Jamrsx/hms-releases/releases/latest/download/latest-test.json';

    private const DOWNLOADS = 'https://github.com/Jamrsx/hms-releases/releases/download/';

    private const PAGE = 'https://github.com/Jamrsx/hms-releases/releases/latest';

    public function __invoke(): RedirectResponse
    {
        $url = Cache::remember('app-download-url', now()->addMinutes(10), function () {
            try {
                return Http::timeout(5)->get(self::FEED)->json('url');
            } catch (\Throwable) {
                return null;
            }
        });

        // Only follow a link into the releases themselves; otherwise show the latest release page.
        return redirect()->away(is_string($url) && Str::startsWith($url, self::DOWNLOADS) ? $url : self::PAGE);
    }
}
