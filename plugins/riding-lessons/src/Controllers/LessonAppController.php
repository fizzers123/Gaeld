<?php

namespace Plugins\RidingLessons\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\File;

/**
 * Serves the PWA shell for the plugin's self-contained Vue SPA.
 *
 * The SPA is built by the plugin's own Vite setup into
 * public/plugins/riding-lessons/ (see vite.config.js); this controller reads
 * that build's manifest to inject the hashed asset URLs.
 */
class LessonAppController extends Controller
{
    private const BUILD_DIR = 'plugins/riding-lessons';

    private const ENTRY = 'resources/js/main.js';

    public function shell(Request $request): View
    {
        $assets = $this->buildAssets();

        return view('riding-lessons::app', [
            'assets' => $assets,
            'bootstrap' => [
                'userName' => $request->user()->name,
                'timezone' => config('riding-lessons.timezone'),
                'vapidPublicKey' => config('riding-lessons.vapid.public_key'),
            ],
        ]);
    }

    /** @return array{js: string|null, css: array<int, string>} */
    private function buildAssets(): array
    {
        $manifestPath = public_path(self::BUILD_DIR.'/.vite/manifest.json');

        if (! File::exists($manifestPath)) {
            return ['js' => null, 'css' => []];
        }

        $manifest = json_decode(File::get($manifestPath), true);
        $entry = $manifest[self::ENTRY] ?? null;

        if (! $entry) {
            return ['js' => null, 'css' => []];
        }

        $base = '/'.self::BUILD_DIR.'/';

        return [
            'js' => $base.$entry['file'],
            'css' => array_map(fn (string $file) => $base.$file, $entry['css'] ?? []),
        ];
    }
}
