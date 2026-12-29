<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Hotel;
use App\Models\Invoice;
use App\Models\InvoiceTemplate;
use App\Models\Room;
use App\Models\User;
use App\Services\InvoicePdfService;
use App\Support\InvoiceDesign;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvoiceTemplateController extends Controller
{
    public function index()
    {
        $hotelId = $this->hotelId();

        return view('admin.invoice_templates.index', [
            'templates' => collect(InvoiceDesign::TEMPLATES)->map(fn ($name, $key) => [
                'name' => $name,
                'settings' => InvoiceDesign::settings($hotelId, $key),
            ]),
            'activeKey' => InvoiceDesign::activeKey($hotelId),
        ]);
    }

    public function edit(string $key)
    {
        $this->ensureKnown($key);
        $hotelId = $this->hotelId();

        return view('admin.invoice_templates.edit', [
            'key' => $key,
            'name' => InvoiceDesign::TEMPLATES[$key],
            'settings' => InvoiceDesign::settings($hotelId, $key),
            'isActive' => InvoiceDesign::activeKey($hotelId) === $key,
            'hotel' => Hotel::findOrFail($hotelId),
        ]);
    }

    public function update(Request $request, string $key)
    {
        $this->ensureKnown($key);
        $settings = InvoiceDesign::fromInput($request->validate(InvoiceDesign::rules()));

        InvoiceTemplate::updateOrCreate(
            ['hotel_id' => $this->hotelId(), 'key' => $key],
            ['settings' => $settings]
        );

        if ($request->boolean('activate')) {
            $this->makeActive($key);
        }

        return redirect()->route('invoice-templates.edit', $key)->with('success', 'تم حفظ القالب.');
    }

    public function activate(string $key)
    {
        $this->ensureKnown($key);
        $this->makeActive($key);

        return redirect()->route('invoice-templates.index')->with('success', 'تم اعتماد قالب «' . InvoiceDesign::TEMPLATES[$key] . '» لفواتير الفندق.');
    }

    public function reset(string $key)
    {
        $this->ensureKnown($key);
        InvoiceTemplate::where('hotel_id', $this->hotelId())->where('key', $key)->update(['settings' => null]);

        return redirect()->route('invoice-templates.edit', $key)->with('success', 'تمت استعادة الإعدادات الافتراضية للقالب.');
    }

    /** معاينة PDF بالإعدادات المكتوبة في النموذج قبل حفظها، على فاتورة تجريبية لا تُحفظ. */
    public function preview(Request $request, InvoicePdfService $pdfService, string $key)
    {
        $this->ensureKnown($key);
        $settings = InvoiceDesign::fromInput($request->validate(InvoiceDesign::rules()));

        $pdf = $pdfService->render($this->sampleInvoice(), ['key' => $key] + $settings);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="invoice-preview.pdf"',
        ]);
    }

    private function sampleInvoice(): Invoice
    {
        $hotel = Hotel::findOrFail($this->hotelId());
        $guest = (new User)->forceFill(['name' => 'اسم النزيل (مثال)', 'phone' => '0900000000']);
        $room = (new Room)->forceFill(['room_number' => '101', 'room_type' => 'مزدوجة']);
        $booking = (new Booking)->forceFill(['check_in' => now()->setTime(12, 0), 'check_out' => now()->addDays(2)->setTime(12, 0)]);
        $booking->setRelation('guest', $guest)->setRelation('creator', auth()->user());

        $invoice = (new Invoice)->forceFill([
            'id' => 0, 'hotel_id' => $hotel->id, 'booking_id' => 0, 'invoice_number' => 'INV-PREVIEW',
            'amount' => 100, 'service_amount' => 10, 'service_description' => 'إفطار', 'tax' => 0, 'total' => 110,
            'currency' => 'USD', 'status' => 'unpaid', 'created_at' => now(),
        ]);

        return $invoice->setRelation('hotel', $hotel)->setRelation('booking', $booking)
            ->setRelation('room', $room)->setRelation('payments', collect());
    }

    private function makeActive(string $key): void
    {
        $hotelId = $this->hotelId();

        DB::transaction(function () use ($hotelId, $key) {
            InvoiceTemplate::where('hotel_id', $hotelId)->update(['is_active' => false]);
            InvoiceTemplate::updateOrCreate(['hotel_id' => $hotelId, 'key' => $key], ['is_active' => true]);
        });
    }

    private function ensureKnown(string $key): void
    {
        abort_unless(isset(InvoiceDesign::TEMPLATES[$key]), 404);
    }

    private function hotelId(): int
    {
        abort_unless(auth()->user()?->hotel_id, 403);

        return (int) auth()->user()->hotel_id;
    }
}
