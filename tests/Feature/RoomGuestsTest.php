<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoomGuestsTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotel;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');
        $this->hotel = Hotel::create(['name' => 'فندق', 'slug' => 'one', 'province' => 'دمشق']);
        $type = RoomType::create(['hotel_id' => $this->hotel->id, 'name' => 'مزدوجة', 'price' => 100, 'capacity' => 2]);
        $this->room = Room::forceCreate(['room_type_id' => $type->id, 'hotel_id' => $this->hotel->id, 'room_number' => '101', 'status' => 'available', 'price' => 100, 'price_usd' => 10]);
    }

    private function staff(string $role = 'reception', ?Hotel $hotel = null): User
    {
        $user = User::forceCreate([
            'name' => $role, 'email' => uniqid() . '@example.com', 'password' => 'x',
            'role' => $role, 'hotel_id' => ($hotel ?? $this->hotel)->id,
        ]);
        Sanctum::actingAs($user);

        return $user;
    }

    private function guest(string $name, ?Hotel $hotel = null, array $extra = []): Guest
    {
        return Guest::create(['hotel_id' => ($hotel ?? $this->hotel)->id, 'name' => $name, ...$extra]);
    }

    private function book(Guest $primary, array $extra = [])
    {
        return $this->postJson('/api/staff/bookings', [
            'room_id' => $this->room->id, 'guest_id' => $primary->id, 'guest_name' => $primary->name,
            'check_in' => now()->toDateString(), 'check_out' => now()->addDays(2)->toDateString(),
            'currency' => 'USD', 'status' => 'checked_in', ...$extra,
        ]);
    }

    public function test_room_holds_several_guests_without_changing_price(): void
    {
        $this->staff();
        [$a, $b, $c] = [$this->guest('أحمد'), $this->guest('سمير'), $this->guest('ليلى')];
        $guestsBefore = Guest::count();

        $this->book($a, ['companion_ids' => [$b->id, $a->id]])->assertOk();
        $this->assertSame($guestsBefore, Guest::count());
        $booking = Booking::firstOrFail();
        $this->assertSame([$b->id], $booking->companions()->pluck('guests.id')->all());
        $this->assertEquals(20, $booking->total_price);

        $this->postJson("/api/staff/bookings/{$booking->id}/guests", ['guest_id' => $c->id])
            ->assertOk()->assertJsonCount(2, 'companions')->assertJsonPath('primary.id', $a->id);
        $this->postJson("/api/staff/bookings/{$booking->id}/guests", ['guest_id' => $a->id])->assertStatus(422);
        $this->getJson('/api/staff/rooms')->assertOk()
            ->assertJsonPath('data.0.active_booking.guest_id', $a->id)
            ->assertJsonCount(2, 'data.0.active_booking.companions');

        // المرافق: إقامته تظهر في سجله ولا يمكن حذفه وهو مقيم
        $this->getJson("/api/staff/guests/{$c->id}/stays")->assertOk()->assertJsonPath('stays.0.is_companion', true);
        $this->deleteJson("/api/staff/guests/{$c->id}")->assertStatus(422);

        $this->deleteJson("/api/staff/bookings/{$booking->id}/guests/{$c->id}")->assertOk()->assertJsonCount(1, 'companions');
        $this->travel(5)->seconds(); // حماية التكرار ترفض نفس الطلب خلال 3 ثوان
        $this->deleteJson("/api/staff/guests/{$c->id}")->assertOk();
    }

    public function test_guests_of_another_hotel_cannot_be_used(): void
    {
        $other = Hotel::create(['name' => 'آخر', 'slug' => 'two', 'province' => 'دمشق']);
        $stranger = $this->guest('غريب', $other);
        $this->staff();
        $a = $this->guest('أحمد');

        $this->book($a, ['companion_ids' => [$stranger->id]])->assertStatus(422);
        $this->book($a)->assertOk();
        $booking = Booking::firstOrFail();
        $this->postJson("/api/staff/bookings/{$booking->id}/guests", ['guest_id' => $stranger->id])->assertNotFound();
        $this->getJson("/api/staff/guests/{$stranger->id}")->assertNotFound();
        $this->get("/api/staff/guests/{$stranger->id}/print")->assertNotFound();

        $this->staff('reception', $other);
        $this->getJson("/api/staff/bookings/{$booking->id}/guests")->assertNotFound();
    }

    public function test_search_by_email_name_phone_and_id(): void
    {
        $this->staff();
        $this->guest('أحمد', null, ['email' => 'find@example.com', 'phone' => '0999111', 'id_number' => 'N123', 'last_name' => 'الحلبي']);
        $this->guest('آخر');

        foreach (['find@', '0999', 'N123', 'الحلبي', 'أحمد'] as $q) {
            $this->getJson('/api/staff/guests?q=' . urlencode($q))->assertOk()->assertJsonCount(1, 'data.data');
        }
    }

    public function test_documents_upload_view_print_and_delete(): void
    {
        $this->staff();
        $guest = $this->guest('أحمد');

        $name = $this->post("/api/staff/guests/{$guest->id}/attachments", [
            'attachments' => [UploadedFile::fake()->image('id.jpg')],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonCount(1, 'documents')->json('documents.0.name');

        $this->get("/api/staff/guests/{$guest->id}/attachments/{$name}")->assertOk();
        $this->get("/api/staff/guests/{$guest->id}/print?documents=1")->assertOk()
            ->assertSee('أحمد')->assertSee('data:image/jpeg;base64', false);
        $this->get("/api/staff/guests/{$guest->id}/print?lang=en")->assertOk()
            ->assertSee('Guest registration card')->assertDontSee('data:image', false);

        $this->travel(5)->seconds(); // حماية التكرار ترفض نفس الطلب خلال 3 ثوان
        $this->post("/api/staff/guests/{$guest->id}/attachments", [
            'attachments' => [UploadedFile::fake()->create('x.exe', 10)],
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->deleteJson("/api/staff/guests/{$guest->id}/attachments/{$name}")->assertOk()->assertJsonCount(0, 'documents');
        Storage::disk('local')->assertMissing('private/id-documents/guests/attachments/' . $name);
    }

    public function test_owner_and_cleaner_cannot_reach_documents(): void
    {
        $guest = $this->guest('أحمد');

        foreach (['cleaner', 'hotel_owner'] as $role) {
            $this->staff($role);
            $this->getJson("/api/staff/guests/{$guest->id}")->assertForbidden();
            $this->get("/api/staff/guests/{$guest->id}/print")->assertForbidden();
        }
    }

    public function test_website_manages_companions(): void
    {
        $user = $this->staff('reception');
        $a = $this->guest('أحمد');
        $b = $this->guest('سمير', null, ['email' => 'samir@example.com']);
        $this->book($a)->assertOk();
        $booking = Booking::firstOrFail();
        $this->actingAs($user, 'web');

        $this->get("/dashboard/hotel/bookings/{$booking->id}/edit?companion_q=samir@")->assertOk()->assertSee('سمير');
        $this->post("/dashboard/hotel/bookings/{$booking->id}/companions", ['guest_id' => $b->id])->assertRedirect();
        $this->post("/dashboard/hotel/bookings/{$booking->id}/companions", ['name' => 'ليلى'])->assertRedirect();
        $this->assertSame(2, $booking->companions()->count());

        $this->get('/dashboard/hotel/bookings')->assertOk()->assertSee('سمير');
        $this->get("/dashboard/hotel/guests/{$b->id}/history")->assertOk()->assertSee('مرافق في الغرفة');
        $this->get('/dashboard/hotel/guests')->assertOk();

        $this->delete("/dashboard/hotel/bookings/{$booking->id}/companions/{$b->id}")->assertRedirect();
        $this->assertSame(1, $booking->companions()->count());

        $other = Hotel::create(['name' => 'آخر', 'slug' => 'two', 'province' => 'دمشق']);
        $stranger = $this->guest('غريب', $other);
        $this->post("/dashboard/hotel/bookings/{$booking->id}/companions", ['guest_id' => $stranger->id])->assertNotFound();
    }
}
