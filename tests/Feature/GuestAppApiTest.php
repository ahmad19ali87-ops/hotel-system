<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\HotelReview;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ما يعتمد عليه تطبيق النزلاء في الخادم */
class GuestAppApiTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotel;
    private Room $room;
    private User $manager;
    private User $guest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hotel = Hotel::forceCreate(['name' => 'H', 'slug' => 'h', 'province' => 'دمشق', 'address' => 'x', 'is_visible' => true]);
        $type = \App\Models\RoomType::forceCreate(['hotel_id' => $this->hotel->id, 'name' => 'مزدوجة']);
        $this->room = Room::create(['hotel_id' => $this->hotel->id, 'room_type_id' => $type->id, 'room_number' => '7', 'price' => 1000, 'price_usd' => 25, 'status' => 'available']);
        $this->manager = User::factory()->create(['role' => 'hotel_admin', 'hotel_id' => $this->hotel->id, 'is_verified' => true, 'phone' => '0955']);
        $this->guest = User::factory()->create(['role' => 'guest', 'is_verified' => true]);
    }

    public function test_rooms_show_their_real_prices(): void
    {
        $this->getJson("/api/hotels/{$this->hotel->id}")
            ->assertOk()
            ->assertJsonPath('hotel.rooms.0.price_usd', 25)
            ->assertJsonPath('hotel.rooms.0.price_syp', 1000);
    }

    public function test_booking_is_a_request_and_never_free_because_of_the_currency(): void
    {
        $this->room->update(['price_usd' => 0]);

        $this->actingAs($this->guest, 'sanctum')->postJson('/api/bookings', [
            'hotel_id' => $this->hotel->id, 'room_id' => $this->room->id, 'currency' => 'USD',
            'check_in' => now()->addDay()->toDateString(), 'check_out' => now()->addDays(3)->toDateString(),
        ])->assertOk()->assertJsonPath('booking.status', 'pending')->assertJsonPath('booking.currency', 'SYP');

        $this->assertEquals(2000, Booking::sole()->total_price);
    }

    public function test_hotel_contact_allows_starting_a_chat_without_exposing_staff(): void
    {
        $id = $this->getJson("/api/hotels/{$this->hotel->id}/contact-user")->assertOk()
            ->assertJsonMissing(['name' => $this->manager->name])
            ->json('contact_user.id');
        $this->assertSame($this->manager->id, $id);

        $this->actingAs($this->guest, 'sanctum')->postJson('/api/chat/send', ['receiver_id' => $id, 'body' => 'مرحبا'])->assertOk();

        $this->getJson('/api/chat/conversations')->assertOk()
            ->assertJsonPath('data.0.email', '')
            ->assertJsonPath('data.0.phone', '')
            ->assertJsonStructure(['data' => [['last_message_id', 'last_message_at']]]);
    }

    public function test_guest_cannot_message_arbitrary_accounts(): void
    {
        $stranger = User::factory()->create(['role' => 'guest']);
        $owner = User::factory()->create(['role' => 'super_admin']);

        foreach ([$stranger, $owner] as $target) {
            $this->actingAs($this->guest, 'sanctum')
                ->postJson('/api/chat/send', ['receiver_id' => $target->id, 'body' => 'x'])
                ->assertForbidden();
        }
    }

    public function test_only_a_guest_who_stayed_can_rate_and_only_once(): void
    {
        $url = "/api/hotels/{$this->hotel->id}/reviews";
        $this->postJson($url, ['rating' => 1])->assertUnauthorized();
        $this->actingAs($this->guest, 'sanctum')->postJson($url, ['rating' => 1, 'comment' => 'a'])->assertForbidden();

        $record = Guest::create(['hotel_id' => $this->hotel->id, 'name' => 'g', 'phone' => '1', 'email' => $this->guest->email]);
        $booking = Booking::create(['hotel_id' => $this->hotel->id, 'room_id' => $this->room->id, 'guest_id' => $record->id, 'check_in' => now()->toDateString(), 'check_out' => now()->addDay()->toDateString(), 'status' => 'confirmed', 'total_price' => 1]);
        $this->postJson($url, ['rating' => 1, 'comment' => 'b'])->assertForbidden();

        $booking->update(['status' => 'checked_in']);
        $this->postJson($url, ['rating' => 2, 'comment' => 'c'])->assertOk();
        $this->postJson($url, ['rating' => 5, 'comment' => 'd'])->assertOk();

        $this->assertSame(5, HotelReview::sole()->rating);
    }

    public function test_messages_follow_the_app_language_but_staff_notices_stay_arabic(): void
    {
        $data = [
            'hotel_id' => $this->hotel->id, 'room_id' => $this->room->id,
            'check_in' => now()->addDay()->toDateString(), 'check_out' => now()->addDays(2)->toDateString(),
        ];

        $this->actingAs($this->guest, 'sanctum')->withHeader('X-App-Language', 'en')->postJson('/api/bookings', $data)
            ->assertOk()->assertJsonPath('message', 'Booking request sent. Reception will confirm it.');
        $this->assertDatabaseHas('app_notifications', ['user_id' => $this->manager->id, 'title' => 'طلب حجز جديد 🛎️']);

        $this->withHeader('X-App-Language', 'ar')->getJson('/api/my-bookings')
            ->assertJsonPath('data.0.status_label', 'قيد المراجعة');
    }
}
