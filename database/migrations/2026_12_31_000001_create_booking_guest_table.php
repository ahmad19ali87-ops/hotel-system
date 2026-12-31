<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // المرافقون في الغرفة. النزيل الأساسي (صاحب الفاتورة) يبقى في bookings.guest_id
        Schema::create('booking_guest', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guest_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['booking_id', 'guest_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_guest');
    }
};
