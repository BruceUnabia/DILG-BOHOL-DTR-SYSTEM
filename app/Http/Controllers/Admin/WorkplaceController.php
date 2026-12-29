<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\WorkplaceRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Models\Workplace;
use App\Services\Attendance\AccessCodeService;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class WorkplaceController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('admin/workplaces/Index', [
            'workplaces' => Workplace::query()
                ->when($user->isWorkplaceReviewer(),
                    fn (Builder $query) => $query->whereKey($user->workplace_id)->select(['id', 'name', 'address', 'is_active']),
                    fn (Builder $query) => $query->withCount('attendanceRecords'))
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function show(Request $request, Workplace $workplace): Response
    {
        abort_unless($request->user()->canAccessWorkplace($workplace->id), 404);

        return Inertia::render('admin/workplaces/Show', [
            'workplace' => $workplace->only(['id', 'name', 'address', 'is_active']),
            'officerCount' => $request->user()->isClusterHead()
                ? Employee::query()->withinReviewAssignment($request->user())->count()
                : null,
            'clusterHeads' => User::query()->where('workplace_id', $workplace->id)
                ->where('role', UserRole::ClusterHead)->where('is_active', true)
                ->orderBy('name')->pluck('name'),
            'details' => $request->user()->isHumanResources() ? [
                ...$workplace->only(['latitude', 'longitude', 'geofence_radius_meters']),
                'max_gps_accuracy_meters' => Workplace::accuracyLimit($workplace->geofence_radius_meters),
                'employees_count' => Employee::query()->where('default_workplace_id', $workplace->id)->count(),
                'attendance_records_count' => $workplace->attendanceRecords()->count(),
                'maxRadius' => Workplace::MAX_RADIUS_METERS,
            ] : null,
        ]);
    }

    public function previewQr(Request $request, Workplace $workplace, AccessCodeService $codes): HttpResponse
    {
        abort_unless($workplace->is_active && $request->user()->canAccessWorkplace($workplace->id), 404);
        $url = $codes->permanent($workplace, $request->user())->qrPayload();

        return $this->qrImage($url);
    }

    public function downloadQr(Request $request, Workplace $workplace, string $format, AccessCodeService $codes): HttpResponse
    {
        abort_unless($workplace->is_active && $request->user()->canAccessWorkplace($workplace->id), 404);
        $url = $codes->permanent($workplace, $request->user())->qrPayload();
        $filename = 'workplace-'.$workplace->id.'-qr.'.$format;

        if ($format === 'png') {
            return $this->qrImage($url, $filename);
        }

        return response()->streamDownload(function () use ($workplace, $url) {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new RuntimeException('Could not open the workplace QR CSV stream.');
            }
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Workplace', 'Scan URL'], escape: '');
            $name = preg_match('/^[\s\p{Z}]*[=+\-@]|^[\t\r\n]/u', $workplace->name) ? "'".$workplace->name : $workplace->name;
            fputcsv($output, [$name, $url], escape: '');
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function qrImage(string $url, ?string $filename = null): HttpResponse
    {
        return response((new Writer(new GDLibRenderer(720, 4)))->writeString($url), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => $filename === null ? 'inline' : 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/workplaces/Form', [
            'maxRadius' => Workplace::MAX_RADIUS_METERS,
            'defaults' => [
                'geofence_radius_meters' => min(config()->integer('dtr.default_geofence_radius_meters'), Workplace::MAX_RADIUS_METERS),
            ],
        ]);
    }

    public function store(WorkplaceRequest $request, AccessCodeService $codes): RedirectResponse
    {
        $workplace = DB::transaction(function () use ($request, $codes) {
            $workplace = Workplace::create(array_replace($request->validated(), [
                'is_active' => true,
                'max_gps_accuracy_meters' => Workplace::accuracyLimit($request->integer('geofence_radius_meters')),
            ]));
            $codes->permanent($workplace, $request->user());

            return $workplace;
        });

        AuditLog::record('workplace.created', $workplace, null, $workplace->only(['name', 'latitude', 'longitude', 'geofence_radius_meters']));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Workplace created.')]);

        return to_route('admin.workplaces.index');
    }

    public function edit(Workplace $workplace): RedirectResponse
    {
        return to_route('admin.workplaces.show', $workplace);
    }

    public function update(WorkplaceRequest $request, Workplace $workplace): RedirectResponse
    {
        $workplace->fill($request->validated() + [
            'max_gps_accuracy_meters' => Workplace::accuracyLimit($request->integer('geofence_radius_meters')),
        ]);
        $changes = $workplace->getDirty();
        $original = array_intersect_key($workplace->getOriginal(), $changes);
        $workplace->save();

        if ($changes !== []) {
            AuditLog::record('workplace.updated', $workplace, $original, $changes);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Workplace updated.')]);

        return to_route('admin.workplaces.show', $workplace);
    }
}
