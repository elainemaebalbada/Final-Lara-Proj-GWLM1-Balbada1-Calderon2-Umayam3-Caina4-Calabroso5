<?php

namespace App\Http\Controllers;

use App\Enums\CorrectionStatus;
use App\Models\CorrectionRequest;
use App\Services\CorrectionService;
use App\Support\ManilaDay;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CorrectionRequestController extends Controller
{
    public function __construct(
        private readonly CorrectionService $correctionService
    ) {}

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => [
                'nullable',
                'in:'.implode(',', array_column(
                    CorrectionStatus::cases(),
                    'value'
                )),
            ],
            'correction_type' => ['nullable', 'string', 'max:80'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => [
                'nullable', 'date_format:Y-m-d',
                ...($request->filled('date_from') ? ['after_or_equal:date_from'] : []),
            ],
        ]);

        $query = CorrectionRequest::query()
            ->with(['requester', 'reviewer', 'executor'])
            ->when(
                filled($validated['search'] ?? null),
                function (Builder $builder) use ($validated): void {
                    $like = '%'.trim($validated['search']).'%';

                    $builder->where(function (Builder $search) use ($like): void {
                        $search
                            ->where('number', 'ILIKE', $like)
                            ->orWhere('entity_type', 'ILIKE', $like)
                            ->orWhere('entity_key', 'ILIKE', $like)
                            ->orWhere('correction_type', 'ILIKE', $like)
                            ->orWhereHas(
                                'requester',
                                function (Builder $user) use ($like): void {
                                    $user
                                        ->where('employee_number', 'ILIKE', $like)
                                        ->orWhere('first_name', 'ILIKE', $like)
                                        ->orWhere('middle_name', 'ILIKE', $like)
                                        ->orWhere('last_name', 'ILIKE', $like)
                                        ->orWhere('email', 'ILIKE', $like);
                                }
                            );
                    });
                }
            )
            ->when(
                filled($validated['status'] ?? null),
                fn (Builder $builder) => $builder->where(
                    'status',
                    $validated['status']
                )
            )
            ->when(
                filled($validated['correction_type'] ?? null),
                fn (Builder $builder) => $builder->where(
                    'correction_type',
                    $validated['correction_type']
                )
            )
            ->when(
                filled($validated['date_from'] ?? null),
                fn (Builder $builder) => $builder->where(
                    'created_at', '>=', ManilaDay::startUtc($validated['date_from'])
                )
            )
            ->when(
                filled($validated['date_to'] ?? null),
                fn (Builder $builder) => $builder->where(
                    'created_at', '<', ManilaDay::nextStartUtc($validated['date_to'])
                )
            );

        $requests = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('correction-requests.index', [
            'requests' => $requests,
            'totalRequests' => CorrectionRequest::count(),
            'pendingRequests' => CorrectionRequest::pending()->count(),
            'approvedRequests' => CorrectionRequest::approved()->count(),
            'rejectedRequests' => CorrectionRequest::rejected()->count(),
            'executedRequests' => CorrectionRequest::executed()->count(),

            'correctionTypes' => CorrectionRequest::query()
                ->select('correction_type')
                ->distinct()
                ->orderBy('correction_type')
                ->pluck('correction_type'),

            'statuses' => CorrectionStatus::cases(),
        ]);
    }

    public function show(
        CorrectionRequest $correctionRequest
    ): View {
        $correctionRequest->load([
            'requester',
            'reviewer',
            'executor',
        ]);

        return view('correction-requests.show', [
            'correctionRequest' => $correctionRequest,
        ]);
    }

    public function approve(
        Request $request,
        CorrectionRequest $correctionRequest
    ): RedirectResponse {
        $validated = $request->validate([
            'review_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->correctionService->approve(
            reviewer: $request->user(),
            correctionRequestId: $correctionRequest->id,
            reviewNotes: $validated['review_notes'] ?? null,
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('correction-requests.show', $correctionRequest)
            ->with('success', 'Correction request approved successfully.');
    }

    public function reject(
        Request $request,
        CorrectionRequest $correctionRequest
    ): RedirectResponse {
        $validated = $request->validate([
            'review_notes' => ['required', 'string', 'max:5000'],
        ]);

        $this->correctionService->reject(
            reviewer: $request->user(),
            correctionRequestId: $correctionRequest->id,
            reviewNotes: $validated['review_notes'],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('correction-requests.show', $correctionRequest)
            ->with('success', 'Correction request rejected.');
    }

    public function execute(
        Request $request,
        CorrectionRequest $correctionRequest
    ): RedirectResponse {
        $this->correctionService->execute(
            executor: $request->user(),
            correctionRequestId: $correctionRequest->id,
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('correction-requests.show', $correctionRequest)
            ->with('success', $correctionRequest->entity_type === 'users'
                ? 'Correction request executed successfully. Employee information has been updated.'
                : 'Correction request executed successfully.');
    }
}
