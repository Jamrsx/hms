<?php

namespace Tests\Feature\Hms;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DownloadAppTest extends TestCase
{
    public function test_download_app_goes_to_the_newest_apk_and_never_elsewhere(): void
    {
        $apk = 'https://github.com/Jamrsx/hms-releases/releases/download/v0.3.0/HMS-Test-v0.3.0.apk';
        Http::fake(['*' => Http::sequence()
            ->push(['url' => $apk])
            ->push(['url' => 'https://evil.example/app.apk'])]);

        $this->get('/download-app')->assertRedirect($apk);

        cache()->forget('app-download-url');

        $this->get('/download-app')->assertRedirect('https://github.com/Jamrsx/hms-releases/releases/latest');
    }
}
