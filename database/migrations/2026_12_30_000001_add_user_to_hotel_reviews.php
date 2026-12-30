<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hotel_reviews') && ! Schema::hasColumn('hotel_reviews', 'user_id')) {
            Schema::table('hotel_reviews', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->nullable()->after('hotel_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('hotel_reviews', 'user_id')) {
            Schema::table('hotel_reviews', function (Blueprint $table) {
                $table->dropIndex(['user_id']);
                $table->dropColumn('user_id');
            });
        }
    }
};
