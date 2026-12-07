<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessCode;
use App\Models\AccessCodeUse;
use App\Models\AuditLog;
use App\Models\Workplace;
use App\Services\Attendance\AccessCodeService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AccessCodeController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('admin/access-codes/Index', [
            'accessCodes' => AccessCode::query()
                ->whereNull('permanent_workplace_id')
                ->when($user->isOfficeAdmin(), fn (Builder $query) => $query->where('workplace_id', $user->workplace_id))
                ->with(['workplace:id,name', 'creator:id,name'])
                ->latest('id')
                ->limit(100)
                ->get()
                ->map(fn (AccessCode $code) => $this->present($code, $user->isHumanResources())),
            'workplaces' => Workplace::query()->where('is_active', true)
                ->when($user->isOfficeAdmin(), fn (Builder $query) => $query->whereKey($user->workplace_id))
                ->orderBy('name')->get(['id', 'name']),
            'defaultHours' => config()->integer('dtr.access_code_ttl_hours'),
        ]);
    }

    public function store(Request $request, AccessCodeService $accessCodes): RedirectResponse
    {
        $validated = $request->validate([
            'workplace_id' => ['required', Rule::exists('workplaces', 'id')->where('is_active', true)],
            'label' => ['nullable', 'string', 'max:255'],
            'valid_for_hours' => ['required', 'integer', 'min:1', 'max:168'],
        ]);
        abort_unless($request->user()->canAccessWorkplace($request->integer('workplace_id')), 404);

        $accessCode = $accessCodes->generate(
            Workplace::query()->whereKey($validated['workplace_id'])->firstOrFail(),
            $request->user(),
            $validated['label'] ?? null,
            (int) $validated['valid_for_hours'],
        );

        AuditLog::record('access_code.created', $accessCode, null, [
            'code' => $accessCode->code,
            'workplace_id' => $accessCode->workplace_id,
            'expires_at' => $accessCode->expires_at?->toIso8601String(),
        ]);

        return to_route('admin.access-codes.show', $accessCode);
    }

    public function show(Request $request, AccessCode $accessCode): Response
    {
        $user = $request->user();
        abort_unless($accessCode->expires_at !== null && $user->canAccessWorkplace($accessCode->workplace_id), 404);
        $accessCode->load(['workplace:id,name', 'creator:id,name']);

        return Inertia::render('admin/access-codes/Show', [
            'accessCode' => $this->present($accessCode, $user->isHumanResources()),
            'qrSvg' => $accessCode->isActive() ? $this->qrSvg($accessCode->qrPayload()) : null,
            'qrPayload' => $accessCode->isActive() ? $accessCode->qrPayload() : null,
            ...($user->isHumanResources() ? ['uses' => $accessCode->uses()
                ->with('employee:id,employee_code,full_name')
                ->latest('id')
                ->limit(100)
                ->get()
                ->map(fn (AccessCodeUse $use) => [
                    'id' => $use->id,
                    'employee' => $use->employee ? $use->employee->employee_code.' - '.$use->employee->full_name : null,
                    'result' => $use->result->value,
                    'ip_address' => $use->ip_address,
                    'created_at' => $use->created_at->toIso8601String(),
                ])] : []),
        ]);
    }

    public function revoke(Request $request, AccessCode $accessCode, AccessCodeService $accessCodes): RedirectResponse
    {
        abort_unless($accessCode->expires_at !== null && $request->user()->canAccessWorkplace($accessCode->workplace_id), 404);
        $accessCodes->revoke($accessCode, $request->user());

        AuditLog::record('access_code.revoked', $accessCode, ['revoked_at' => null], ['revoked_at' => $accessCode->revoked_at?->toIso8601String()]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Access code revoked.')]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AccessCode $code, bool $showUsage): array
    {
        return [
            'id' => $code->id,
            'code' => $code->code,
            'label' => $code->label,
            'workplace' => $code->workplace->name,
            'created_by' => $code->creator?->name,
            'created_at' => $code->created_at?->toIso8601String(),
            'expires_at' => $code->expires_at?->toIso8601String(),
            'revoked_at' => $code->revoked_at?->toIso8601String(),
            'status' => match (true) {
                $code->isRevoked() => 'revoked',
                $code->isExpired() => 'expired',
                default => 'active',
            },
            ...($showUsage ? [
                'use_count' => $code->use_count,
                'last_used_at' => $code->last_used_at?->toIso8601String(),
            ] : []),
        ];
    }

    private function qrSvg(string $payload): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(360, 2), new SvgImageBackEnd));

        return $writer->writeString($payload);
    }
}
