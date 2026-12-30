<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Complaint;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Room;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ComplaintController extends Controller
{
    /**
     * Submit a new complaint or suggestion from mobile app or web guest.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'hotel_id' => 'required|exists:hotels,id',
            'title' => 'required|string|max:150',
            'message' => 'required|string|max:3000',
            'guest_name' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:30',
            'room_number' => 'nullable|string|max:50',
            'booking_id' => 'nullable|exists:bookings,id',
            'category' => 'nullable|string|max:50',
        ]);

        $user = $request->user('sanctum');
        $hotelId = (int) $validated['hotel_id'];
        $hotel = Hotel::findOrFail($hotelId);

        $guestId = null;
        if ($user) {
            // The phone number is typed by the user, so it cannot identify a guest record
            $guest = Guest::where('hotel_id', $hotelId)
                ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('email', $user->email))
                ->first();
            $guestId = $guest?->id;
        }

        $roomId = null;
        if (! empty($validated['room_number'])) {
            $room = Room::where('hotel_id', $hotelId)
                ->where('room_number', trim($validated['room_number']))
                ->first();
            $roomId = $room?->id;
        }

        // Prefix title with category if provided
        $title = $validated['title'];
        if (! empty($validated['category'])) {
            $categoryName = match ($validated['category']) {
                'service' => 'خدمة الغرف',
                'cleanliness' => 'النظافة',
                'maintenance' => 'صيانة',
                'reception' => 'الاستقبال',
                'suggestion' => 'اقتراح تحسين',
                default => $validated['category'],
            };
            $title = "[{$categoryName}] " . $title;
        }

        $owner = $user && Schema::hasColumn('complaints', 'user_id') ? ['user_id' => $user->id] : [];

        $complaint = Complaint::create($owner + [
            'hotel_id' => $hotelId,
            'guest_id' => $guestId,
            'booking_id' => $this->ownBookingId($user, $validated['booking_id'] ?? null, $hotelId),
            'room_id' => $roomId,
            'title' => $title,
            'message' => $validated['message'] . (! empty($validated['phone']) ? "\nهاتف للتواصل: " . $validated['phone'] : '') . (! empty($validated['guest_name']) ? " (النزيل: " . $validated['guest_name'] . ")" : ''),
            'status' => 'new',
        ]);

        // Send instant notification to reception and hotel staff
        $roomText = $roomId ? "في الغرفة {$validated['room_number']}" : "عامة";
        NotificationService::sendToRole(
            'reception',
            $hotelId,
            'شكوى / مقترح نزيل جديد',
            "وردت شكوى جديدة ({$title}) {$roomText}. يرجى المتابعة والرد.",
            'complaint',
            '⚠️',
            '/complaints'
        );

        NotificationService::sendToRole(
            'manager',
            $hotelId,
            'تنبيه شكوى نزيل',
            "وردت شكوى جديدة ({$title}) بفندق {$hotel->name}.",
            'complaint',
            '📢',
            '/complaints'
        );

        return response()->json([
            'status' => 'success',
            'message' => __('تم استلام شكواك / مقترحك بنجاح، وستتم متابعته والتواصل معك من قبل إدارة الفندق.'),
            'data' => [
                'id' => $complaint->id,
                'title' => $complaint->title,
                'status' => $complaint->status,
                'created_at' => $complaint->created_at->format('Y-m-d H:i'),
            ],
        ]);
    }

    /** A booking may only be attached by the guest who owns it */
    private function ownBookingId($user, $bookingId, int $hotelId): ?int
    {
        if (! $user || ! $bookingId) {
            return null;
        }

        return Booking::where('hotel_id', $hotelId)->whereKey($bookingId)
            ->where(fn ($q) => $q->where('created_by', $user->id)
                ->orWhereHas('guest', fn ($g) => $g->where('user_id', $user->id)))
            ->value('id');
    }

    /**
     * Get complaints submitted by current guest / user.
     */
    public function myComplaints(Request $request)
    {
        $user = $request->user('sanctum');
        if (! $user || ! Schema::hasColumn('complaints', 'user_id')) {
            return response()->json(['status' => 'success', 'data' => []]);
        }

        $query = Complaint::with(['hotel:id,name,province', 'room:id,room_number'])
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhereIn('guest_id', Guest::where('user_id', $user->id)->select('id'));
            })
            ->latest();

        $complaints = $query->take(30)->get()->map(function ($c) {
            $statusLabel = match ($c->status) {
                'closed' => __('تمت المعالجة'),
                'in_progress' => __('قيد المعالجة'),
                default => __('جديدة'),
            };

            return [
                'id' => $c->id,
                'hotel_id' => $c->hotel_id,
                'hotel_name' => $c->hotel?->name ?? __('فندق'),
                'title' => $c->title,
                'message' => $c->message,
                'status' => $c->status,
                'status_label' => $statusLabel,
                'response' => $c->response,
                'room_number' => $c->room?->room_number,
                'created_at' => $c->created_at->format('Y-m-d H:i'),
                'time_ago' => $c->created_at->diffForHumans(),
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $complaints,
        ]);
    }
}

