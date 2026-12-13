<?php

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\OutsideWorkRecord;
use App\Models\User;
use App\Services\Attendance\OutsideWorkAttachments;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function officialBusinessDocument(string $filename, string $mainPart): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'ob-test');
    $archive = new ZipArchive;
    expect($archive->open($path, ZipArchive::OVERWRITE))->toBeTrue();
    $archive->addFromString('[Content_Types].xml', '<Types/>');
    $archive->addFromString($mainPart, '<document/>');
    $archive->close();

    try {
        return UploadedFile::fake()->createWithContent($filename, file_get_contents($path));
    } finally {
        unlink($path);
    }
}

test('employees submit private office documents and replace files only while pending', function () {
    Storage::fake('outside-work-attachments');
    $employee = employeeAt();
    $other = employeeAt();
    $hr = User::factory()->humanResources()->create();
    $admin = User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]);
    $otherAdmin = User::factory()->admin()->create(['workplace_id' => $other->default_workplace_id]);
    $pd = User::factory()->create(['role' => UserRole::ProvincialDirector]);
    $this->actingAs($employee->user)->post(route('outside-work.store'), [
        'activity_name' => 'Office visit', 'reason' => 'Training', 'work_date' => today()->toDateString(),
        'period' => 'morning', 'location' => 'Provincial office',
        'attachments' => [
            officialBusinessDocument('memo.docx', 'word/document.xml'),
            officialBusinessDocument('schedule.xlsx', 'xl/workbook.xml'),
        ],
    ])->assertRedirect(route('outside-work.index'))->assertSessionHasNoErrors();

    $record = OutsideWorkRecord::sole();
    $word = $record->attachments()->where('name', 'memo.docx')->sole();
    $excel = $record->attachments()->where('name', 'schedule.xlsx')->sole();
    Storage::disk('outside-work-attachments')->assertExists([$word->path, $excel->path]);
    $ownerUrl = route('outside-work.attachments.download', [$record, $word]);
    $staffUrl = route('admin.outside-work.attachments.download', [$record, $word]);
    $this->get($ownerUrl)->assertDownload('memo.docx')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs($other->user)->get($ownerUrl)->assertNotFound();
    $this->actingAs($otherAdmin)->get($staffUrl)->assertNotFound();
    $this->actingAs($pd)->get($staffUrl)->assertForbidden();
    $this->actingAs($admin)->get($staffUrl)->assertDownload('memo.docx');
    $this->actingAs($hr)->get($staffUrl)->assertDownload('memo.docx');
    $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'outside_work.attachment_downloaded']);

    $replace = route('outside-work.attachments.replace', $record);
    $disguisedText = UploadedFile::fake()->createWithContent('fake.pdf', 'This is plain text');
    $version = OutsideWorkAttachments::version([$word->id, $excel->id]);
    $this->actingAs($employee->user)->post($replace, [
        'attachment_version' => $version, 'keep_attachment_ids' => [$word->id],
        'attachments' => [new UploadedFile($disguisedText->getPathname(), 'fake.pdf', test: true)],
    ])->assertSessionHasErrors('attachments.0');
    Storage::disk('outside-work-attachments')->assertExists($excel->path);

    $this->post($replace, [
        'attachment_version' => $version, 'keep_attachment_ids' => [$word->id],
        'attachments' => [UploadedFile::fake()->createWithContent('new.pdf', "%PDF-1.4\n%%EOF")],
    ])->assertRedirect(route('outside-work.index'))->assertSessionHasNoErrors();
    Storage::disk('outside-work-attachments')->assertMissing($excel->path);
    expect($record->attachments()->pluck('name')->all())->toBe(['memo.docx', 'new.pdf']);
    $this->post($replace, ['attachment_version' => $version])->assertSessionHasErrors('attachments');

    $record->forceFill(['status' => RequestStatus::Endorsed])->save();
    $this->post($replace, [
        'attachment_version' => OutsideWorkAttachments::version($record->attachments()->get()->modelKeys()),
    ])->assertSessionHasErrors('attachments');
    expect($record->attachments()->count())->toBe(2);
});
