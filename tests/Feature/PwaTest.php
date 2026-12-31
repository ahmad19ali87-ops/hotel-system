<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_link_the_manifest_and_its_files_exist(): void
    {
        $this->get('/privacy')->assertOk()
            ->assertSee('manifest.json', false)
            ->assertSee('apple-mobile-web-app-capable', false)
            ->assertSee('pwaBar', false);

        $manifest = json_decode(file_get_contents(public_path('manifest.json')), true);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path($icon['src']));
        }
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));
    }
}
