<?php

namespace App\Services;

use App\Models\Guest;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * وثائق هوية النزلاء تُحفظ على القرص الخاص ولا تُعرض إلا عبر مسار يتحقق من الصلاحية.
 * المسار المخزن في قاعدة البيانات مسار منطقي (مثل guests/attachments/x.jpg).
 */
class IdentityDocumentService
{
    public const DISK = 'local';

    public const ROOT = 'private/id-documents';

    public const DIRECTORY = 'guests/attachments';

    public static function location(string $path): string
    {
        return self::ROOT . '/' . ltrim($path, '/');
    }

    /** المسار الفعلي للملف على الخادم، أو null إن لم يوجد. */
    public static function absolutePath(string $path): ?string
    {
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }

        if (Storage::disk(self::DISK)->exists(self::location($path))) {
            return Storage::disk(self::DISK)->path(self::location($path));
        }

        // ملفات قديمة لم تُنقل بعد
        return Storage::disk('public')->exists($path) ? Storage::disk('public')->path($path) : null;
    }

    public static function put(string $path, string $contents): void
    {
        Storage::disk(self::DISK)->put(self::location($path), $contents);
    }

    /** نقل ملف من المجلد العام إلى الخاص. */
    public static function makePrivate(string $path): bool
    {
        if ($path === '' || str_contains($path, '..') || ! Storage::disk('public')->exists($path)) {
            return false;
        }

        self::put($path, Storage::disk('public')->get($path));

        if (! Storage::disk(self::DISK)->exists(self::location($path))) {
            return false;
        }

        return Storage::disk('public')->delete($path);
    }

    /** يحذف الملف فقط إذا لم يعد أي نزيل أو حساب يشير إليه. استدعها بعد حفظ السجلات. */
    public static function deleteIfUnused(string $path): void
    {
        if ($path === '' || str_contains($path, '..')) {
            return;
        }

        $needle = '%' . pathinfo($path, PATHINFO_FILENAME) . '%';

        if (Guest::where('attachments', 'like', $needle)->exists() || User::where('attachments', 'like', $needle)->exists()) {
            return;
        }

        Storage::disk(self::DISK)->delete(self::location($path));
        Storage::disk('public')->delete($path);
    }

    /** @return list<string> */
    public static function paths(?string $json): array
    {
        $items = json_decode((string) $json, true);
        if (! is_array($items)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($item) => is_string($item) ? $item : (string) ($item['path'] ?? ''),
            $items
        )));
    }

    /** بيانات المرفقات للعرض في الصفحات. */
    public static function listFor(?string $json, string $routeName, int|string|null $ownerId): array
    {
        return array_map(fn (string $path) => [
            'path' => $path,
            'name' => basename($path),
            'type' => pathinfo($path, PATHINFO_EXTENSION),
            'url' => route($routeName, [$ownerId, basename($path)]),
        ], self::paths($json));
    }
}
