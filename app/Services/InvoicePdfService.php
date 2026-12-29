<?php

namespace App\Services;

use App\Models\Invoice;
use App\Support\InvoiceDesign;
use App\Support\StorageFolderManager;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class InvoicePdfService
{
    public function store(Invoice $invoice): string
    {
        $pdfOutput = $this->render($invoice, InvoiceDesign::for($invoice));

        $hotelDirectory = Str::slug($invoice->hotel->slug ?: $invoice->hotel->name);
        StorageFolderManager::ensureHotelDirectories($hotelDirectory);

        $filename = ($invoice->invoice_number ? Str::slug($invoice->invoice_number) : $invoice->id) . '.pdf';
        $path = $hotelDirectory . '/invoices/' . $invoice->id . '.pdf';
        $numberPath = $hotelDirectory . '/invoices/' . $filename;
        Storage::disk('local')->put($path, $pdfOutput);
        if ($path !== $numberPath) {
            Storage::disk('local')->put($numberPath, $pdfOutput);
        }

        $invoice->forceFill(['pdf_path' => $path])->save();

        return $path;
    }

    /** يولّد ملف PDF بالتصميم المعطى دون حفظه (يستخدم أيضاً للمعاينة). */
    public function render(Invoice $invoice, array $design): string
    {
        $invoice->loadMissing(['hotel', 'booking.guest', 'room', 'payments']);
        // فاتورة المعاينة غير محفوظة وليس لها رابط عام
        $publicUrl = $invoice->exists ? $invoice->publicUrl() : url('/');
        $qrCode = QrCode::format('svg')->size(180)->margin(1)->generate($publicUrl);
        $logoData = $this->hotelLogoData($invoice);

        $html = view('admin.invoices.pdf', compact('invoice', 'publicUrl', 'qrCode', 'logoData', 'design'))->render();
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'P',
            'directionality' => 'rtl',
            'default_font' => InvoiceDesign::FONTS[$design['font']][1] ?? 'dejavusans',
            'tempDir' => storage_path('app/mpdf-temp'),
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 12,
            'margin_bottom' => 12,
        ]);
        $mpdf->autoScriptToLang = true;
        // الخط يحدده القالب، فلا نترك mPDF يبدله حسب اللغة
        $mpdf->autoLangToFont = false;
        $mpdf->SetDirectionality('rtl');
        $mpdf->SetTitle('فاتورة ' . $invoice->invoice_number);
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    private function hotelLogoData(Invoice $invoice): ?string
    {
        $logo = $invoice->hotel?->logo;
        if (! $logo) {
            return null;
        }

        if (Storage::disk('public')->exists($logo)) {
            $contents = Storage::disk('public')->get($logo);
            $mime = Storage::disk('public')->mimeType($logo) ?: 'image/png';
        } else {
            $legacyPath = public_path('uploads/hotels/' . $logo);
            if (! is_file($legacyPath)) {
                return null;
            }
            $contents = file_get_contents($legacyPath);
            $mime = mime_content_type($legacyPath) ?: 'image/png';
        }

        return 'data:' . $mime . ';base64,' . base64_encode($contents);
    }
}