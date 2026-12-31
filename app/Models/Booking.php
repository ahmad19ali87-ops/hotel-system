<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Booking extends Model
{
    protected $fillable = [
        'hotel_id', 'room_id', 'guest_id', 'created_by',
        'guest_name', 'guest_phone',
        'check_in', 'check_out',
        'actual_check_in_at', 'actual_check_out_at',
        'total_price', 'total_price_usd', 'currency', 'status'
    ];

    protected $casts = [
        'actual_check_in_at' => 'datetime',
        'actual_check_out_at' => 'datetime',
    ];


    protected static function booted(): void
    {
        // اسم وهاتف النزيل يُنسخان من سجله عند إنشاء الحجز
        static::creating(function (Booking $booking) {
            if ($booking->guest_id && (! $booking->guest_name || ! $booking->guest_phone)
                && Schema::hasColumn($booking->getTable(), 'guest_name')) {
                $guest = Guest::find($booking->guest_id);
                $booking->guest_name = $booking->guest_name ?: $guest?->name;
                $booking->guest_phone = $booking->guest_phone ?: $guest?->phone;
            }
        });

        // حالة الغرفة تتبع حجوزاتها مهما كان مصدر التعديل (ويب، تطبيق، استقبال)
        static::saved(function (Booking $booking) {
            if ($booking->wasRecentlyCreated || $booking->wasChanged(['status', 'room_id', 'check_in', 'check_out'])) {
                \App\Services\RoomAvailabilityService::sync((int) $booking->room_id);
                if ($booking->wasChanged('room_id')) {
                    \App\Services\RoomAvailabilityService::sync((int) $booking->getPrevious()['room_id'] ?? 0);
                }
            }
        });
        static::deleted(fn (Booking $booking) => \App\Services\RoomAvailabilityService::sync((int) $booking->room_id));
    }

    public function room()
    {
        return $this->belongsTo(Room::class);
    }
public function guest()
{
    return $this->belongsTo(Guest::class);
}

    /** المرافقون في الغرفة (غير صاحب الحجز). */
    public function companions()
    {
        return $this->belongsToMany(Guest::class, 'booking_guest')->withTimestamps();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function hotel()
    {
        return $this->belongsTo(Hotel::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }


}
