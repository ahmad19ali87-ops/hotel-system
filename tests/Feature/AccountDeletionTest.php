<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\HotelReview;
use App\Models\Message;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotel;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hotel = Hotel::create(['name' => 'H', 'slug' => 'h']);
        $this->user = User::factory()->create(['role' => 'guest', 'email' => 'g@example.com', 'is_verified' => true]);
    }

    private function booking(string $status, int $inDays): Booking
    {
        $type = RoomType::firstOrCreate(['hotel_id' => $this->hotel->id, 'name' => 'Single'], ['price' => 10]);
        $room = Room::create(['hotel_id' => $this->hotel->id, 'room_type_id' => $type->id, 'price' => 10, 'room_number' => (string) random_int(100, 999), 'status' => 'available']);
        $guest = Guest::firstOrCreate(['hotel_id' => $this->hotel->id, 'user_id' => $this->user->id], ['name' => 'G', 'email' => 'g@example.com']);

        return Booking::create([
            'hotel_id' => $this->hotel->id, 'room_id' => $room->id, 'guest_id' => $guest->id,
            'created_by' => $this->user->id, 'guest_name' => 'G', 'guest_phone' => '1',
            'check_in' => today()->addDays($inDays), 'check_out' => today()->addDays($inDays + 1),
            'total_price' => 10, 'status' => $status,
        ]);
    }

    public function test_guest_deletes_account_from_the_app_and_hotel_records_stay(): void
    {
        $past = $this->booking('checked_out', -10);
        $future = $this->booking('confirmed', 5);
        HotelReview::create(['hotel_id' => $this->hotel->id, 'user_id' => $this->user->id, 'guest_name' => 'G', 'rating' => 5]);
        Message::create(['sender_id' => $this->user->id, 'receiver_id' => 999, 'subject' => 's', 'body' => 'b', 'hotel_id' => $this->hotel->id]);
        $token = $this->user->createToken('t')->plainTextToken;

        $this->withToken($token)->postJson('/api/account/delete', ['confirm_email' => 'G@example.com'])->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $this->user->id]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('hotel_reviews', 0);
        $this->assertDatabaseCount('messages', 0);
        $this->assertSame('checked_out', $past->fresh()->status);
        $this->assertSame('cancelled', $future->fresh()->status);
        $this->assertNull($past->fresh()->guest->user_id);
    }

    public function test_wrong_email_or_current_stay_or_staff_account_is_refused(): void
    {
        $token = $this->user->createToken('t')->plainTextToken;
        $this->withToken($token)->postJson('/api/account/delete', ['confirm_email' => 'no@example.com'])->assertStatus(422);

        $this->booking('checked_in', 0);
        $this->withToken($token)->postJson('/api/account/delete', ['confirm_email' => 'g@example.com'])->assertStatus(422);
        $this->assertDatabaseHas('users', ['id' => $this->user->id]);

        $staff = User::factory()->create(['role' => 'manager', 'hotel_id' => $this->hotel->id]);
        $this->actingAs($staff)->post('/delete-account', ['confirm_email' => $staff->email])->assertSessionHasErrors('account');
        $this->assertDatabaseHas('users', ['id' => $staff->id]);
    }

    public function test_web_pages_are_public_and_web_deletion_works(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('سياسة الخصوصية');
        $this->get('/delete-account')->assertOk()->assertSee('info@ahmadinsights.online');
        $this->post('/delete-account', ['confirm_email' => 'g@example.com'])->assertRedirect('/login');

        $this->actingAs($this->user)->get('/delete-account')->assertOk()->assertSee('g@example.com');
        $this->actingAs($this->user)->post('/delete-account', ['confirm_email' => 'g@example.com'])->assertSessionHasNoErrors()->assertRedirect('/delete-account');

        $this->assertDatabaseMissing('users', ['id' => $this->user->id]);
        $this->assertGuest('web');
    }
}
