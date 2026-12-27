<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $fillable = [
        'hotel_id',
        'booking_id',
        'room_id',
        'nights',
        'nightly_rate',
        'amount',
        'service_amount',
        'service_description',
        'tax',
        'tax_name',
        'tax_rate',
      'discount',
       'invoice_number',
        'total',
        'currency',
        'status',
        'pdf_path',
    ];

    protected $appends = ['public_url'];

    /**
     * Shareable link; the signature stops anyone from guessing other invoices.
     */
    public function publicUrl(): ?string
    {
        $slug = $this->relationLoaded('hotel') ? $this->hotel?->slug : $this->hotel()->value('slug');
        if (! $slug || ! $this->exists) {
            return null;
        }

        return url(\Illuminate\Support\Facades\URL::signedRoute('invoice.by-hotel', [
            'hotelSlug' => $slug,
            'invoice' => $this->invoice_number ?: $this->id,
        ], null, false));
    }

    public function getPublicUrlAttribute(): ?string
    {
        return $this->publicUrl();
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function room()
    {
        return $this->belongsTo(Room::class);
    }
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($invoice) {
            if (empty($invoice->invoice_number)) {
                $date = now()->format('Y-m-d');
                $nextNumber = ((int) Invoice::max('id')) + 1;
                $invoice->invoice_number = "HOTEL-$date-$nextNumber";
            }
        });
    }
public function payments()
{
    return $this->hasMany(Payment::class);
}

public function accountEntry()
{
    return $this->hasOne(Account::class);
}
public function hotel()
{
    return $this->belongsTo(Hotel::class);
}

}
