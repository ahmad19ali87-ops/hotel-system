<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Account;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Room;
use App\Services\RoomAvailabilityService;
use App\Models\DeletionLog;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\InvoicePdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function index()
    {
        $bookings = Booking::where('hotel_id', $this->hotelId())
            ->with(['room', 'guest', 'creator', 'companions'])
            ->latest()
            ->get();

        return view('admin.bookings.index', compact('bookings'));
    }

    public function create()
    {
        // كل الغرف العاملة: التوفر يُفحص على التواريخ المختارة عند الحفظ
        $rooms = Room::where('hotel_id', $this->hotelId())
            ->whereNotIn('status', RoomAvailabilityService::BLOCKED)
            ->orderBy('room_number')
            ->get();

        return view('admin.bookings.create', compact('rooms'));
    }

    public function store(Request $request)
    {
        $hotelId = $this->hotelId();
        $validated = $request->validate([
            'room_id' => ['required', 'integer', Rule::exists('rooms', 'id')->where('hotel_id', $hotelId)],
            'guest_name' => ['required', 'string', 'max:255'],
            'guest_phone' => ['nullable', 'string', 'max:40'],
            'guest_email' => ['nullable', 'email', 'max:255'],
            'check_in' => ['required', 'date', 'after_or_equal:today'],
            'check_out' => ['required', 'date', 'after:check_in'],
            'currency' => ['nullable', 'string', 'in:SYP,USD'],
        ]);

        DB::transaction(function () use ($hotelId, $validated) {
            $room = Room::where('hotel_id', $hotelId)
                ->whereKey($validated['room_id'])
                ->lockForUpdate()
                ->firstOrFail();
            RoomAvailabilityService::assertFree($room, $validated['check_in'], $validated['check_out']);

            $guest = Guest::create([
                'hotel_id' => $hotelId,
                'name' => $validated['guest_name'],
                'phone' => $validated['guest_phone'] ?? null,
                'email' => $validated['guest_email'] ?? null,
            ]);

            if (!empty($guest->email)) {
                \App\Services\GuestStayNotificationService::ensureUserForGuest($guest);
            }

            $currency = $validated['currency'] ?? 'SYP';
            $days = max(1, now()->parse($validated['check_in'])->diffInDays($validated['check_out']));
            $totalPriceSYP = (float)$room->price * $days;
            $totalPriceUSD = (float)($room->price_usd ?? 0) * $days;
            $totalPrice = ($currency === 'USD' && $totalPriceUSD > 0) ? $totalPriceUSD : $totalPriceSYP;

            Booking::create([
                'hotel_id' => $hotelId,
                'room_id' => $room->id,
                'guest_id' => $guest->id,
                'created_by' => auth()->id(),
                'check_in' => $validated['check_in'],
                'check_out' => $validated['check_out'],
                'currency' => $currency,
                'total_price' => $totalPrice,
                'total_price_usd' => $totalPriceUSD,
                'status' => 'confirmed',
            ]);
        });

        return redirect()->route('bookings.index')->with('status', 'تم إنشاء وتأكيد الحجز بنجاح.');
    }

    public function edit(Request $request, Booking $booking)
    {
        $this->ensureBookingBelongsToHotel($booking);
        $rooms = Room::where('hotel_id', $this->hotelId())->orderBy('room_number')->get();

        $booking->load('companions');
        $matches = collect();
        if ($request->filled('companion_q')) {
            $q = trim((string) $request->query('companion_q'));
            $matches = Guest::where('hotel_id', $booking->hotel_id)
                ->whereKeyNot($booking->companions->modelKeys())
                ->whereKeyNot($booking->guest_id)
                ->where(function ($sub) use ($q) {
                    foreach (['name', 'first_name', 'father_name', 'last_name', 'phone', 'email', 'id_number', 'national_id'] as $column) {
                        $sub->orWhere($column, 'like', "%{$q}%");
                    }
                })
                ->latest('id')->limit(20)->get();
        }

        return view('admin.bookings.edit', compact('booking', 'rooms', 'matches'));
    }

    public function update(Request $request, Booking $booking)
    {
        $this->ensureBookingBelongsToHotel($booking);
        $hotelId = $this->hotelId();
        $validated = $request->validate([
            'room_id' => ['required', 'integer', Rule::exists('rooms', 'id')->where('hotel_id', $hotelId)],
            'guest_name' => ['required', 'string', 'max:255'],
            'guest_phone' => ['nullable', 'string', 'max:40'],
            'guest_email' => ['nullable', 'email', 'max:255'],
            'check_in' => ['required', 'date'],
            'check_out' => ['required', 'date', 'after:check_in'],
            'currency' => ['nullable', 'string', 'in:SYP,USD'],
            'status' => ['required', Rule::in(['pending', 'confirmed', 'checked_in', 'checked_out', 'cancelled'])],
        ]);

        $oldStatus = $booking->status;

        DB::transaction(function () use ($booking, $validated, $hotelId) {
            $room = Room::where('hotel_id', $hotelId)->whereKey($validated['room_id'])->lockForUpdate()->firstOrFail();
            // لا يُفحص التوفر إلا إذا تغيرت الغرفة أو التواريخ
            if (in_array($validated['status'], RoomAvailabilityService::HOLDING, true)
                && ((int) $booking->room_id !== (int) $room->id
                    || substr((string) $booking->check_in, 0, 10) !== substr($validated['check_in'], 0, 10)
                    || substr((string) $booking->check_out, 0, 10) !== substr($validated['check_out'], 0, 10))) {
                RoomAvailabilityService::assertFree($room, $validated['check_in'], $validated['check_out'], $booking->id);
            }
            if ($validated['status'] === 'checked_in' && $booking->status !== 'checked_in') {
                RoomAvailabilityService::assertVacant($room, $booking->id);
            }
            $guest = $booking->guest;
            if (! $guest) {
                $guest = new Guest(['hotel_id' => $hotelId]);
            }
            $guest->fill([
                'name' => $validated['guest_name'],
                'phone' => $validated['guest_phone'] ?? null,
                'email' => $validated['guest_email'] ?? $guest->email,
            ]);
            $guest->hotel_id = $hotelId;
            $guest->save();

            if (!empty($guest->email)) {
                \App\Services\GuestStayNotificationService::ensureUserForGuest($guest);
            }

            $currency = $validated['currency'] ?? ($booking->currency ?: 'SYP');
            $days = max(1, now()->parse($validated['check_in'])->diffInDays($validated['check_out']));
            $totalPriceSYP = (float)$room->price * $days;
            $totalPriceUSD = (float)($room->price_usd ?? 0) * $days;
            $totalPrice = ($currency === 'USD' && $totalPriceUSD > 0) ? $totalPriceUSD : $totalPriceSYP;

            $booking->update([
                'room_id' => $room->id,
                'guest_id' => $guest->id,
                'check_in' => $validated['check_in'],
                'check_out' => $validated['check_out'],
                'currency' => $currency,
                'total_price' => $totalPrice,
                'total_price_usd' => $totalPriceUSD,
                'status' => $validated['status'],
            ]);
        });

        if ($oldStatus !== 'checked_in' && $validated['status'] === 'checked_in') {
            \App\Services\GuestStayNotificationService::sendCheckInEmail($booking);
        } elseif ($oldStatus !== 'checked_out' && $validated['status'] === 'checked_out') {
            \App\Services\GuestStayNotificationService::sendCheckOutEmail($booking);
        }

        return redirect()->route('bookings.index')->with('status', 'تم تحديث بيانات الحجز بنجاح.');
    }

    public function confirm(Request $request, Booking $booking)
    {
        $this->ensureBookingBelongsToHotel($booking);
        $validated = $request->validate([
            'currency' => ['required', 'string', 'in:SYP,USD'],
        ]);

        $booking->loadMissing(['room', 'hotel', 'guest.user']);
        $room = $booking->room;
        $nights = max(1, (int) \Carbon\Carbon::parse($booking->check_in)->diffInDays(\Carbon\Carbon::parse($booking->check_out)));

        $currency = $validated['currency'];
        $totalUSD = (float)($room?->price_usd ?? 0) * $nights;
        $totalSYP = (float)($room?->price ?? 0) * $nights;
        $total = ($currency === 'USD') ? $totalUSD : $totalSYP;

        $booking->update([
            'currency' => $currency,
            'total_price' => $total,
            'total_price_usd' => $totalUSD,
            'status' => 'confirmed',
        ]);

        $currencyLabel = ($currency === 'USD') ? 'دولار أمريكي ($ USD)' : 'ليرة سورية (ل.س)';

        // إشعار تأكيد الحجز للنزيل
        $guestUser = $booking->guest?->user;
        if (!$guestUser && $booking->created_by) {
            $creator = User::find($booking->created_by);
            if ($creator && $creator->role === 'guest') {
                $guestUser = $creator;
            }
        }
        if ($guestUser) {
            NotificationService::sendToUser(
                $guestUser,
                'تأكيد حجزك الفندقي بنجاح',
                "تم تأكيد حجزك رقم #{$booking->id} في فندق " . ($booking->hotel?->name ?? 'الفندق') . ". عملة الحساب المعتمدة: {$currencyLabel}.",
                'booking_confirmed',
                'fas fa-calendar-check',
                route('guest.bookings'),
                $booking->hotel_id,
                ['booking_id' => $booking->id]
            );
        }

        return redirect()->route('bookings.index')->with('status', "تم تأكيد الحجز بنجاح واعتماد عملة الحساب: {$currencyLabel}.");
    }

    public function destroy(Request $request, Booking $booking)
    {
        $this->ensureBookingBelongsToHotel($booking);

        $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ], [
            'reason.required' => 'يرجى توضيح سبب حذف الحجز.',
            'reason.min' => 'سبب الحذف يجب ألا يقل عن 3 أحرف.',
        ]);

        $booking->load(['room', 'guest', 'invoices.payments']);

        DB::transaction(function () use ($booking, $request) {
            $hasPaidInvoice = $booking->invoices->contains('status', 'paid');
            $paymentStatus = $hasPaidInvoice ? 'paid' : ($booking->status === 'checked_out' ? 'checked_out' : 'unpaid');

            DeletionLog::create([
                'hotel_id' => $booking->hotel_id,
                'user_id' => auth()->id(),
                'record_type' => 'booking',
                'record_id' => $booking->id,
                'reference_number' => 'حجز #' . $booking->id,
                'guest_name' => $booking->guest?->name ?? '—',
                'room_number' => (string) ($booking->room?->room_number ?? '—'),
                'amount' => (float) $booking->total_price,
                'payment_status' => $paymentStatus,
                'reason' => $request->input('reason'),
                'snapshot' => [
                    'booking_id' => $booking->id,
                    'room_number' => $booking->room?->room_number,
                    'guest_name' => $booking->guest?->name,
                    'guest_phone' => $booking->guest?->phone,
                    'check_in' => $booking->check_in,
                    'check_out' => $booking->check_out,
                    'total_price' => $booking->total_price,
                    'status' => $booking->status,
                    'invoices' => $booking->invoices->toArray(),
                ],
                'deleted_at' => now(),
            ]);

            // إتاحة الغرفة إذا كانت محجوزة بهذا الحجز
            if ($booking->room && in_array($booking->room->status, ['booked', 'reserved'])) {
                $booking->room->update(['status' => 'available']);
            }

            // تنظيف الفواتير والمدفوعات المرتبطة بهذا الحجز
            foreach ($booking->invoices as $inv) {
                Account::where('invoice_id', $inv->id)->delete();
                $inv->payments()->delete();
                $inv->delete();
            }

            $booking->delete();
        });

        return redirect()->route('bookings.index')->with('status', 'تم حذف الحجز وتوثيق العملية في سجل المحذوفات.');
    }

    public function checkin(Request $request, Booking $booking)
    {
        $this->ensureBookingBelongsToHotel($booking);
        abort_unless($booking->status === 'confirmed', 409, 'الحجز ليس في حالة تسمح بتسجيل الدخول.');

        $request->validate(['billing_start' => ['nullable', 'date_format:Y-m-d']]);
        \App\Services\HotelStayCalculatorService::processCheckIn($booking, null, $request->input('billing_start'));

        // إرسال إشعار وتسجيل الدخول عبر البريد الإلكتروني للنزيل
        \App\Services\GuestStayNotificationService::sendCheckInEmail($booking);

        $booking->loadMissing(['hotel', 'guest.user', 'room']);
        $guestUser = $booking->guest?->user;
        if (!$guestUser && $booking->created_by) {
            $creator = User::find($booking->created_by);
            if ($creator && $creator->role === 'guest') {
                $guestUser = $creator;
            }
        }
        if ($guestUser) {
            NotificationService::sendToUser(
                $guestUser,
                'أهلاً بك - تم تسجيل الوصول بنجاح',
                "تم تسجيل وصولك إلى الغرفة رقم " . ($booking->room?->room_number ?? '—') . " في فندق " . ($booking->hotel?->name ?? 'الفندق') . ". نتمنى لك إقامة ممتعة!",
                'check_in',
                'fas fa-door-open',
                route('guest.bookings'),
                $booking->hotel_id,
                ['booking_id' => $booking->id]
            );
        }

        return back()->with('status', 'تم تسجيل دخول النزيل.');
    }

    public function showCheckout(Booking $booking)
    {
        $this->ensureBookingBelongsToHotel($booking);
        abort_unless($booking->status === 'checked_in', 409, 'يجب تسجيل دخول النزيل أولًا.');

        $booking->load(['hotel', 'room', 'guest']);

        $invoice = Invoice::where('hotel_id', $booking->hotel_id)
            ->where('booking_id', $booking->id)
            ->with('payments')
            ->first();

        // احتساب مدة الإقامة التلقائية بناء على دورة اليوم الفندقي (12 ظهراً إلى 12 ظهراً)
        $inDateStr = \Carbon\Carbon::parse($booking->check_in)->toDateString();
        $actualCheckIn = $booking->actual_check_in_at ?: \Carbon\Carbon::parse($inDateStr . ' 12:00:00');
        $actualCheckOut = \Carbon\Carbon::now();
        $calculatedDays = \App\Services\HotelStayCalculatorService::calculateHotelNights($inDateStr, $actualCheckOut);
        $nightlyRate = \App\Services\HotelStayCalculatorService::getNightlyRate($booking);
        $calculatedRoomAmount = round($calculatedDays * $nightlyRate, 2);

        return view('admin.bookings.checkout', compact(
            'booking',
            'invoice',
            'actualCheckIn',
            'actualCheckOut',
            'calculatedDays',
            'nightlyRate',
            'calculatedRoomAmount'
        ));
    }

    public function checkout(Request $request, Booking $booking, InvoicePdfService $pdfService)
    {
        $this->ensureBookingBelongsToHotel($booking);
        abort_unless($booking->status === 'checked_in', 409, 'يجب تسجيل دخول النزيل أولًا.');

        $validated = $request->validate([
            'days' => ['nullable', 'integer', 'min:1'],
            'nightly_rate' => ['nullable', 'numeric', 'min:0'],
            'room_amount' => ['nullable', 'numeric', 'min:0'],
            'service_amount' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'service_description' => ['nullable', 'string', 'max:1000'],
            'tax_name' => ['nullable', 'string', 'max:100'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_method' => ['nullable', Rule::in(['cash', 'card', 'transfer', 'bank'])],
            'transaction_id' => ['nullable', 'string', 'max:255'],
        ]);

        $result = \App\Services\HotelStayCalculatorService::processCheckOut($booking, $validated);
        $invoice = $result['invoice'];
        $invoice->loadMissing(['hotel', 'booking.guest', 'room', 'payments']);

        try {
            $pdfService->store($invoice);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Failed to store invoice PDF on checkout: " . $e->getMessage());
        }

        // إرسال إشعار تسجيل الخروج والفاتورة الإلكترونية للنزيل
        \App\Services\GuestStayNotificationService::sendCheckOutEmail($booking, $invoice);

        $booking->loadMissing(['hotel', 'guest.user', 'room']);
        $guestUser = $booking->guest?->user;
        if (!$guestUser && $booking->created_by) {
            $creator = User::find($booking->created_by);
            if ($creator && $creator->role === 'guest') {
                $guestUser = $creator;
            }
        }
        if ($guestUser) {
            NotificationService::sendToUser(
                $guestUser,
                'تم تسجيل المغادرة - فاتورة إقامتك جاهزة',
                "شكراً لإقامتك في فندق " . ($booking->hotel?->name ?? 'الفندق') . ". تم إتمام تسجيل المغادرة وإصدار فاتورتك برقم " . ($invoice->invoice_number ?? "#{$invoice->id}") . ".",
                'check_out',
                'fas fa-file-invoice-dollar',
                route('invoices.show', $invoice->id),
                $booking->hotel_id,
                ['booking_id' => $booking->id, 'invoice_id' => $invoice->id]
            );
        }

        // إشعار لموظفي التنظيف بأن الغرفة بحاجة للتنظيف
        NotificationService::sendToRole(
            ['cleaner'],
            $booking->hotel_id,
            'غرفة تحتاج إلى تنظيف بعد مغادرة النزيل',
            "الغرفة رقم " . ($booking->room?->room_number ?? '—') . " أصبحت شاغرة وبحاجة إلى تنظيف فوري.",
            'cleaning_request',
            'fas fa-broom',
            route('cleaning.index'),
            ['room_id' => $booking->room_id, 'booking_id' => $booking->id]
        );

        return redirect()->route('invoices.show', $invoice)->with('status', 'تم تسجيل الدفع وحفظ الفاتورة PDF.');
    }

    private function hotelId(): int
    {
        abort_unless(auth()->user()?->hotel_id, 403);

        return (int) auth()->user()->hotel_id;
    }

    private function ensureBookingBelongsToHotel(Booking $booking): void
    {
        abort_unless((int) $booking->hotel_id === $this->hotelId(), 404);
    }
}