<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user === null ? null : [
                    ...$user->only(['id', 'name', 'email', 'email_verified_at']),
                    'avatar' => $user->is_active ? $user->avatarUrl() : null,
                ],
                'isAdmin' => $request->user()?->isAdmin() ?? false,
                'isHumanResources' => $request->user()?->isHumanResources() ?? false,
                'isOfficeAdmin' => $request->user()?->isOfficeAdmin() ?? false,
                'isClusterHead' => $user?->isClusterHead() ?? false,
                'clusterWorkplaceId' => $user?->isClusterHead() ? $user->workplace_id : null,
            ],
            'timezone' => config('app.timezone'),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
