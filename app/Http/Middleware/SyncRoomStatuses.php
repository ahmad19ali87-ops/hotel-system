<?php

namespace App\Http\Middleware;

use App\Services\RoomAvailabilityService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** تحديث حالة الغرف مع أول طلب في كل يوم، دون الحاجة إلى cron */
class SyncRoomStatuses
{
    public function handle(Request $request, Closure $next)
    {
        $key = 'rooms-synced:' . now()->toDateString();

        if (Cache::add($key, true, now()->addDay())) {
            try {
                RoomAvailabilityService::syncDaily();
            } catch (\Throwable $e) {
                Cache::forget($key);
                report($e);
            }
        }

        return $next($request);
    }
}
