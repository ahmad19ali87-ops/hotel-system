<?php

namespace Tests\Feature;

use App\Models\Guest;
use App\Models\Hotel;
use App\Models\User;
use App\Services\IdentityDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IdentityDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
    }

    private function staff(Hotel $hotel, string $role = 'reception'): User
    {
        return User::create([
            'name' => 'staff', 'email' => uniqid() . '@hotel.test', 'password' => 'password123',
            'role' => $role, 'hotel_id' => $hotel->id, 'is_verified' => true,
        ]);
    }

    private function hotel(string $slug): Hotel
    {
        return Hotel::create(['name' => $slug, 'slug' => $slug, 'province' => 'دمشق']);
    }

    public function test_upload_is_private_and_only_the_same_hotel_can_open_it(): void
    {
        $hotel = $this->hotel('one');
        $reception = $this->staff($hotel);

        $this->actingAs($reception)->post(route('guests.store'), [
            'first_name' => 'نزيل',
            'attachments' => [UploadedFile::fake()->image('id.jpg')],
        ])->assertRedirect();

        $guest = Guest::firstOrFail();
        $att = $guest->attachments_list[0];

        Storage::disk('public')->assertMissing($att['path']);
        Storage::disk('local')->assertExists(IdentityDocumentService::location($att['path']));

        $this->get($att['url'])->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('guests.index'))->assertOk();
        $this->get(route('guests.edit', $guest))->assertOk()->assertSee($att['url'], false);
        $this->get(route('guests.print', $guest))->assertOk()->assertSee($att['url'], false);

        $this->actingAs($this->staff($this->hotel('two')))->get($att['url'])->assertNotFound();
        $this->actingAs($this->staff($hotel, 'cleaner'))->get($att['url'])->assertForbidden();

        auth()->logout();
        $this->assertNotSame(200, $this->get($att['url'])->getStatusCode());
    }

    public function test_account_owner_only_and_shared_file_survives_guest_deletion(): void
    {
        $hotel = $this->hotel('one');
        $path = 'guests/attachments/shared.jpg';
        IdentityDocumentService::put($path, 'x');

        $owner = User::create(['name' => 'g', 'email' => 'g@test.test', 'password' => 'password123', 'role' => 'guest', 'attachments' => json_encode([$path])]);
        $guest = Guest::create(['hotel_id' => $hotel->id, 'name' => 'g', 'attachments' => json_encode([$path])]);
        $url = $owner->attachments_list[0]['url'];

        $this->actingAs($owner)->get($url)->assertOk();
        $this->actingAs($this->staff($hotel))->get($url)->assertNotFound();

        $this->delete(route('guests.destroy', $guest))->assertRedirect();
        Storage::disk('local')->assertExists(IdentityDocumentService::location($path));

        $owner->update(['attachments' => null]);
        IdentityDocumentService::deleteIfUnused($path);
        Storage::disk('local')->assertMissing(IdentityDocumentService::location($path));
    }

    public function test_migration_moves_old_public_files(): void
    {
        $path = 'attachments/old.jpg';
        Storage::disk('public')->put($path, 'x');
        Storage::disk('public')->put('attachments/chat.jpg', 'x');
        User::create(['name' => 'g', 'email' => 'g@test.test', 'password' => 'password123', 'role' => 'guest', 'attachments' => json_encode([$path])]);

        (require database_path('migrations/2026_12_28_000003_move_identity_documents_to_private_disk.php'))->up();

        Storage::disk('public')->assertMissing($path);
        Storage::disk('public')->assertExists('attachments/chat.jpg');
        Storage::disk('local')->assertExists(IdentityDocumentService::location($path));
    }
}
