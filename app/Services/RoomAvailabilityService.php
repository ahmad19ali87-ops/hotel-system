<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Room;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * توفر الغرف حسب تواريخ الحجوزات.
 *
 * حالة الغرفة (status) تصف وضعها اليوم فقط، أما إمكانية الحجز لفترة ما
 * فتحددها الحجوزات المتداخلة مع تلك الفترة.
 */
class RoomAvailabilityService
{
    /** الحجوزات التي تشغل الغرفة (الملغاة والمغادرة لا تشغلها) */
    public const HOLDING = ['pending', 'confirmed', 'checked_in'];

    /** حالات يضبطها الموظف يدوياً وتمنع الحجز حتى يغيرها */
    public const BLOCKED = ['maintenance', 'reserved'];

    /**
     * الحجوزات المتداخلة مع الفترة. يوم المغادرة لا يُحسب: يمكن لنزيل أن يغادر
     * ويصل آخر في اليوم نفسه. والنزيل المقيم الذي تأخر يبقى شاغلاً للغرفة اليوم.
     */
    public static function overlapping(Builder|\Illuminate\Database\Eloquent\Relations\Relation $query, $checkIn, $checkOut)
    {
        $from = Carbon::parse($checkIn)->toDateString();
        $to = Carbon::parse($checkOut)->toDateString();
        $today = now()->toDateString();

        return $query->whereIn('status', self::HOLDING)
            ->whereDate('check_in', '<', $to)
            ->where(function ($q) use ($from, $today) {
                $q->whereDate('check_out', '>', $from);
                if ($from <= $today) {
                    $q->orWhere('status', 'checked_in');
                }
            });
    }

    /** يقيّد استعلام الغرف بالغرف الممكن حجزها للفترة */
    public static function freeRooms($rooms, $checkIn, $checkOut)
    {
        return $rooms->whereNotIn('status', self::BLOCKED)
            ->whereDoesntHave('bookings', fn ($q) => self::overlapping($q, $checkIn, $checkOut));
    }

    /** يرفض العملية برسالة واضحة إذا كانت الغرفة غير متاحة للفترة */
    public static function assertFree(Room $room, $checkIn, $checkOut, ?int $ignoreBookingId = null): void
    {
        if (in_array($room->status, self::BLOCKED, true)) {
            throw ValidationException::withMessages([
                'room_id' => __('الغرفة :p1 خارج الخدمة حالياً (صيانة أو محجوزة إدارياً).', ['p1' => $room->room_number]),
            ]);
        }

        $clash = self::overlapping(Booking::where('room_id', $room->id), $checkIn, $checkOut)
            ->when($ignoreBookingId, fn ($q) => $q->where('id', '!=', $ignoreBookingId))
            ->orderBy('check_in')
            ->first();

        if ($clash) {
            throw ValidationException::withMessages([
                'room_id' => __('الغرفة :p1 محجوزة من :p2 إلى :p3 (حجز رقم :p4). اختر تواريخ أو غرفة أخرى.', [
                    'p1' => $room->room_number,
                    'p2' => Carbon::parse($clash->check_in)->toDateString(),
                    'p3' => Carbon::parse($clash->check_out)->toDateString(),
                    'p4' => $clash->id,
                ]),
            ]);
        }
    }

    /** لا يمكن تسكين نزيل في غرفة ما زال فيها نزيل آخر */
    public static function assertVacant(Room $room, ?int $ignoreBookingId = null): void
    {
        $occupied = Booking::where('room_id', $room->id)
            ->where('status', 'checked_in')
            ->when($ignoreBookingId, fn ($q) => $q->where('id', '!=', $ignoreBookingId))
            ->exists();

        if ($occupied) {
            throw ValidationException::withMessages([
                'room_id' => __('الغرفة :p1 مشغولة حالياً بنزيل آخر.', ['p1' => $room->room_number]),
            ]);
        }
    }

    public static function hasBookingToday(Room $room): bool
    {
        $today = now();

        return Booking::where('room_id', $room->id)
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereDate('check_in', '<=', $today->toDateString())
            ->whereDate('check_out', '>', $today->toDateString())
            ->exists();
    }

    /** يعيد حساب حالة الغرفة من حجوزاتها */
    public static function sync(?int $roomId): void
    {
        $room = $roomId ? Room::find($roomId) : null;
        if (! $room || in_array($room->status, self::BLOCKED, true)) {
            return;
        }

        if (Booking::where('room_id', $room->id)->where('status', 'checked_in')->exists()) {
            $status = 'occupied';
        } elseif ($room->needs_cleaning || $room->status === 'cleaning') {
            $status = 'cleaning';
        } else {
            $status = self::hasBookingToday($room) ? 'booked' : 'available';
        }

        if ($room->status !== $status) {
            Room::whereKey($room->id)->update(['status' => $status]);
        }
    }

    /**
     * ما يتغير بمرور الأيام فقط: غرفة حجزها يبدأ اليوم تصير «محجوزة»،
     * وغرفة انتهى حجزها دون وصول النزيل تعود «متاحة».
     */
    public static function syncDaily(): void
    {
        Room::whereIn('status', ['available', 'booked'])->pluck('id')->each(fn ($id) => self::sync($id));
    }
}
