<?php

namespace App\Http\Controllers;

use App\Models\ConcessionaireClassification;
use App\Models\WaterRate;
use App\Services\WaterRateActivationService;
use App\Services\WaterRateEffectivePeriodService;
use App\Services\WaterRateTierValidationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WaterRateController extends Controller
{
    public function __construct(
        private WaterRateTierValidationService $tierValidator,
        private WaterRateEffectivePeriodService $periodValidator,
        private WaterRateActivationService $activationService
    ) {}

    /**
     * Display water tariffs with search, filtering, sorting and pagination.
     */
    public function index(Request $request): View
    {
        abort_unless(
            $request->user()?->isAdmin()
                || $request->user()?->isTreasurer(),
            403
        );

        $query = WaterRate::query()
            ->with(['classification', 'tiers'])
            ->withCount('tiers');

        // Search by tariff name, classification code or classification name.
        $searchInput = $request->input('search');

        if (is_string($searchInput) && trim($searchInput) !== '') {
            $search = '%'.mb_strtolower(trim($searchInput)).'%';

            $query->where(function ($builder) use ($search) {
                $builder->whereRaw('LOWER(name) LIKE ?', [$search])
                    ->orWhereHas('classification', function ($classification) use ($search) {
                        $classification->whereRaw('LOWER(code) LIKE ?', [$search])
                            ->orWhereRaw('LOWER(name) LIKE ?', [$search]);
                    });
            });
        }

        // Filter by tariff status.
        $allowedStatuses = [
            'DRAFT',
            'SCHEDULED',
            'ACTIVE',
            'SUPERSEDED',
            'CANCELLED',
        ];

        $statusInput = $request->input('status');

        if (
            is_string($statusInput)
            && in_array($statusInput, $allowedStatuses, true)
        ) {
            $query->where('status', $statusInput);
        }

        // Filter by classification.
        $classificationInput = $request->input('classification_id');

        if (
            is_scalar($classificationInput)
            && filter_var($classificationInput, FILTER_VALIDATE_INT) !== false
        ) {
            $query->where('classification_id', $classificationInput);
        }

        // Only allow approved sorting columns.
        $allowedSortColumns = [
            'name' => 'name',
            'classification' => 'classification',
            'version' => 'version',
            'effective_from' => 'effective_from',
            'status' => 'status',
            'created_at' => 'created_at',
        ];

        $sortInput = $request->input('sort_by', 'effective_from');

        $sortBy = is_string($sortInput)
            ? $sortInput
            : 'effective_from';

        if (! array_key_exists($sortBy, $allowedSortColumns)) {
            $sortBy = 'effective_from';
        }

        // Only allow ascending or descending sorting.
        $directionInput = $request->input('sort_direction', 'desc');

        $sortDirection = is_string($directionInput)
            ? strtolower($directionInput)
            : 'desc';

        if (! in_array($sortDirection, ['asc', 'desc'], true)) {
            $sortDirection = 'desc';
        }

        // Apply the selected sorting.
        if ($sortBy === 'classification') {
            $query->orderBy(
                ConcessionaireClassification::query()
                    ->select('name')
                    ->whereColumn(
                        'concessionaire_classifications.id',
                        'water_rates.classification_id'
                    ),
                $sortDirection
            );
        } else {
            $query->orderBy(
                $allowedSortColumns[$sortBy],
                $sortDirection
            );
        }

        // Stable secondary ordering.
        if ($sortBy === 'effective_from') {
            $query->orderByDesc('version');
        }

        $query->orderByDesc('id');

        $waterRates = $query
            ->paginate(10)
            ->withQueryString();

        $classifications = ConcessionaireClassification::query()
            ->orderBy('name')
            ->get();

        $statistics = [
            'total' => WaterRate::count(),
            'draft' => WaterRate::where('status', WaterRate::STATUS_DRAFT)->count(),
            'scheduled' => WaterRate::where('status', WaterRate::STATUS_SCHEDULED)->count(),
            'active' => WaterRate::where('status', WaterRate::STATUS_ACTIVE)->count(),
        ];

        return view('water-rates.index', compact(
            'waterRates',
            'classifications',
            'statistics',
            'sortBy',
            'sortDirection'
        ));
    }

    /**
     * Display the tariff creation form.
     */
    public function create(): View
    {
        $this->authorizeAdmin();

        $classifications = ConcessionaireClassification::query()
            ->where('status', 'ACTIVE')
            ->orderBy('name')
            ->get();

        return view('water-rates.create', compact('classifications'));
    }

    /**
     * Store a new tariff draft with validated progressive tiers.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'classification_id' => [
                'required',
                'integer',
                'exists:concessionaire_classifications,id',
            ],
            'name' => ['required', 'string', 'max:150'],
            'effective_from' => [
                'required',
                'date_format:Y-m-d',
                function ($attribute, $value, $fail) {
                    if (date('d', strtotime($value)) !== '01') {
                        $fail('The effective start date must be the first day of a month.');
                    }
                },
            ],
            'effective_until' => [
                'nullable',
                'date_format:Y-m-d',
                function ($attribute, $value, $fail) {
                    if (
                        $value !== null
                        && date('d', strtotime($value)) !== '01'
                    ) {
                        $fail('The effective end date must be the first day of a month.');
                    }
                },
            ],
            'description' => ['nullable', 'string'],
            'tiers' => ['required', 'array', 'min:1'],
            'tiers.*.tier_order' => ['required', 'integer', 'min:1'],
            'tiers.*.lower_bound' => ['required', 'numeric', 'min:0'],
            'tiers.*.upper_bound' => ['present', 'nullable', 'numeric', 'min:0'],
            'tiers.*.rate_per_m3' => ['required', 'numeric', 'min:0'],
        ]);

        $validated['effective_until'] ??= null;

        if (
            $validated['effective_until'] !== null
            && $validated['effective_until'] <= $validated['effective_from']
        ) {
            throw ValidationException::withMessages([
                'effective_until' => 'The effective end date must be later than the start date.',
            ]);
        }

        $tiers = $this->tierValidator->validate($validated['tiers']);

        DB::transaction(function () use ($validated, $tiers, $request) {
            $classification = ConcessionaireClassification::query()
                ->lockForUpdate()
                ->findOrFail($validated['classification_id']);

            if ($classification->status !== 'ACTIVE') {
                throw ValidationException::withMessages([
                    'classification_id' => 'Inactive classifications cannot receive new tariffs.',
                ]);
            }

            $this->periodValidator->assertNoOverlap(
                $classification->id,
                $validated['effective_from'],
                $validated['effective_until'],
                allowActiveReplacement: true
            );

            $version = (int) WaterRate::query()
                ->where('classification_id', $classification->id)
                ->max('version') + 1;

            $waterRate = WaterRate::create([
                'classification_id' => $classification->id,
                'name' => trim($validated['name']),
                'version' => $version,
                'effective_from' => $validated['effective_from'],
                'effective_until' => $validated['effective_until'],
                'status' => WaterRate::STATUS_DRAFT,
                'description' => $validated['description'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            $waterRate->tiers()->createMany($tiers);
        });

        return redirect()
            ->route('water-rates.index')
            ->with('success', 'Water tariff draft created successfully.');
    }

    /**
     * Display an eligible draft for editing.
     */
    public function edit(WaterRate $waterRate): View
    {
        $this->authorizeAdmin();
        $this->ensureEditable($waterRate);

        $waterRate->load(['classification', 'tiers']);

        return view('water-rates.edit', compact('waterRate'));
    }

    /**
     * Update an eligible draft and replace its tier structure.
     */
    public function update(
        Request $request,
        WaterRate $waterRate
    ): RedirectResponse {
        $this->authorizeAdmin();
        $this->ensureEditable($waterRate);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'effective_from' => [
                'required',
                'date_format:Y-m-d',
                function ($attribute, $value, $fail) {
                    if (date('d', strtotime($value)) !== '01') {
                        $fail('The effective start date must be the first day of a month.');
                    }
                },
            ],
            'effective_until' => [
                'nullable',
                'date_format:Y-m-d',
                function ($attribute, $value, $fail) {
                    if (
                        $value !== null
                        && date('d', strtotime($value)) !== '01'
                    ) {
                        $fail('The effective end date must be the first day of a month.');
                    }
                },
            ],
            'description' => ['nullable', 'string'],
            'tiers' => ['required', 'array', 'min:1'],
            'tiers.*.tier_order' => ['required', 'integer', 'min:1'],
            'tiers.*.lower_bound' => ['required', 'numeric', 'min:0'],
            'tiers.*.upper_bound' => ['present', 'nullable', 'numeric', 'min:0'],
            'tiers.*.rate_per_m3' => ['required', 'numeric', 'min:0'],
        ]);

        $validated['effective_until'] ??= null;

        if (
            $validated['effective_until'] !== null
            && $validated['effective_until'] <= $validated['effective_from']
        ) {
            throw ValidationException::withMessages([
                'effective_until' => 'The effective end date must be later than the start date.',
            ]);
        }

        $tiers = $this->tierValidator->validate($validated['tiers']);

        DB::transaction(function () use ($waterRate, $validated, $tiers) {
            ConcessionaireClassification::query()
                ->lockForUpdate()
                ->findOrFail($waterRate->classification_id);

            $lockedRate = WaterRate::query()
                ->lockForUpdate()
                ->findOrFail($waterRate->id);

            if (! $lockedRate->isDraft()) {
                abort(403, 'Only draft tariffs can be edited.');
            }

            $this->periodValidator->assertNoOverlap(
                $lockedRate->classification_id,
                $validated['effective_from'],
                $validated['effective_until'],
                $lockedRate->id,
                allowActiveReplacement: true
            );

            $lockedRate->update([
                'name' => trim($validated['name']),
                'effective_from' => $validated['effective_from'],
                'effective_until' => $validated['effective_until'],
                'description' => $validated['description'] ?? null,
            ]);

            $lockedRate->tiers()->delete();
            $lockedRate->tiers()->createMany($tiers);
        });

        return redirect()
            ->route('water-rates.index')
            ->with('success', 'Water tariff draft updated successfully.');
    }

    /**
     * Activate or schedule an approved draft tariff.
     */
    public function activate(
        Request $request,
        WaterRate $waterRate
    ): RedirectResponse {
        $this->authorizeAdmin();

        $activatedRate = $this->activationService->activate(
            $waterRate,
            $request->user(),
            $request->ip()
        );

        if ($activatedRate->status === WaterRate::STATUS_SCHEDULED) {
            return redirect()
                ->route('water-rates.index')
                ->with(
                    'success',
                    'Water tariff successfully approved and scheduled for future activation.'
                );
        }

        return redirect()
            ->route('water-rates.index')
            ->with(
                'success',
                'Water tariff successfully activated.'
            );
    }

    /**
     * Delete an eligible unused draft.
     */
    public function destroy(WaterRate $waterRate): RedirectResponse
    {
        $this->authorizeAdmin();
        $this->ensureEditable($waterRate);

        DB::transaction(function () use ($waterRate) {
            ConcessionaireClassification::query()
                ->lockForUpdate()
                ->findOrFail($waterRate->classification_id);

            $lockedRate = WaterRate::query()
                ->lockForUpdate()
                ->findOrFail($waterRate->id);

            if (! $lockedRate->isDraft()) {
                abort(403, 'Only draft tariffs can be deleted.');
            }

            $lockedRate->delete();
        });

        return redirect()
            ->route('water-rates.index')
            ->with('success', 'Water tariff draft deleted successfully.');
    }

    /**
     * Ensure that only draft tariffs can be modified or deleted.
     */
    private function ensureEditable(WaterRate $waterRate): void
    {
        abort_unless(
            $waterRate->isDraft(),
            403,
            'Only draft tariffs can be modified or deleted.'
        );
    }

    /**
     * Restrict tariff management to administrators.
     */
    private function authorizeAdmin(): void
    {
        abort_unless(
            auth()->user()?->isAdmin(),
            403,
            'Only administrators can manage water tariffs.'
        );
    }
}
