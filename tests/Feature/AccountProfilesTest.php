<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('the staff directory and profile views respect workplace scope and HR editing rights', function () {
    $employee = employeeAt();
    $otherEmployee = employeeAt();
    $admin = User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]);
    $pd = User::factory()->create(['role' => UserRole::ProvincialDirector]);
    $hr = User::factory()->humanResources()->create();

    $this->actingAs($admin)->get(route('admin.employees.index', ['tab' => 'employees']))
        ->assertInertia(fn (Assert $page) => $page->has('employees', 1)
            ->where('employees.0.id', $employee->id)
            ->where('canManageAccounts', false)->where('canViewAttendance', false));
    $this->get(route('admin.employees.show', $employee))
        ->assertInertia(fn (Assert $page) => $page->component('admin/employees/Show')
            ->where('profile.name', $employee->full_name)->where('profile.employee_code', $employee->employee_code)
            ->where('profile.picture', null)->where('editUrl', null)
            ->missing('profile.face_template')->missing('profile.profile_picture_path'));
    $this->get(route('admin.employees.show', $otherEmployee))->assertNotFound();
    $this->get(route('admin.employees.staff', $hr))->assertNotFound();
    $this->get(route('admin.employees.edit', $employee))->assertForbidden();

    $this->actingAs($pd)->get(route('admin.employees.index', ['tab' => 'employees']))
        ->assertInertia(fn (Assert $page) => $page->has('employees', 2)->where('canManageAccounts', false));
    $this->get(route('admin.employees.show', $otherEmployee))->assertOk();
    $this->get(route('admin.employees.staff', $hr))->assertOk();
    $this->get(route('admin.employees.edit', $employee))->assertForbidden();

    $this->actingAs($hr)->get(route('admin.employees.show', $employee))
        ->assertInertia(fn (Assert $page) => $page->where('editUrl', route('admin.employees.edit', $employee)));
    $this->actingAs($employee->user)->get(route('admin.employees.show', $otherEmployee))->assertForbidden();
});

test('profile pictures are normalized served privately replaced and removed', function () {
    Storage::fake('local');
    $employee = employeeAt();
    $other = employeeAt();
    $account = $employee->user;
    $admin = User::factory()->admin()->create(['workplace_id' => $employee->default_workplace_id]);
    $otherAdmin = User::factory()->admin()->create(['workplace_id' => $other->default_workplace_id]);
    $pd = User::factory()->create(['role' => UserRole::ProvincialDirector]);
    $hr = User::factory()->humanResources()->create();

    $this->actingAs($account)->post(route('profile.picture.store'), [
        'picture' => UploadedFile::fake()->image('profile.png', 600, 400),
    ])->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();
    $account->refresh();
    $old = $account->profile_picture_path;
    $url = $account->avatarUrl();
    Storage::disk('local')->assertExists($old);
    expect(getimagesizefromstring(Storage::disk('local')->get($old)))->toMatchArray([512, 512, IMAGETYPE_JPEG]);
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('auth.user.avatar', $url)
        ->has('auth.user', 5)->missing('auth.user.profile_picture_path'));

    $this->actingAs($other->user)->get($url)->assertForbidden();
    $this->actingAs($otherAdmin)->get($url)->assertForbidden();
    foreach ([$admin, $pd, $hr] as $viewer) {
        $this->actingAs($viewer)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    $this->actingAs($account)->post(route('profile.picture.store'), [
        'picture' => UploadedFile::fake()->create('invalid.pdf', 30),
    ])->assertSessionHasErrors('picture');
    Storage::disk('local')->assertExists($old);

    $this->post(route('profile.picture.store'), ['picture' => UploadedFile::fake()->image('new.jpg')])
        ->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();
    $new = $account->fresh()->profile_picture_path;
    expect($new)->not->toBe($old);
    Storage::disk('local')->assertMissing($old)->assertExists($new);
    $this->delete(route('profile.picture.destroy'))->assertRedirect(route('profile.edit'));
    Storage::disk('local')->assertMissing($new);
    $this->get($url)->assertNotFound();
});

test('accounts search, filter and paginate within the selected directory', function () {
    $hr = User::factory()->humanResources()->create();
    User::factory()->count(26)->admin()->create(['name' => 'Review officer']);
    $filters = ['tab' => 'staff', 'search' => 'Review', 'role' => 'Administrator', 'status' => 'active', 'sort' => 'detail', 'page' => 2];
    $this->actingAs($hr)->get(route('admin.employees.index', $filters))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('pagination.total', 26)->where('pagination.from', 26)->has('officeAccounts', 1)->has('employees', 0));
    $employee = employeeAt();
    $this->get(route('admin.employees.index', ['tab' => 'employees', 'search' => $employee->employee_code, 'sort' => 'workplace', 'workplace' => $employee->default_workplace_id, 'status' => 'active']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('pagination.total', 1)->where('employees.0.id', $employee->id)->has('officeAccounts', 0));
});
