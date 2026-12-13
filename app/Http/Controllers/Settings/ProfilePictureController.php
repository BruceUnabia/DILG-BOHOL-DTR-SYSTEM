<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProfilePictureController extends Controller
{
    public function show(User $user): StreamedResponse
    {
        Gate::authorize('view-account-picture', $user);

        $path = $user->profile_picture_path;
        $disk = Storage::disk('local');
        abort_if($path === null || ! $disk->exists($path), 404);

        return $disk->response($path, 'profile-picture.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->is_active, 403);
        $validated = $request->validate([
            'picture' => ['required', File::types(['jpg', 'jpeg', 'png', 'webp'])->max(2048), 'dimensions:max_width=2400,max_height=2400'],
        ]);
        $image = @imagecreatefromstring($validated['picture']->getContent());
        if ($image === false) {
            throw ValidationException::withMessages(['picture' => 'Choose a valid JPG, PNG, or WebP image.']);
        }

        $size = min(imagesx($image), imagesy($image));
        $preview = imagecreatetruecolor(512, 512);
        if ($preview === false) {
            throw ValidationException::withMessages(['picture' => 'The profile picture could not be prepared. Try again.']);
        }
        imagefill($preview, 0, 0, 0xFFFFFF);
        imagecopyresampled($preview, $image, 0, 0, intdiv(imagesx($image) - $size, 2), intdiv(imagesy($image) - $size, 2), 512, 512, $size, $size);
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw ValidationException::withMessages(['picture' => 'The profile picture could not be saved. Try again.']);
        }

        $path = 'profile-pictures/'.Str::uuid().'.jpg';
        $disk = Storage::disk('local');
        try {
            if (! imagejpeg($preview, $stream, 86) || ! rewind($stream) || ! $disk->put($path, $stream, 'private')) {
                throw ValidationException::withMessages(['picture' => 'The profile picture could not be saved. Try again.']);
            }

            $old = $this->replace($request->user(), $path);
        } catch (Throwable $exception) {
            self::discard($path);
            throw $exception;
        } finally {
            fclose($stream);
        }
        self::discard($old);

        return to_route('profile.edit');
    }

    public function destroy(Request $request): RedirectResponse
    {
        self::discard($this->replace($request->user(), null));

        return to_route('profile.edit');
    }

    private function replace(User $user, ?string $path): ?string
    {
        return DB::transaction(function () use ($user, $path): ?string {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($current->is_active, 403);
            $old = $current->profile_picture_path;
            $current->forceFill(['profile_picture_path' => $path])->save();

            return $old;
        });
    }

    public static function discard(?string $path): void
    {
        if ($path === null) {
            return;
        }

        try {
            if (! Storage::disk('local')->delete($path)) {
                report(new \RuntimeException('Could not remove a replaced profile picture.'));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
