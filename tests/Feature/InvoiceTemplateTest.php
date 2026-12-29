<?php

namespace Tests\Feature;

use App\Models\Hotel;
use App\Models\InvoiceTemplate;
use App\Models\User;
use App\Support\InvoiceDesign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceTemplateTest extends TestCase
{
    use RefreshDatabase;

    private function manager(string $slug = 'one', string $role = 'hotel_admin'): User
    {
        $hotel = Hotel::forceCreate(['name' => "Hotel {$slug}", 'slug' => $slug, 'province' => 'دمشق', 'address' => 'x']);

        return User::factory()->create(['role' => $role, 'hotel_id' => $hotel->id, 'is_verified' => true]);
    }

    private function input(string $key, array $overrides = []): array
    {
        return array_merge(InvoiceDesign::defaults($key), $overrides);
    }

    public function test_manager_can_edit_activate_and_preview_a_template(): void
    {
        $user = $this->manager();

        $this->actingAs($user)->get(route('invoice-templates.index'))->assertOk();
        $this->actingAs($user)->get(route('invoice-templates.edit', 'band'))->assertOk();

        $this->actingAs($user)->put(route('invoice-templates.update', 'band'), $this->input('band', [
            'header_center' => 'أهلاً بكم', 'activate' => 1,
        ]))->assertSessionHasNoErrors();

        $this->assertSame('band', InvoiceDesign::activeKey($user->hotel_id));
        $this->assertSame('أهلاً بكم', InvoiceDesign::settings($user->hotel_id, 'band')['header_center']);

        foreach (array_keys(InvoiceDesign::TEMPLATES) as $key) {
            $response = $this->actingAs($user)->post(route('invoice-templates.preview', $key), $this->input($key));
            $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }
    }

    public function test_templates_are_separate_for_each_hotel_and_only_one_is_active(): void
    {
        $first = $this->manager('one');
        $second = $this->manager('two');

        $this->actingAs($first)->post(route('invoice-templates.activate', 'framed'));
        $this->actingAs($first)->post(route('invoice-templates.activate', 'minimal'));

        $this->assertSame('minimal', InvoiceDesign::activeKey($first->hotel_id));
        $this->assertSame('classic', InvoiceDesign::activeKey($second->hotel_id));
        $this->assertSame(1, InvoiceTemplate::where('hotel_id', $first->hotel_id)->where('is_active', true)->count());
    }

    public function test_reception_cannot_change_templates_and_bad_colors_are_rejected(): void
    {
        $reception = $this->manager('one', 'reception');
        $this->actingAs($reception)->get(route('invoice-templates.index'))->assertForbidden();

        $manager = $this->manager('two');
        $this->actingAs($manager)->put(route('invoice-templates.update', 'classic'), $this->input('classic', ['accent' => 'red;}']))
            ->assertSessionHasErrors('accent');
    }

    public function test_paper_sizes_and_custom_labels(): void
    {
        $user = $this->manager();

        foreach (array_keys(InvoiceDesign::PAPERS) as $paper) {
            $response = $this->actingAs($user)->post(route('invoice-templates.preview', 'classic'), $this->input('classic', ['paper' => $paper]));
            $response->assertOk();
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }

        $this->actingAs($user)->put(route('invoice-templates.update', 'classic'), $this->input('classic', [
            'paper' => 'thermal', 'label_col_item' => 'الوصف', 'label_qr' => '',
        ]))->assertSessionHasNoErrors();

        $settings = InvoiceDesign::settings($user->hotel_id, 'classic');
        $this->assertSame('thermal', $settings['paper']);
        $this->assertSame('الوصف', $settings['label_col_item']);
        $this->assertSame(InvoiceDesign::LABELS['label_qr'][1], $settings['label_qr']);
    }

    public function test_desktop_app_endpoints(): void
    {
        $manager = $this->manager();
        \Laravel\Sanctum\Sanctum::actingAs($manager);

        $this->getJson('/api/staff/invoice-templates')->assertOk()->assertJsonCount(4, 'templates');
        $this->putJson('/api/staff/invoice-templates/framed', $this->input('framed', ['header_center' => 'أهلاً', 'activate' => true]))
            ->assertOk();
        $this->assertSame('framed', InvoiceDesign::activeKey($manager->hotel_id));

        $preview = $this->postJson('/api/staff/invoice-templates/framed/preview', $this->input('framed'))->assertOk();
        $this->assertStringStartsWith('%PDF', $preview->getContent());

        \Laravel\Sanctum\Sanctum::actingAs($this->manager('two', 'reception'));
        $this->getJson('/api/staff/invoice-templates')->assertForbidden();
        $this->getJson('/api/staff/invoices/999/pdf')->assertNotFound();
    }
}
