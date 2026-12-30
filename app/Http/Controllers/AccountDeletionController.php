<?php

namespace App\Http\Controllers;

use App\Services\GuestAccountDeletion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccountDeletionController extends Controller
{
    public function show()
    {
        return view('public.delete-account');
    }

    public function destroy(Request $request)
    {
        $user = $request->user();
        self::confirm($request);
        GuestAccountDeletion::assertAllowed($user);

        // Sign out first: logout saves the user model, which would re-insert a deleted account
        Auth::guard('web')->logout();
        GuestAccountDeletion::delete($user);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('account.delete')->with('deleted', true);
    }

    /** The typed email confirms the intent; Google accounts have no password to ask for */
    public static function confirm(Request $request): void
    {
        $request->validate(['confirm_email' => 'required|string']);

        if (strcasecmp(trim($request->confirm_email), $request->user()->email) !== 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'confirm_email' => __('البريد المكتوب لا يطابق بريد الحساب.'),
            ]);
        }
    }
}
