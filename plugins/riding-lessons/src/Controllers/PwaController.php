<?php

namespace Plugins\RidingLessons\Controllers;

use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\File;

/**
 * Serves the PWA plumbing WITHOUT auth middleware: service-worker update
 * fetches must never see a 302 to the login page, and serving sw.js from
 * /lessons/ gives it exactly the /lessons/ scope.
 */
class PwaController extends Controller
{
    public function serviceWorker(): Response
    {
        return $this->file('sw.js', 'text/javascript; charset=utf-8');
    }

    public function manifest(): Response
    {
        return $this->file('manifest.webmanifest', 'application/manifest+json');
    }

    public function icon(): Response
    {
        return $this->file('icon.svg', 'image/svg+xml');
    }

    private function file(string $name, string $contentType): Response
    {
        $path = __DIR__.'/../../resources/pwa/'.$name;

        return response(File::get($path), 200, [
            'Content-Type' => $contentType,
            'Cache-Control' => 'no-cache', // browsers revalidate sw.js updates
        ]);
    }
}
