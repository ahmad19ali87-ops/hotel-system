<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HotelReview extends Model
{
    protected $fillable = ['hotel_id', 'user_id', 'guest_name', 'rating', 'comment', 'hotel_reply', 'replied_at'];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'replied_at' => 'datetime',
        ];
    }

    /** Only a guest account that really stayed at the hotel may rate it */
    public static function mayReview(?User $user, Hotel $hotel): bool
    {
        if (! $user || $user->role !== 'guest') {
            return false;
        }

        return Booking::where('hotel_id', $hotel->id)
            ->whereIn('status', ['checked_in', 'checked_out'])
            ->where(function ($q) use ($user) {
                // The email match covers stays that reception registered for a walk-in guest
                $q->where('created_by', $user->id)
                    ->orWhereHas('guest', function ($g) use ($user) {
                        $g->where('user_id', $user->id);
                        if ($user->is_verified) {
                            $g->orWhere('email', $user->email);
                        }
                    });
            })
            ->exists();
    }

    public function hotel()
    {
        return $this->belongsTo(Hotel::class);
    }
}