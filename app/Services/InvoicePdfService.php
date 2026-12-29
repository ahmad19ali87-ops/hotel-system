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

        $paper = $design['paper'] ?? 'a4';
        $data = compact('invoice', 'publicUrl', 'qrCode', 'logoData', 'design');

        if ($paper === 'thermal') {
            // طول الورقة الحرارية حسب المحتوى: نقيسه أولاً على ورقة طويلة ثم نولّد بالطول الفعلي
            $html = view('admin.invoices.pdf_thermal', $data)->render();
            $measure = $this->write($invoice, $design, $html, [80, 1000], 4);
            $height = (int) ceil($measure->y) + 8;

            return $this->write($invoice, $design, $html, [80, max(100, $height)], 4)->Output('', Destination::STRING_RETURN);
        }

        $html = view('admin.invoices.pdf', $data)->render();

        // A5 بنفس تصميم A4 مع خط أصغر وهوامش أضيق
        return $this->write($invoice, $design, $html, $paper === 'a5' ? 'A5' : 'A4', $paper === 'a5' ? 8 : 12)
            ->Output('', Destination::STRING_RETURN);
    }

    private function write(Invoice $invoice, array $design, string $html, string|array $format, int $margin): Mpdf
    {
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $format,
            'orientation' => 'P',
            'directionality' => 'rtl',
            'default_font' => InvoiceDesign::FONTS[$design['font']][1] ?? 'dejavusans',
            'tempDir' => storage_path('app/mpdf-temp'),
            'margin_left' => $margin,
            'margin_right' => $margin,
            'margin_top' => $margin,
            'margin_bottom' => $margin,
        ]);
        $mpdf->autoScriptToLang = true;
        // الخط يحدده القالب، فلا نترك mPDF يبدله حسب اللغة
        $mpdf->autoLangToFont = false;
        $mpdf->shrink_tables_to_fit = 1.4;
        $mpdf->SetDirectionality('rtl');
        $mpdf->SetTitle('فاتورة ' . $invoice->invoice_number);
        if (($design['paper'] ?? 'a4') === 'a5') {
            $html = str_replace('</head>', '<style>body { font-size: 8px; }</style></head>', $html);
        }
        $mpdf->WriteHTML($html);

        return $mpdf;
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