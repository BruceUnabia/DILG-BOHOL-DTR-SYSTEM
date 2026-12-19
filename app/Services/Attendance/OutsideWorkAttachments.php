<?php

namespace App\Services\Attendance;

use App\Enums\RequestStatus;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\OutsideWorkAttachment;
use App\Models\OutsideWorkRecord;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

class OutsideWorkAttachments
{
    private const DISK = 'outside-work-attachments';

    private const MAX_FILES = 3;

    private const MAX_FILE_KILOBYTES = 5 * 1024;

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'attachments' => ['sometimes', 'array', 'max:'.self::MAX_FILES],
            'attachments.*' => ['bail', 'required', 'file', 'max:'.self::MAX_FILE_KILOBYTES, 'extensions:pdf,jpg,jpeg,png,docx,xlsx',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value instanceof UploadedFile && ! self::matchesType($value)) {
                        $fail('Choose a PDF, JPG, PNG, DOCX, or XLSX file.');
                    }
                },
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<array-key, UploadedFile>  $files
     */
    public function submit(Employee $employee, array $details, array $files): OutsideWorkRecord
    {
        $written = [];
        try {
            return DB::transaction(function () use ($employee, $details, $files, &$written): OutsideWorkRecord {
                $record = $employee->outsideWorkRecords()->create($details);
                $this->store($record, $files, $written);

                return $record;
            });
        } catch (Throwable $exception) {
            $this->remove($written);
            throw $exception;
        }
    }

    /**
     * @param  array<int, int|string>  $keep
     * @param  array<array-key, UploadedFile>  $files
     */
    public function replace(Employee $employee, OutsideWorkRecord $record, string $version, array $keep, array $files): void
    {
        $written = [];
        try {
            $removed = DB::transaction(function () use ($employee, $record, $version, $keep, $files, &$written): array {
                Employee::query()->lockForUpdate()->findOrFail($employee->id);
                $current = $employee->outsideWorkRecords()->lockForUpdate()->findOrFail($record->id);
                if ($current->status !== RequestStatus::Pending) {
                    throw ValidationException::withMessages(['attachments' => 'Attachments can only be updated while the request is pending.']);
                }

                $existing = $current->attachments()->get();
                if ($version !== self::version($existing->modelKeys()) || array_diff($keep, $existing->modelKeys()) !== []) {
                    throw ValidationException::withMessages(['attachments' => 'The files have changed. Reload the request before updating them.']);
                }
                if (count($keep) + count($files) > self::MAX_FILES) {
                    throw ValidationException::withMessages(['attachments' => 'Keep or upload up to three files total.']);
                }

                $this->store($current, $files, $written);
                $discarded = $existing->whereNotIn('id', $keep);
                $current->attachments()->whereKey($discarded->modelKeys())->delete();
                AuditLog::record('outside_work.attachments_updated', $current, newValues: [
                    'added' => count($files),
                    'removed' => $discarded->count(),
                ]);

                return $discarded->pluck('path')->all();
            });
        } catch (Throwable $exception) {
            $this->remove($written);
            throw $exception;
        }

        $this->remove($removed);
    }

    public function download(OutsideWorkAttachment $file): StreamedResponse
    {
        $disk = Storage::disk(self::DISK);
        abort_unless($disk->exists($file->path), 404);

        return $disk->download($file->path, $file->name, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param  array<array-key, UploadedFile>  $files
     * @param  array<array-key, string>  $written
     */
    private function store(OutsideWorkRecord $record, array $files, array &$written): void
    {
        $folder = (string) $record->id;
        foreach ($files as $upload) {
            $extension = strtolower($upload->getClientOriginalExtension());
            $key = (string) Str::uuid().'.'.$extension;
            $path = $folder.'/'.$key;
            $written[] = $path;
            if (Storage::disk(self::DISK)->putFileAs($folder, $upload, $key, 'private') === false) {
                throw ValidationException::withMessages(['attachments' => 'The supporting files could not be saved. Try again.']);
            }

            $original = pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME);
            $safeName = Str::limit(preg_replace('/[\p{C}\/\\\\%]/u', '', $original) ?: 'attachment', 160, '');
            $record->attachments()->create(['name' => $safeName.'.'.$extension, 'path' => $path, 'size' => $upload->getSize()]);
        }
    }

    /** @param array<array-key, string> $paths */
    private function remove(array $paths): void
    {
        if ($paths === []) {
            return;
        }
        try {
            if (! Storage::disk(self::DISK)->delete($paths)) {
                report(new \RuntimeException('Could not remove superseded Official Business attachments.'));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** @param array<int, int|string> $ids */
    public static function version(array $ids): string
    {
        sort($ids);

        return hash('sha256', implode(',', $ids));
    }

    private static function matchesType(UploadedFile $file): bool
    {
        return match (strtolower($file->getClientOriginalExtension())) {
            'pdf' => $file->getMimeType() === 'application/pdf',
            'jpg', 'jpeg' => $file->getMimeType() === 'image/jpeg',
            'png' => $file->getMimeType() === 'image/png',
            'docx' => self::officePackage($file, 'word/document.xml'),
            'xlsx' => self::officePackage($file, 'xl/workbook.xml'),
            default => false,
        };
    }

    private static function officePackage(UploadedFile $file, string $mainPart): bool
    {
        $archive = new ZipArchive;
        if ($archive->open($file->getPathname(), ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            return $archive->locateName('[Content_Types].xml') !== false
                && $archive->locateName($mainPart) !== false
                && $archive->locateName('word/vbaProject.bin', ZipArchive::FL_NOCASE) === false
                && $archive->locateName('xl/vbaProject.bin', ZipArchive::FL_NOCASE) === false;
        } finally {
            $archive->close();
        }
    }
}
