<?php

namespace Tests\Feature;

use App\Models\{Booking, Guest, Hotel, Invoice, Room, RoomType, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * رحلات العمل الأساسية على قاعدة البيانات الحقيقية (migrations فقط، دون بيانات تجريبية).
 */
class HotelJourneyTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotel;

    private RoomType $type;

    private array $failures = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->hotel = Hotel::create(['name' => 'h', 'slug' => 'h', 'province' => 'دمشق', 'address' => 'x', 'status' => 'active', 'is_visible' => true]);
        $this->type = RoomType::create(['hotel_id' => $this->hotel->id, 'name' => 'std']);
    }

    private function room(string $number): Room
    {
        return Room::create(['hotel_id' => $this->hotel->id, 'room_type_id' => $this->type->id, 'room_number' => $number, 'type' => 'standard', 'price' => 100000, 'price_usd' => 10, 'status' => 'available']);
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'email' => $role . '@a.test', 'password' => 'password123', 'role' => $role,
            'hotel_id' => $role === 'guest' ? null : $this->hotel->id, 'is_verified' => true, 'email_verified_at' => now()]);
    }

    /** ينفذ الطلب ويسجل أي خطأ خادم أو رفض غير متوقع. */
    private function step(string $label, callable $request)
    {
        $response = $request();
        $error = $response->baseResponse->exception ?? null;
        $session = $response->baseResponse->isRedirection() ? session('errors')?->first() : null;

        if ($response->getStatusCode() >= 400 || $session) {
            $this->failures[] = $label . ' => ' . $response->getStatusCode() . ' ' . ($session ?: substr((string) ($error?->getMessage() ?? $response->getContent()), 0, 300));
        }
        session()->forget('errors');

        return $response;
    }

    private function dates(): array
    {
        return ['check_in' => now()->toDateString(), 'check_out' => now()->addDays(2)->toDateString()];
    }

    public function test_dashboard_journey_from_booking_to_invoice(): void
    {
        $admin = $this->user('hotel_admin');
        $this->actingAs($admin);

        $this->step('add room type', fn () => $this->post(route('room-types.store'), ['name' => 'suite']));
        $this->step('add room', fn () => $this->post(route('rooms.store'), ['room_number' => '900', 'room_type_id' => $this->type->id, 'type' => 'standard', 'price' => 100000, 'price_usd' => 10, 'status' => 'available']));
        $this->step('add booking', fn () => $this->post(route('bookings.store'), $this->dates() + ['room_id' => $this->room('1')->id, 'guest_name' => 'نزيل', 'currency' => 'SYP']));
        $this->step('add booking with email', fn () => $this->post(route('bookings.store'), $this->dates() + ['room_id' => $this->room('2')->id, 'guest_name' => 'b', 'guest_email' => 'new@x.test', 'guest_phone' => '0999', 'currency' => 'USD']));

        $booking = Booking::first();
        $this->assertNotNull($booking, implode("\n", $this->failures));
        $this->step('bookings page', fn () => $this->get(route('bookings.index')));
        $this->step('edit page', fn () => $this->get(route('bookings.edit', $booking)));
        $this->step('check in', fn () => $this->post(route('bookings.checkin', $booking)));
        $this->step('checkout page', fn () => $this->get(route('bookings.checkout.form', $booking)));
        $this->step('check out', fn () => $this->post(route('bookings.checkout', $booking), ['days' => 2, 'nightly_rate' => 100000, 'payment_method' => 'cash']));

        $invoice = Invoice::first();
        $this->assertNotNull($invoice, implode("\n", $this->failures));
        $this->step('invoices page', fn () => $this->get(route('invoices.index')));
        $this->step('invoice page', fn () => $this->get(route('invoices.show', $invoice)));
        $this->step('invoice pdf', fn () => $this->get(route('invoices.pdf', $invoice)));
        $this->step('finish cleaning', fn () => $this->post(route('cleaning.complete', $booking->room)));
        $this->step('guest page', fn () => $this->get(route('guests.index')));
        $this->step('guest history', fn () => $this->get(route('guests.history', Guest::first())));
        $this->step('maintenance', fn () => $this->post(route('maintenance.store'), ['room_id' => $booking->room_id, 'issue_type' => 'كهرباء', 'description' => 'x', 'priority' => 'medium']));
        $this->step('complaint', fn () => $this->post(route('complaints.store'), ['title' => 't', 'subject' => 't', 'message' => 'm', 'description' => 'm']));
        $this->step('expense', fn () => $this->post(route('accounts.store'), ['type' => 'expense', 'title' => 't', 'amount' => 5, 'currency' => 'SYP', 'transaction_date' => now()->toDateString()]));
        $this->step('offer', fn () => $this->post(route('admin.offers.store'), ['title' => 't', 'discount_percentage' => 10, 'discount_type' => 'percentage', 'discount_value' => 10, 'start_date' => now()->toDateString(), 'end_date' => now()->addDays(5)->toDateString()]));
        $this->step('employee', fn () => $this->post(route('employees.store'), ['name' => 'e', 'email' => 'e@a.test', 'password' => 'password123', 'password_confirmation' => 'password123', 'role' => 'reception']));
        $this->step('support ticket', fn () => $this->post(route('admin.support.store'), ['subject' => 's', 'message' => 'm', 'priority' => 'medium', 'category' => 'technical', 'department' => 'technical']));
        foreach (['admin.dashboard', 'admin.reports', 'accounts.index', 'activity.index'] as $name) {
            if (\Route::has($name)) {
                $this->step($name, fn () => $this->get(route($name)));
            }
        }

        $this->assertSame([], $this->failures, implode("\n", $this->failures));
    }

    public function test_website_and_app_bookings(): void
    {
        $this->user('reception');
        $guest = $this->user('guest');

        $this->actingAs($guest);
        $this->step('hotel page', fn () => $this->get('/hotel/h'));
        $this->step('website booking', fn () => $this->post('/hotel/h/book', $this->dates() + ['room_id' => $this->room('1')->id, 'guest_name' => 'g', 'guest_phone' => '0999']));
        $this->step('my bookings', fn () => $this->get(route('guest.bookings')));
        $this->step('app booking', fn () => $this->actingAs($guest, 'sanctum')->postJson('/api/bookings', $this->dates() + ['hotel_id' => $this->hotel->id, 'room_id' => $this->room('2')->id, 'currency' => 'SYP']));
        $this->step('app my bookings', fn () => $this->getJson('/api/my-bookings'));

        $this->assertSame([], $this->failures, implode("\n", $this->failures));
        $this->assertSame(2, Booking::count());
        $this->assertEquals(200000, Booking::latest('id')->first()->total_price);
    }

    public function test_staff_app_booking_flow(): void
    {
        $admin = $this->user('hotel_admin');
        $this->actingAs($admin, 'sanctum');

        $this->step('booking', fn () => $this->postJson('/api/staff/bookings', $this->dates() + ['room_id' => $this->room('1')->id, 'guest_name' => 'c', 'currency' => 'SYP']));
        $booking = Booking::first();
        $this->assertNotNull($booking, implode("\n", $this->failures));
        $this->step('confirmed status check in', fn () => $this->postJson("/api/staff/bookings/{$booking->id}/check-in"));
        $this->step('check out', fn () => $this->postJson("/api/staff/bookings/{$booking->id}/check-out", ['payment_method' => 'cash']));
        foreach (['/api/staff/dashboard', '/api/staff/bookings', '/api/staff/rooms', '/api/staff/guests', '/api/staff/invoices'] as $url) {
            $this->step($url, fn () => $this->getJson($url));
        }

        $this->assertSame([], $this->failures, implode("\n", $this->failures));
    }
}
