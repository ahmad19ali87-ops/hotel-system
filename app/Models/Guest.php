<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Guest extends Model
{
    protected $fillable = [
        'hotel_id',
        'user_id',
        'name',
        'first_name',
        'father_name',
        'last_name',
        'nationality',
        'birth_date',
        'id_type',
        'id_number',
        'phone',
        'email',
        'national_id',
        'address',
        'notes',
        'attachments',
    ];

    public function getAttachmentsListAttribute(): array
    {
        return \App\Services\IdentityDocumentService::listFor($this->attachments, 'documents.guest', $this->id);
    }

    public function getFullNameAttribute(): string
    {
        if ($this->first_name || $this->last_name) {
            return trim("{$this->first_name} {$this->father_name} {$this->last_name}");
        }
        return $this->name ?? '—';
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function companionBookings()
    {
        return $this->belongsToMany(Booking::class, 'booking_guest')->withTimestamps();
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function hotel()
    {
        return $this->belongsTo(Hotel::class, 'hotel_id');
    }

    public function messages()
    {
        return $this->hasMany(Message::class, 'guest_id');
    }
}




