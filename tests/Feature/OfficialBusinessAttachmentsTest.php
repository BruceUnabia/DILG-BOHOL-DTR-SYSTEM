<?php

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\OutsideWorkRecord;
use App\Models\User;
use App\Models\Workplace;
use App\Services\Attendance\DailyTimeRecord;
use App\Services\Attendance\OutsideWorkAttachments;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('a cluster head loses the attachment, review alert and decision when the officer moves out of scope', function (string $change) {
    $officer = employeeAt();
    $officer->user->update(['role' => UserRole::FieldOfficer]);
    $head = User::factory()->create(['role' => UserRole::ClusterHead, 'workplace_id' => $officer->default_workplace_id]);
    $record = OutsideWorkRecord::factory()->for($officer)->create();
    Storage::fake('outside-work-attachments')->put('memo.pdf', 'memo');
    $file = $record->attachments()->create(['name' => 'memo.pdf', 'path' => 'memo.pdf', 'size' => 4]);
    $url = route('admin.outside-work.attachments.download', [$record, $file]);
    $this->actingAs($head)->get($url)->assertDownload('memo.pdf');
    $this->getJson(route('notifications'))->assertJsonPath('business-awaiting.count', 1);

    match ($change) {
        'transfer' => $officer->update(['default_workplace_id' => Workplace::factory()->create()->id]),
        'promotion' => $officer->user->update(['role' => UserRole::ProgramCoordinator]),
        'reassignment' => $head->update(['workplace_id' => Workplace::factory()->create()->id]),
    };

    $this->actingAs($head->fresh())->get($url)->assertNotFound();
    $this->getJson(route('notifications'))->assertJsonMissingPath('business-awaiting');
    $this->post(route('admin.outside-work.review', $record), ['decision' => 'approve'])->assertNotFound();
    $this->assertDatabaseHas('outside_work_records', ['id' => $record->id, 'status' => RequestStatus::Pending->value, 'endorsed_by' => null]);
})->with(['transfer', 'promotion', 'reassignment']);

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

test('an Official Business entry with only the new fields accepts three 5 MB files', function () {
    Storage::fake('outside-work-attachments');
    $employee = employeeAt();
    $employee->user->update(['role' => UserRole::ProgramCoordinator]);
    $day = today();
    $activity = 'OB Bohol Tropics CALIBRATION AND DATA ANALYTICS OF THE SEAL OF GOOD LOCAL GOVERNANCE (SGLG) MOCK ASSESSMENT';

    $this->actingAs($employee->user)->post(route('outside-work.store'), [
        'activity_name' => $activity,
        'work_date' => $day->toDateString(),
        'period' => 'whole_day',
        'attachments' => [
            UploadedFile::fake()->create('program.pdf', 5120),
            UploadedFile::fake()->create('photo.jpg', 5120),
            UploadedFile::fake()->create('notes.png', 5120),
        ],
    ])->assertRedirect(route('outside-work.index'))->assertSessionHasNoErrors();

    $record = OutsideWorkRecord::sole();
    expect($record)->activity_name->toBe($activity)->reason->toBe('')->location->toBe('');
    expect($record->attachments()->count())->toBe(3);
    Storage::disk('outside-work-attachments')->assertExists($record->attachments()->pluck('path')->all());

    $this->actingAs(User::factory()->humanResources()->create())
        ->post(route('admin.outside-work.review', $record), ['decision' => 'approve'])->assertRedirect();
    expect(app(DailyTimeRecord::class)->rows($employee, $day, $day)[0]['fullDay'])->toBe($activity);
});

test('an attachment over 5 MB prevents a new Official Business entry from being saved', function () {
    Storage::fake('outside-work-attachments');
    $employee = employeeAt();

    $this->actingAs($employee->user)->post(route('outside-work.store'), [
        'activity_name' => 'OB Office visit',
        'work_date' => today()->toDateString(),
        'period' => 'morning',
        'attachments' => [UploadedFile::fake()->create('too-large.pdf', 5121)],
    ])->assertSessionHasErrors(['attachments.0']);

    expect(OutsideWorkRecord::query()->exists())->toBeFalse();
    expect(Storage::disk('outside-work-attachments')->allFiles())->toBe([]);
});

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
        'attachment_version' => $version,
        'keep_attachment_ids' => [$word->id],
        'attachments' => [UploadedFile::fake()->create('too-large.pdf', 5121)],
    ])->assertSessionHasErrors('attachments.0');
    Storage::disk('outside-work-attachments')->assertExists($excel->path);

    $this->post($replace, [
        'attachment_version' => $version, 'keep_attachment_ids' => [$word->id],
        'attachments' => [UploadedFile::fake()->create('new.pdf', 5120)],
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
