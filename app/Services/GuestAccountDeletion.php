<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Booking;
use App\Models\Complaint;
use App\Models\Guest;
use App\Models\HotelReview;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * حذف حساب النزيل بطلبه (شرط Google Play).
 * تُحذف بيانات الحساب، وتبقى سجلات الإقامة والفواتير لدى الفندق دون ارتباط بالحساب.
 */
class GuestAccountDeletion
{
    /** Throws when the account may not be deleted now */
    public static function assertAllowed(User $user): void
    {
        if ($user->role !== 'guest') {
            throw ValidationException::withMessages([
                'account' => __('حذف الحساب من هنا متاح لحسابات النزلاء فقط.'),
            ]);
        }

        if (self::bookingsOf($user)->where('status', 'checked_in')->exists()) {
            throw ValidationException::withMessages([
                'account' => __('لا يمكن حذف الحساب أثناء إقامة جارية. يرجى المحاولة بعد تسجيل المغادرة.'),
            ]);
        }
    }

    private static function bookingsOf(User $user): Builder
    {
        return Booking::where(function ($q) use ($user) {
            $q->where('created_by', $user->id)
                ->orWhereHas('guest', fn ($g) => $g->where('user_id', $user->id));
        });
    }

    public static function delete(User $user): void
    {
        self::assertAllowed($user);
        $bookings = self::bookingsOf($user);

        $documents = IdentityDocumentService::paths($user->attachments);

        DB::transaction(function () use ($user, $bookings, &$documents) {
            // Saved one by one so the room availability follows each cancellation
            (clone $bookings)->whereIn('status', ['pending', 'confirmed'])
                ->whereDate('check_out', '>=', today())
                ->get()
                ->each(fn (Booking $booking) => $booking->update(['status' => 'cancelled']));

            Complaint::where('user_id', $user->id)->delete();

            foreach (Guest::where('user_id', $user->id)->get() as $guest) {
                if ($guest->bookings()->exists()) {
                    $guest->user_id = null;
                    $guest->save();
                } else {
                    $documents = array_merge($documents, IdentityDocumentService::paths($guest->attachments));
                    $guest->delete();
                }
            }

            Message::where('sender_id', $user->id)->orWhere('receiver_id', $user->id)->delete();
            HotelReview::where('user_id', $user->id)->delete();
            AppNotification::where('user_id', $user->id)->delete();
            $user->tokens()->delete();

            foreach (['password_reset_tokens' => ['email', $user->email], 'sessions' => ['user_id', $user->id]] as $table => [$column, $value]) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where($column, $value)->delete();
                }
            }

            $user->delete();
        });

        // Files go only after the records are really gone
        if ($user->avatar && ! str_starts_with($user->avatar, 'http')) {
            Storage::disk('public')->delete($user->avatar);
        }
        foreach (array_unique($documents) as $path) {
            IdentityDocumentService::deleteIfUnused($path);
        }
    }
}
