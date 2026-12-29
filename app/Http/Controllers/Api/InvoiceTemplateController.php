<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\InvoicePdfService;
use App\Support\InvoiceDesign;
use Illuminate\Http\Request;

/** قوالب الفاتورة لتطبيق سطح المكتب (نفس منطق صفحة الموقع) */
class InvoiceTemplateController extends Controller
{
    public function index(Request $request)
    {
        $hotelId = $this->managerHotel($request);
        $active = InvoiceDesign::activeKey($hotelId);

        $templates = [];
        foreach (InvoiceDesign::TEMPLATES as $key => $name) {
            $templates[] = [
                'key' => $key,
                'name' => $name,
                'is_active' => $key === $active,
                'settings' => InvoiceDesign::settings($hotelId, $key),
            ];
        }

        return response()->json([
            'status' => 'success',
            'templates' => $templates,
            'options' => [
                'fonts' => array_map(fn ($font) => $font[0], InvoiceDesign::FONTS),
                'positions' => InvoiceDesign::POSITIONS,
                'papers' => InvoiceDesign::PAPERS,
                'labels' => array_map(fn ($label) => $label[0], InvoiceDesign::LABELS),
                'placeholders' => InvoiceDesign::PLACEHOLDERS,
            ],
        ]);
    }

    public function update(Request $request, string $key)
    {
        $hotelId = $this->managerHotel($request, $key);
        InvoiceDesign::save($hotelId, $key, InvoiceDesign::fromInput($request->validate(InvoiceDesign::rules())));

        if ($request->boolean('activate')) {
            InvoiceDesign::activate($hotelId, $key);
        }

        return response()->json(['status' => 'success', 'message' => 'تم حفظ القالب.']);
    }

    public function activate(Request $request, string $key)
    {
        InvoiceDesign::activate($this->managerHotel($request, $key), $key);

        return response()->json(['status' => 'success', 'message' => 'تم اعتماد القالب.']);
    }

    public function reset(Request $request, string $key)
    {
        InvoiceDesign::reset($this->managerHotel($request, $key), $key);

        return response()->json(['status' => 'success', 'message' => 'تمت استعادة الإعدادات الافتراضية.']);
    }

    public function preview(Request $request, InvoicePdfService $pdf, string $key)
    {
        $hotelId = $this->managerHotel($request, $key);
        $settings = InvoiceDesign::fromInput($request->validate(InvoiceDesign::rules()));

        return $this->pdfResponse($pdf->render(
            InvoiceDesign::sampleInvoice($hotelId, $request->user()),
            ['key' => $key] + $settings
        ));
    }

    /** ملف فاتورة حقيقية بقالب الفندق المعتمد، لطاقم الاستقبال والمحاسبة */
    public function invoicePdf(Request $request, InvoicePdfService $pdf, int $id)
    {
        $user = $request->user();
        $allowed = ['hotel_admin', 'admin', 'reception', 'accountant', 'invoices', 'hotel_owner'];
        abort_unless($user->hotel_id && array_intersect($allowed, array_merge([$user->role], $user->permissions_list)), 403);

        $invoice = Invoice::where('hotel_id', $user->hotel_id)->findOrFail($id);
        $invoice->load(['hotel', 'booking.guest', 'booking.creator', 'room', 'payments']);

        return $this->pdfResponse($pdf->render($invoice, InvoiceDesign::for($invoice)));
    }

    private function pdfResponse(string $content)
    {
        return response($content, 200, ['Content-Type' => 'application/pdf']);
    }

    private function managerHotel(Request $request, ?string $key = null): int
    {
        $user = $request->user();
        abort_unless($user->hotel_id && in_array($user->role, ['hotel_admin', 'admin'], true), 403, 'تعديل القوالب لمدير الفندق فقط.');
        abort_if($key !== null && ! isset(InvoiceDesign::TEMPLATES[$key]), 404);

        return (int) $user->hotel_id;
    }
}
