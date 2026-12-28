<?php

namespace App\Http\Controllers;

use App\Models\Guest;
use App\Services\IdentityDocumentService;
use Illuminate\Http\Request;

class IdentityDocumentController extends Controller
{
    /** موظف الفندق يرى وثائق نزلاء فندقه فقط. */
    public function guest(Request $request, Guest $guest, string $file)
    {
        abort_unless((int) $guest->hotel_id === (int) $request->user()->hotel_id, 404);

        return $this->serve($guest->attachments, $file);
    }

    /** النزيل يرى وثائقه فقط. */
    public function account(Request $request, int $user, string $file)
    {
        abort_unless((int) $request->user()->id === $user, 404);

        return $this->serve($request->user()->attachments, $file);
    }

    private function serve(?string $attachments, string $file)
    {
        foreach (IdentityDocumentService::paths($attachments) as $path) {
            if (basename($path) === $file && ($absolute = IdentityDocumentService::absolutePath($path))) {
                return response()->file($absolute, [
                    'Cache-Control' => 'private, no-store',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }
        }

        abort(404);
    }
}
