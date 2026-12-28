<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * يرفع الحظر الدائم الذي أنشأه النظام تلقائياً بالخطأ. الحظر اليدوي يبقى.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('blocked_ips')) {
            return;
        }

        DB::table('blocked_ips')
            ->whereNull('blocked_until')
            ->where(function ($q) {
                $q->where('reason', 'like', 'Brute force attack on user account:%')
                    ->orWhere('reason', 'like', 'Replay attack detected:%')
                    ->orWhere('reason', 'like', 'Repeated failed verification attempts%')
                    ->orWhere('reason', 'like', 'محرك الاستجابة التلقائي:%SQL Injection%');
            })
            ->update(['blocked_until' => now(), 'violations_count' => 0]);
    }

    public function down(): void
    {
    }
};
