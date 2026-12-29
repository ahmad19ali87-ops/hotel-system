<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\User;
use App\Services\HotelStayCalculatorService;
use App\Services\RoomAvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RoomAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotel;
    private Room $room;
    private User $reception;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(14, 0));
        $this->hotel = Hotel::forceCreate(['name' => 'H', 'slug' => 'h', 'province' => 'دمشق', 'address' => 'x']);
        $type = \App\Models\RoomType::forceCreate(['hotel_id' => $this->hotel->id, 'name' => 'مزدوجة']);
        $this->room = Room::create(['hotel_id' => $this->hotel->id, 'room_type_id' => $type->id, 'room_number' => '7', 'price' => 100, 'status' => 'available']);
        $this->reception = User::factory()->create(['role' => 'reception', 'hotel_id' => $this->hotel->id, 'is_verified' => true]);
    }

    private function book(string $from, string $to, string $status = 'confirmed'): Booking
    {
        $guest = Guest::create(['hotel_id' => $this->hotel->id, 'name' => 'g', 'phone' => '1']);

        return Booking::create([
            'hotel_id' => $this->hotel->id, 'room_id' => $this->room->id, 'guest_id' => $guest->id,
            'check_in' => $from, 'check_out' => $to, 'total_price' => 100, 'currency' => 'SYP', 'status' => $status,
        ]);
    }

    private function webBooking(string $from, string $to)
    {
        return $this->actingAs($this->reception)->post(route('bookings.store'), [
            'room_id' => $this->room->id, 'guest_name' => 'نزيل', 'guest_phone' => '0999',
            'check_in' => $from, 'check_out' => $to, 'currency' => 'SYP',
        ]);
    }

    public function test_future_booking_leaves_the_room_usable_before_it(): void
    {
        $this->webBooking('2026-12-10', '2026-12-12')->assertSessionHasNoErrors();
        $this->assertSame('available', $this->room->fresh()->status);

        $this->webBooking('2026-12-01', '2026-12-03')->assertSessionHasNoErrors();
        $this->assertSame('booked', $this->room->fresh()->status);

        // يوم المغادرة يمكن أن يكون يوم وصول نزيل آخر
        $this->webBooking('2026-12-12', '2026-12-13')->assertSessionHasNoErrors();
        $this->webBooking('2026-12-09', '2026-12-11')->assertSessionHasErrors('room_id');
        $this->assertSame(3, Booking::count());
    }

    public function test_status_follows_the_calendar_and_cancellation(): void
    {
        $booking = $this->book('2026-12-05', '2026-12-07');
        $this->assertSame('available', $this->room->fresh()->status);

        $this->travelTo(now()->setDate(2026, 12, 5));
        RoomAvailabilityService::syncDaily();
        $this->assertSame('booked', $this->room->fresh()->status);

        $booking->update(['status' => 'cancelled']);
        $this->assertSame('available', $this->room->fresh()->status);
    }

    public function test_overstaying_guest_blocks_today_and_second_check_in(): void
    {
        $this->book('2026-11-28', '2026-11-30', 'checked_in');
        $next = $this->book('2026-12-20', '2026-12-22');

        $this->assertSame('occupied', $this->room->fresh()->status);
        $this->webBooking('2026-12-01', '2026-12-02')->assertSessionHasErrors('room_id');

        $this->expectException(ValidationException::class);
        HotelStayCalculatorService::processCheckIn($next->fresh());
    }

    public function test_early_arrival_cannot_overlap_another_booking(): void
    {
        $this->book('2026-12-03', '2026-12-05');
        $later = $this->book('2026-12-10', '2026-12-12');

        $this->expectException(ValidationException::class);
        HotelStayCalculatorService::processCheckIn($later);
    }

    public function test_cleaned_room_with_a_booking_today_shows_as_booked(): void
    {
        $this->room->update(['status' => 'cleaning', 'needs_cleaning' => true]);
        $this->book('2026-12-01', '2026-12-02');
        $this->assertSame('cleaning', $this->room->fresh()->status);

        $this->room->fresh()->update(['status' => 'available', 'needs_cleaning' => false]);
        $this->assertSame('booked', $this->room->fresh()->status);
    }
}
