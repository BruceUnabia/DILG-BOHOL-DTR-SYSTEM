<?php

namespace App\Http\Controllers;

use App\Services\Attendance\ActivityNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->is_active, 403);

        return response()->json((object) ActivityNotifications::forUser($user))
            ->header('Cache-Control', 'private, no-store');
    }
}
