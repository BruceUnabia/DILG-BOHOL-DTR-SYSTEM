<?php

namespace App\Services\Attendance;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class FaceVerification
{
    public function enroll(UploadedFile $capture): string
    {
        $template = $this->send('enroll', $capture)->json('template');

        if (! is_string($template) || $template === '' || strlen($template) > 4096) {
            throw ValidationException::withMessages(['face_capture' => 'The reference photo must contain one clear face.']);
        }

        return $template;
    }

    public function verify(?string $template, UploadedFile $capture, UploadedFile $followup, string $direction): void
    {
        if ($template === null) {
            throw ValidationException::withMessages(['face_capture' => 'Ask HR to enroll your face before recording attendance.']);
        }

        $response = $this->send('verify', $capture, ['template' => $template, 'direction' => $direction], $followup);

        if ($response->json('matched') !== true || $response->json('live') !== true) {
            throw ValidationException::withMessages(['face_capture' => 'Your face could not be verified. Try again or file an attendance correction.']);
        }
    }

    /** @param array<string, string> $fields */
    private function send(string $action, UploadedFile $capture, array $fields = [], ?UploadedFile $followup = null): Response
    {
        $url = config()->string('dtr.face_verification.url');
        $token = config()->string('dtr.face_verification.token') ?: trim(Storage::disk('local')->get('face-verification.key') ?? '');

        if ($url === '' || $token === '') {
            throw ValidationException::withMessages(['face_capture' => 'Face verification is unavailable. Contact HR or file an attendance correction.']);
        }

        try {
            $client = Http::acceptJson()->withToken($token)
                ->withoutRedirecting()->connectTimeout(3)->timeout(12)
                ->attach('capture', $capture->getContent(), 'capture.'.$capture->extension());
            if ($followup !== null) {
                $client->attach('followup', $followup->getContent(), 'followup.'.$followup->extension());
            }
            $response = $client->post(rtrim($url, '/').'/'.$action, $fields);
        } catch (ConnectionException) {
            $response = null;
        }

        if ($response === null || ! $response->successful()) {
            throw ValidationException::withMessages(['face_capture' => 'Face verification is unavailable. Contact HR or file an attendance correction.']);
        }

        return $response;
    }
}
