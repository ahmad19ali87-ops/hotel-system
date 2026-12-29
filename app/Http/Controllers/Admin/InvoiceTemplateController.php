<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Services\InvoicePdfService;
use App\Support\InvoiceDesign;
use Illuminate\Http\Request;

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

        InvoiceDesign::save($this->hotelId(), $key, $settings);

        if ($request->boolean('activate')) {
            InvoiceDesign::activate($this->hotelId(), $key);
        }

        return redirect()->route('invoice-templates.edit', $key)->with('success', 'تم حفظ القالب.');
    }

    public function activate(string $key)
    {
        $this->ensureKnown($key);
        InvoiceDesign::activate($this->hotelId(), $key);

        return redirect()->route('invoice-templates.index')->with('success', 'تم اعتماد قالب «' . InvoiceDesign::TEMPLATES[$key] . '» لفواتير الفندق.');
    }

    public function reset(string $key)
    {
        $this->ensureKnown($key);
        InvoiceDesign::reset($this->hotelId(), $key);

        return redirect()->route('invoice-templates.edit', $key)->with('success', 'تمت استعادة الإعدادات الافتراضية للقالب.');
    }

    /** معاينة PDF بالإعدادات المكتوبة في النموذج قبل حفظها، على فاتورة تجريبية لا تُحفظ. */
    public function preview(Request $request, InvoicePdfService $pdfService, string $key)
    {
        $this->ensureKnown($key);
        $settings = InvoiceDesign::fromInput($request->validate(InvoiceDesign::rules()));

        $pdf = $pdfService->render(InvoiceDesign::sampleInvoice($this->hotelId(), auth()->user()), ['key' => $key] + $settings);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="invoice-preview.pdf"',
        ]);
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
