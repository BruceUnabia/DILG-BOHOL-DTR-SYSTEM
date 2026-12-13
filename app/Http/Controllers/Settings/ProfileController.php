<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user()->load(['employee.defaultWorkplace:id,name', 'workplace:id,name']);
        $employee = $user->employee;

        return Inertia::render('settings/Profile', [
            'employment' => [
                'role' => $user->role->label(),
                'workplace' => $employee === null ? $user->workplace?->name : $employee->defaultWorkplace?->name,
                'employeeCode' => $employee?->employee_code,
                'position' => $employee?->position,
                'department' => $employee?->department,
            ],
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();

        $picture = DB::transaction(function () use ($user): ?string {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            $current->delete();

            return $current->profile_picture_path;
        });
        ProfilePictureController::discard($picture);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
