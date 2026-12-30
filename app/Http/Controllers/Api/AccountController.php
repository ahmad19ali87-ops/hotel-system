<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\AccountDeletionController;
use App\Http\Controllers\Controller;
use App\Services\GuestAccountDeletion;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function destroy(Request $request)
    {
        AccountDeletionController::confirm($request);
        GuestAccountDeletion::delete($request->user());

        return response()->json(['status' => 'success', 'message' => __('تم حذف حسابك.')]);
    }
}
