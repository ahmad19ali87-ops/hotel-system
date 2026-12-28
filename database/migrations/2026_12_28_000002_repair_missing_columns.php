<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Columns and tables the code uses but no earlier migration created,
 * so a fresh install crashed. Safe on a database that already has them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $string = fn (string $name) => fn (Blueprint $t) => $t->string($name)->nullable();
        $price = fn (string $name) => fn (Blueprint $t) => $t->decimal($name, 14, 2)->nullable();

        $columns = [
            'hotels' => [
                'city' => $string('city'),
                'featured_image' => fn (Blueprint $t) => $t->text('featured_image')->nullable(),
                'base_currency' => $string('base_currency'),
                'status' => fn (Blueprint $t) => $t->string('status')->default('active'),
                'min_price_syp' => $price('min_price_syp'),
                'min_price_usd' => $price('min_price_usd'),
                'rating' => fn (Blueprint $t) => $t->decimal('rating', 3, 1)->nullable(),
                'features' => fn (Blueprint $t) => $t->text('features')->nullable(),
            ],
            'room_types' => [
                'code' => $string('code'),
                'capacity' => fn (Blueprint $t) => $t->unsignedInteger('capacity')->default(1),
                'base_price' => $price('base_price'),
            ],
            'rooms' => [
                'price_syp' => $price('price_syp'),
                'floor' => fn (Blueprint $t) => $t->integer('floor')->nullable(),
            ],
            'bookings' => [
                'guest_id' => fn (Blueprint $t) => $t->unsignedBigInteger('guest_id')->nullable()->index(),
                'booking_number' => fn (Blueprint $t) => $t->string('booking_number')->nullable()->index(),
            ],
            'guests' => [
                'passport_number' => fn (Blueprint $t) => $t->string('passport_number')->nullable(),
            ],
            'invoices' => [
                'discount' => fn (Blueprint $t) => $t->decimal('discount', 12, 2)->default(0),
            ],
        ];

        foreach ($columns as $table => $definitions) {
            foreach ($definitions as $column => $add) {
                if (! Schema::hasColumn($table, $column)) {
                    Schema::table($table, $add);
                }
            }
        }

        if (! Schema::hasTable('cleaning_logs')) {
            Schema::create('cleaning_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('hotel_id')->nullable()->index();
                $table->unsignedBigInteger('room_id')->index();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamp('cleaned_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // These may predate this migration on existing installs, so nothing is dropped.
    }
};
