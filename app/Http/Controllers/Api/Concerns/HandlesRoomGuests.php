<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\Booking;
use App\Models\Guest;
use App\Models\User;
use App\Services\IdentityDocumentService;
use Illuminate\Http\Request;

/**
 * مرافقو الغرفة ووثائق النزيل وطباعة بطاقته (تطبيق الكمبيوتر).
 */
trait HandlesRoomGuests
{
    private const MAX_DOCUMENTS = 10;

    public function bookingGuests(Request $request, $id)
    {
        $user = $this->checkStaffAccess($request);
        $booking = Booking::where('hotel_id', $user->hotel_id)->with(['guest', 'companions', 'room'])->findOrFail($id);

        return $this->bookingGuestsResponse($booking);
    }

    public function addBookingGuest(Request $request, $id)
    {
        $user = $this->checkStaffAccess($request);
        $booking = $this->editableBooking($user, $id);
        $request->validate(['guest_id' => ['required', 'integer']]);

        $guest = Guest::where('hotel_id', $user->hotel_id)->findOrFail($request->integer('guest_id'));

        abort_if((int) $guest->id === (int) $booking->guest_id, 422, 'هذا هو النزيل الأساسي للحجز.');
        abort_if($booking->companions()->count() >= 20, 422, 'وصلت الغرفة إلى الحد الأقصى من المرافقين.');

        $booking->companions()->syncWithoutDetaching([$guest->id]);

        return $this->bookingGuestsResponse($booking->load(['guest', 'companions', 'room']), 'تمت إضافة المرافق إلى الغرفة.');
    }

    public function removeBookingGuest(Request $request, $id, $guestId)
    {
        $user = $this->checkStaffAccess($request);
        $booking = $this->editableBooking($user, $id);
        $booking->companions()->detach((int) $guestId);

        return $this->bookingGuestsResponse($booking->load(['guest', 'companions', 'room']), 'تمت إزالة المرافق من الغرفة.');
    }

    public function guestProfile(Request $request, $id)
    {
        [, $guest] = $this->ownGuest($request, $id);

        return $this->guestProfileResponse($guest);
    }

    public function uploadGuestDocuments(Request $request, $id)
    {
        [, $guest] = $this->ownGuest($request, $id);
        $request->validate([
            'attachments' => ['required', 'array', 'max:' . self::MAX_DOCUMENTS],
            'attachments.*' => ['file', 'mimes:jpeg,png,jpg,webp,pdf', 'max:8192'],
        ]);

        $paths = IdentityDocumentService::paths($guest->attachments);
        abort_if(
            count($paths) + count($request->file('attachments')) > self::MAX_DOCUMENTS,
            422,
            'الحد الأقصى ' . self::MAX_DOCUMENTS . ' ملفات لكل نزيل.'
        );

        $added = [];
        foreach ($request->file('attachments') as $file) {
            $stored = $file->store(IdentityDocumentService::location(IdentityDocumentService::DIRECTORY), IdentityDocumentService::DISK);
            $added[] = IdentityDocumentService::DIRECTORY . '/' . basename($stored);
        }

        $this->saveDocuments($guest, array_merge($paths, $added), $added, []);

        return $this->guestProfileResponse($guest, 'تم رفع الملفات.');
    }

    public function guestDocument(Request $request, $id, string $file)
    {
        [, $guest] = $this->ownGuest($request, $id);

        foreach (IdentityDocumentService::paths($guest->attachments) as $path) {
            if (basename($path) === $file && ($absolute = IdentityDocumentService::absolutePath($path))) {
                return response()->file($absolute, [
                    'Cache-Control' => 'private, no-store',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }
        }

        abort(404);
    }

    public function deleteGuestDocument(Request $request, $id, string $file)
    {
        [, $guest] = $this->ownGuest($request, $id);

        $paths = IdentityDocumentService::paths($guest->attachments);
        $removed = array_values(array_filter($paths, fn ($p) => basename($p) === $file));
        abort_if($removed === [], 404);

        $this->saveDocuments($guest, array_values(array_diff($paths, $removed)), [], $removed);

        foreach ($removed as $path) {
            IdentityDocumentService::deleteIfUnused($path);
        }

        return $this->guestProfileResponse($guest, 'تم حذف الملف.');
    }

    /** بطاقة النزيل وسجل إقاماته كصفحة HTML مستقلة للطباعة. */
    public function printGuest(Request $request, $id)
    {
        [$user, $guest] = $this->ownGuest($request, $id);

        $images = [];
        if ($request->boolean('documents')) {
            $budget = 20 * 1024 * 1024;
            foreach (IdentityDocumentService::paths($guest->attachments) as $path) {
                $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp']
                    [strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
                $absolute = $mime ? IdentityDocumentService::absolutePath($path) : null;
                if ($absolute && ($size = filesize($absolute)) <= $budget) {
                    $budget -= $size;
                    $images[] = "data:{$mime};base64," . base64_encode(file_get_contents($absolute));
                }
            }
        }

        return response()->view('staff.guest-print', [
            'guest' => $guest,
            'hotel' => $user->hotel,
            'stays' => $this->staysFor($guest),
            'images' => $images,
            'en' => $request->query('lang') === 'en',
        ])->header('Cache-Control', 'private, no-store');
    }

    private function editableBooking(User $user, $id): Booking
    {
        abort_if($user->isHotelOwner(), 403, 'صلاحية مالك الفندق للمعاينة فقط.');
        $booking = Booking::where('hotel_id', $user->hotel_id)->findOrFail($id);
        abort_if(in_array($booking->status, ['cancelled', 'checked_out'], true), 422, 'لا يمكن تعديل مرافقي حجز منتهٍ أو ملغى.');

        return $booking;
    }

    /** وثائق الهوية لا تُعرض لمالك الفندق (كما في الموقع). */
    private function ownGuest(Request $request, $id): array
    {
        $user = $this->checkStaffAccess($request);
        abort_if($user->isHotelOwner(), 403, 'صلاحية مالك الفندق لا تشمل وثائق النزلاء.');

        return [$user, Guest::where('hotel_id', $user->hotel_id)->findOrFail($id)];
    }

    private function saveDocuments(Guest $guest, array $paths, array $added, array $removed): void
    {
        $encode = fn (array $items) => $items ? json_encode(array_values($items), JSON_UNESCAPED_SLASHES) : null;
        $guest->update(['attachments' => $encode($paths)]);

        // حساب النزيل المرتبط يرى نفس الوثائق دون فقدان ما رفعه بنفسه
        if ($guest->user_id && ($account = User::where('role', 'guest')->find($guest->user_id))) {
            $own = IdentityDocumentService::paths($account->attachments);
            $account->update(['attachments' => $encode(array_unique(array_diff(array_merge($own, $added), $removed)))]);
        }
    }

    private function bookingGuestsResponse(Booking $booking, ?string $message = null)
    {
        $brief = fn (?Guest $g) => $g ? [
            'id' => $g->id,
            'name' => $g->name,
            'phone' => $g->phone,
            'id_number' => $g->id_number ?: $g->national_id,
            'nationality' => $g->nationality,
        ] : null;

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'booking_id' => $booking->id,
            'booking_status' => $booking->status,
            'room_number' => $booking->room?->room_number,
            'primary' => $brief($booking->guest),
            'companions' => $booking->companions->map($brief)->values(),
        ]);
    }

    private function guestProfileResponse(Guest $guest, ?string $message = null)
    {
        $guest = $guest->fresh();

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'guest' => $guest,
            'documents' => array_map(fn (string $path) => [
                'name' => basename($path),
                'type' => strtolower(pathinfo($path, PATHINFO_EXTENSION)),
            ], IdentityDocumentService::paths($guest->attachments)),
        ]);
    }
}
