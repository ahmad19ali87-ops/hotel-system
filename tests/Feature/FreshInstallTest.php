<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * يتأكد أن المشروع يُنصَّب على قاعدة بيانات فارغة بالـ migrations الحقيقية.
 */
class FreshInstallTest extends TestCase
{
    use RefreshDatabase;

    public function test_migrations_and_seeder_build_a_working_site(): void
    {
        $this->seed();

        $this->assertDatabaseHas('hotels', ['slug' => 'hilton-hotel']);
        $this->assertDatabaseCount('rooms', 32);
        $this->get('/')->assertOk();
        $this->get('/hotel/hilton-hotel')->assertOk();
    }
}
