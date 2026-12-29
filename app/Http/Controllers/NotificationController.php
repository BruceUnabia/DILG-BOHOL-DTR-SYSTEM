<?php

namespace App\Http\Controllers;

use App\Http\Requests\MarkNotificationsReadRequest;
use App\Services\Attendance\ActivityNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function markRead(MarkNotificationsReadRequest $request): JsonResponse
    {
        return $this->feed($request, $request->validated('versions'));
    }

    public function __invoke(Request $request): JsonResponse
    {
        return $this->feed($request);
    }

    /** @param array<string,string> $versions */
    private function feed(Request $request, array $versions = []): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->is_active, 403);

        return response()->json((object) ActivityNotifications::forUser($user, $versions))
            ->header('Cache-Control', 'private, no-store');
    }
}
