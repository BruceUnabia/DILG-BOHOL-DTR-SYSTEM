<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\WorkplaceRequest;
use App\Models\AuditLog;
use App\Models\Workplace;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class WorkplaceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/workplaces/Index', [
            'workplaces' => Workplace::query()
                ->withCount('attendanceRecords')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/workplaces/Form', [
            'workplace' => null,
            'defaults' => [
                'geofence_radius_meters' => config()->integer('dtr.default_geofence_radius_meters'),
                'max_gps_accuracy_meters' => config()->integer('dtr.default_max_gps_accuracy_meters'),
            ],
        ]);
    }

    public function store(WorkplaceRequest $request): RedirectResponse
    {
        $workplace = Workplace::create($request->validated());

        AuditLog::record('workplace.created', $workplace, null, $workplace->only(['name', 'latitude', 'longitude', 'geofence_radius_meters']));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Workplace created.')]);

        return to_route('admin.workplaces.index');
    }

    public function edit(Workplace $workplace): Response
    {
        return Inertia::render('admin/workplaces/Form', [
            'workplace' => $workplace,
            'defaults' => null,
        ]);
    }

    public function update(WorkplaceRequest $request, Workplace $workplace): RedirectResponse
    {
        $workplace->fill($request->validated());
        $changes = $workplace->getDirty();
        $original = array_intersect_key($workplace->getOriginal(), $changes);
        $workplace->save();

        if ($changes !== []) {
            AuditLog::record('workplace.updated', $workplace, $original, $changes);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Workplace updated.')]);

        return to_route('admin.workplaces.index');
    }
}
