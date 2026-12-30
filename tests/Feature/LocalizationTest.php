<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_pages_are_translated_and_arabic_stays_default(): void
    {
        $this->get('/login')->assertOk()->assertSee('lang="ar"', false)->assertSee('نسيت كلمة المرور؟');

        $this->withSession(['locale' => 'en'])->get('/login')
            ->assertOk()->assertSee('lang="en"', false)->assertSee('Forgot password?')->assertDontSee('نسيت كلمة المرور؟');
    }
}
