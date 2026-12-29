<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Hotel;
use App\Models\Invoice;
use App\Models\InvoiceTemplate;
use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * قوالب شكل الفاتورة: أربعة تصاميم جاهزة، ولكل فندق تعديلاته الخاصة على كل واحد.
 */
class InvoiceDesign
{
    public const TEMPLATES = [
        'classic' => 'كلاسيكي',
        'band' => 'شريط ملوّن',
        'framed' => 'مؤطّر',
        'minimal' => 'بسيط',
    ];

    /** المفتاح => [الاسم، الخط في PDF، البديل في المتصفح] */
    public const FONTS = [
        'dejavusans' => ['عادي', 'dejavusans', "'DejaVu Sans', Tahoma, Arial, sans-serif"],
        'xbriyaz' => ['رياض', 'xbriyaz', "'XB Riyaz', 'Segoe UI', Tahoma, sans-serif"],
        'freeserif' => ['نسخ كلاسيكي', 'freeserif', "'Traditional Arabic', Amiri, 'Times New Roman', serif"],
        'lateef' => ['لطيف (رفيع)', 'lateef', "Lateef, 'Traditional Arabic', serif"],
    ];

    public const PAPERS = [
        'a4' => 'A4 (الافتراضي)',
        'a5' => 'A5 (نصف صفحة)',
        'thermal' => 'حراري 80مم (طابعة الإيصالات)',
    ];

    /** العناوين القابلة للتعديل: المفتاح => [وصف الخانة، النص الافتراضي] */
    public const LABELS = [
        'label_col_item' => ['عمود البيان', 'بيان الخدمة / بند الإقامة'],
        'label_col_qty' => ['عمود الكمية', 'الكمية'],
        'label_col_price' => ['عمود السعر', 'السعر الفردي'],
        'label_col_total' => ['عمود الإجمالي', 'الإجمالي'],
        'label_grand_total' => ['المبلغ النهائي', 'المبلغ الإجمالي النهائي'],
        'label_qr' => ['النص تحت رمز QR', 'رمز التحقق الرقمي من الفاتورة'],
        'label_sign_guest' => ['التوقيع الأول', 'توقيع النزيل المستلم'],
        'label_sign_cashier' => ['التوقيع الثاني', 'المحاسب المسؤول'],
        'label_sign_manager' => ['التوقيع الثالث', 'ختم وتوقيع إدارة الفندق'],
    ];

    public const POSITIONS = ['right' => 'يمين', 'center' => 'وسط', 'left' => 'يسار'];

    public const PLACEHOLDERS = [
        '{hotel_name}' => 'اسم الفندق',
        '{address}' => 'العنوان',
        '{province}' => 'المحافظة',
        '{phones}' => 'أرقام الهاتف',
        '{email}' => 'البريد',
        '{invoice_number}' => 'رقم الفاتورة',
        '{date}' => 'تاريخ الإصدار',
        '{cashier}' => 'الموظف المسؤول',
    ];

    public static function defaults(string $key): array
    {
        $base = [
            'font' => 'dejavusans',
            'accent' => '#0f172a',
            'logo_position' => 'right',
            'logo_size' => 60,
            'header_bg' => '#ffffff',
            'header_color' => '#0f172a',
            'header_size' => 11,
            'header_title_first' => true,
            'header_right' => "{hotel_name}\nقسم المحاسبة والفوترة",
            'header_center' => '',
            'header_left' => "فاتورة إقامة\n{invoice_number}\n{date}",
            'footer_color' => '#64748b',
            'footer_size' => 9,
            'footer_right' => '',
            'footer_center' => "{hotel_name} · {address} — {province}\n{phones} · {email}\nشكراً لاختياركم فندقنا، نتمنى لكم إقامة سعيدة",
            'footer_left' => '',
            'show_status' => true,
            'show_qr' => true,
            'show_signatures' => true,
        ];

        $variants = [
            'classic' => [],
            'band' => ['accent' => '#1d4ed8', 'header_bg' => '#1d4ed8', 'header_color' => '#ffffff', 'font' => 'xbriyaz', 'header_size' => 12],
            'framed' => ['accent' => '#92400e', 'header_color' => '#78350f', 'font' => 'freeserif', 'header_size' => 12, 'logo_position' => 'center',
                'header_right' => "{hotel_name}\n{address}", 'header_left' => "فاتورة رقم {invoice_number}\n{date}"],
            'minimal' => ['accent' => '#475569', 'logo_position' => 'left', 'header_left' => '', 'show_signatures' => false,
                'header_right' => "{hotel_name}\n{phones}"],
        ];

        $labels = array_map(fn ($label) => $label[1], self::LABELS);

        return array_merge(['paper' => 'a4'], $base, $labels, $variants[$key] ?? []);
    }

    public static function rules(): array
    {
        $color = ['required', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $text = ['nullable', 'string', 'max:600'];
        $zones = [];
        foreach (['header', 'footer'] as $part) {
            foreach (array_keys(self::POSITIONS) as $side) {
                $zones["{$part}_{$side}"] = $text;
            }
        }

        foreach (array_keys(self::LABELS) as $label) {
            $zones[$label] = ['nullable', 'string', 'max:60'];
        }

        return $zones + [
            'paper' => ['required', 'in:' . implode(',', array_keys(self::PAPERS))],
            'font' => ['required', 'in:' . implode(',', array_keys(self::FONTS))],
            'accent' => $color,
            'header_bg' => $color,
            'header_color' => $color,
            'footer_color' => $color,
            'logo_position' => ['required', 'in:right,center,left,none'],
            'logo_size' => ['required', 'integer', 'min:30', 'max:130'],
            'header_size' => ['required', 'integer', 'min:8', 'max:18'],
            'footer_size' => ['required', 'integer', 'min:7', 'max:14'],
            'header_title_first' => ['nullable', 'boolean'],
            'show_status' => ['nullable', 'boolean'],
            'show_qr' => ['nullable', 'boolean'],
            'show_signatures' => ['nullable', 'boolean'],
        ];
    }

    /** يحوّل المدخلات المتحقق منها إلى إعدادات كاملة (مربعات الاختيار الغائبة = false). */
    public static function fromInput(array $validated): array
    {
        foreach (['header_title_first', 'show_status', 'show_qr', 'show_signatures'] as $flag) {
            $validated[$flag] = (bool) ($validated[$flag] ?? false);
        }
        foreach ($validated as $name => $value) {
            if ($value === null) {
                $validated[$name] = '';
            }
        }

        // العنوان المتروك فارغاً يعود إلى نصه الافتراضي
        foreach (self::LABELS as $name => $label) {
            if (($validated[$name] ?? '') === '') {
                $validated[$name] = $label[1];
            }
        }

        return $validated;
    }

    public static function settings(int $hotelId, string $key): array
    {
        $saved = self::available() ? InvoiceTemplate::where('hotel_id', $hotelId)->where('key', $key)->value('settings') : null;
        $saved = is_string($saved) ? json_decode($saved, true) : $saved;

        return array_merge(self::defaults($key), $saved ?: []);
    }

    public static function activeKey(int $hotelId): string
    {
        $key = self::available() ? InvoiceTemplate::where('hotel_id', $hotelId)->where('is_active', true)->value('key') : null;

        return isset(self::TEMPLATES[$key]) ? $key : 'classic';
    }

    /** التصميم المعتمد لفندق هذه الفاتورة. */
    public static function for(Invoice $invoice): array
    {
        $hotelId = (int) $invoice->hotel_id;
        $key = self::activeKey($hotelId);

        return ['key' => $key] + self::settings($hotelId, $key);
    }

    /** نص المنطقة بعد تعويض المتغيرات، مقسماً إلى أسطر. */
    public static function lines(?string $text, Invoice $invoice): array
    {
        $hotel = $invoice->hotel;
        $phones = $hotel?->phones ? (json_decode($hotel->phones, true) ?: []) : [];
        if (! $phones && $hotel?->phone) {
            $phones = [$hotel->phone];
        }

        $text = strtr((string) $text, [
            '{hotel_name}' => (string) $hotel?->name,
            '{address}' => (string) $hotel?->address,
            '{province}' => (string) $hotel?->province,
            '{phones}' => implode(' | ', $phones),
            '{email}' => (string) $hotel?->email,
            '{invoice_number}' => (string) $invoice->invoice_number,
            '{date}' => ($invoice->created_at ?? now())->format('Y-m-d H:i'),
            '{cashier}' => (string) ($invoice->booking?->creator?->name ?? 'موظف الاستقبال'),
        ]);

        $lines = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            // إزالة الفواصل المتبقية عندما تكون قيمة المتغير فارغة
            $line = trim(preg_replace('/^[\s·|—\-]+|[\s·|—\-]+$/u', '', $line));
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    public static function save(int $hotelId, string $key, array $settings): void
    {
        InvoiceTemplate::updateOrCreate(['hotel_id' => $hotelId, 'key' => $key], ['settings' => $settings]);
    }

    public static function activate(int $hotelId, string $key): void
    {
        DB::transaction(function () use ($hotelId, $key) {
            InvoiceTemplate::where('hotel_id', $hotelId)->update(['is_active' => false]);
            InvoiceTemplate::updateOrCreate(['hotel_id' => $hotelId, 'key' => $key], ['is_active' => true]);
        });
    }

    public static function reset(int $hotelId, string $key): void
    {
        InvoiceTemplate::where('hotel_id', $hotelId)->where('key', $key)->update(['settings' => null]);
    }

    /** فاتورة تجريبية للمعاينة، لا تُحفظ في قاعدة البيانات. */
    public static function sampleInvoice(int $hotelId, ?User $creator): Invoice
    {
        $hotel = Hotel::findOrFail($hotelId);
        $guest = (new User)->forceFill(['name' => 'اسم النزيل (مثال)', 'phone' => '0900000000']);
        $room = (new Room)->forceFill(['room_number' => '101', 'room_type' => 'مزدوجة']);
        $booking = (new Booking)->forceFill(['check_in' => now()->setTime(12, 0), 'check_out' => now()->addDays(2)->setTime(12, 0)]);
        $booking->setRelation('guest', $guest)->setRelation('creator', $creator);

        $invoice = (new Invoice)->forceFill([
            'id' => 0, 'hotel_id' => $hotel->id, 'booking_id' => 0, 'invoice_number' => 'INV-PREVIEW',
            'amount' => 100, 'service_amount' => 10, 'service_description' => 'إفطار', 'tax' => 0, 'total' => 110,
            'currency' => 'USD', 'status' => 'unpaid', 'created_at' => now(),
        ]);

        return $invoice->setRelation('hotel', $hotel)->setRelation('booking', $booking)
            ->setRelation('room', $room)->setRelation('payments', collect());
    }

    private static function available(): bool
    {
        return Schema::hasTable('invoice_templates');
    }
}
