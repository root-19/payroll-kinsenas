<?php

namespace Tests\Feature\Portal;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The portal as an app on a phone.
 */
class PortalAppTest extends TestCase
{
    public function test_the_manifest_opens_the_portal_and_its_files_exist(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('portal-manifest.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(route('portal.dashboard', absolute: false), $manifest['start_url']);
        // Signing in happens outside /portal and has to stay in the app.
        $this->assertSame('/', $manifest['scope']);

        foreach ($manifest['icons'] as $icon) {
            [$width, $height] = (array) getimagesize(public_path($icon['src']));
            $this->assertSame($icon['sizes'], "{$width}x{$height}");
        }

        $paths = array_map(fn ($route) => '/'.$route->uri(), Route::getRoutes()->getRoutes());

        foreach ($manifest['shortcuts'] as $shortcut) {
            $this->assertContains($shortcut['url'], $paths);
        }
    }

    public function test_the_worker_stores_nothing_but_the_offline_page(): void
    {
        $worker = (string) file_get_contents(public_path('portal-sw.js'));

        $this->assertFileExists(public_path('portal-offline.html'));
        $this->assertStringContainsString("const OFFLINE = '/portal-offline.html'", $worker);
        // Pay must not stay on a shared phone.
        $this->assertSame(1, preg_match_all('/\.(put|add|addAll)\(/', $worker));
    }
}
