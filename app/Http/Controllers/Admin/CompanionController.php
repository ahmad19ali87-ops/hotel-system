<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Guest;
use Illuminate\Http\Request;

/** مرافقو الغرفة من الموقع. */
class CompanionController extends Controller
{
    private const MAX = 20;

    public function store(Request $request, Booking $booking)
    {
        $this->ensureEditable($booking);

        $validated = $request->validate([
            'guest_id' => ['nullable', 'integer'],
            'name' => ['required_without:guest_id', 'nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'id_number' => ['nullable', 'string', 'max:100'],
        ]);

        if ($booking->companions()->count() >= self::MAX) {
            return $this->back($booking)->withErrors(__('وصلت الغرفة إلى الحد الأقصى من المرافقين.'));
        }

        $guest = ! empty($validated['guest_id'])
            ? Guest::where('hotel_id', $booking->hotel_id)->findOrFail($validated['guest_id'])
            : Guest::create([
                'hotel_id' => $booking->hotel_id,
                'name' => $validated['name'],
                'phone' => $validated['phone'] ?? null,
                'id_number' => $validated['id_number'] ?? null,
                'national_id' => $validated['id_number'] ?? null,
            ]);

        if ((int) $guest->id === (int) $booking->guest_id) {
            return $this->back($booking)->withErrors(__('هذا هو النزيل الأساسي للحجز.'));
        }

        $booking->companions()->syncWithoutDetaching([$guest->id]);

        return $this->back($booking)->with('status', __('تمت إضافة المرافق إلى الغرفة.'));
    }

    public function destroy(Booking $booking, Guest $guest)
    {
        $this->ensureEditable($booking);
        $booking->companions()->detach($guest->id);

        return $this->back($booking)->with('status', __('تمت إزالة المرافق من الغرفة.'));
    }

    private function ensureEditable(Booking $booking): void
    {
        $user = auth()->user();
        abort_unless((int) $booking->hotel_id === (int) $user->hotel_id, 404);
        abort_if($user->role === 'hotel_owner', 403, 'صلاحيات مالك الفندق مخصصة للمعاينة والاطلاع فقط.');
        abort_if(in_array($booking->status, ['cancelled', 'checked_out'], true), 422, 'لا يمكن تعديل مرافقي حجز منتهٍ أو ملغى.');
    }

    private function back(Booking $booking)
    {
        return redirect()->to(route('bookings.edit', $booking) . '#companions');
    }
}
