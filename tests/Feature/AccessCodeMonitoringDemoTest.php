<?php

use App\Models\AccessCode;
use App\Models\AccessCodeRequest;
use App\Models\AttendanceRecord;
use App\Models\User;
use Database\Seeders\AccessCodeMonitoringDemoSeeder;
use Database\Seeders\DtrDemoSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('local monitoring examples populate both demo offices once and preserve existing requests', function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));
    $this->seed(DtrDemoSeeder::class);
    $original = AccessCodeRequest::sole();
    $before = AttendanceRecord::count();
    $this->seed(AccessCodeMonitoringDemoSeeder::class);
    $this->seed(AccessCodeMonitoringDemoSeeder::class);
    expect(AccessCodeRequest::count())->toBe(37)
        ->and(AttendanceRecord::count())->toBe($before + 12)
        ->and(AccessCode::whereNull('permanent_workplace_id')->count())->toBe(31)
        ->and($original->refresh()->displayStatus())->toBe('pending');
    $this->actingAs(User::where('name', 'PDDemo')->sole())->get(route('admin.access-code-monitoring.index', ['tab' => 'workplaces']))
        ->assertInertia(fn (Assert $page) => $page->has('results.data', 2)
            ->where('summary.total', 31)->where('summary.used', 18)->where('summary.pending', 3)
            ->where('summary.active', 2)->where('summary.expired', 2)->where('summary.revoked', 3)->where('summary.rejected', 3));
    $this->get(route('admin.access-code-monitoring.index', ['outcome' => 'no_punch']))
        ->assertInertia(fn (Assert $page) => $page->where('summary.total',6));
});
