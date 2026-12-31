<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhoneGetsAppTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148';

    private const COMPUTER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0 Safari/537.36';

    private string $public;

    protected function setUp(): void
    {
        parent::setUp();
        // A stand-in public folder, so the test never touches a real build
        $this->public = sys_get_temp_dir().'/pga-'.uniqid();
        mkdir($this->public.'/app', 0777, true);
        file_put_contents($this->public.'/app/index.html', 'app');
        $this->app->usePublicPath($this->public);
    }

    protected function tearDown(): void
    {
        @unlink($this->public.'/app/index.html');
        @rmdir($this->public.'/app');
        @rmdir($this->public);
        parent::tearDown();
    }

    private function visit(string $agent, string $url = '/')
    {
        return $this->withHeader('User-Agent', $agent)->get($url);
    }

    public function test_phones_get_the_app_and_computers_get_the_website(): void
    {
        $this->visit(self::PHONE)->assertRedirect(url('app').'/');
        $this->visit(self::COMPUTER)->assertOk();
        $this->visit('Mozilla/5.0 (Linux; Android 6.0) Mobile Googlebot/2.1')->assertOk();
    }

    public function test_website_stays_when_asked_for_or_when_staff_or_searching(): void
    {
        $this->visit(self::PHONE, '/?web=1')->assertOk()->assertCookie('full_site');
        $this->visit(self::PHONE, '/?city=x')->assertOk();
        $this->withCookie('full_site', '1')->visit(self::PHONE)->assertOk();

        $staff = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($staff)->visit(self::PHONE)->assertOk();
    }

    public function test_nothing_changes_before_the_app_is_uploaded(): void
    {
        unlink($this->public.'/app/index.html');
        $this->visit(self::PHONE)->assertOk();
    }
}
