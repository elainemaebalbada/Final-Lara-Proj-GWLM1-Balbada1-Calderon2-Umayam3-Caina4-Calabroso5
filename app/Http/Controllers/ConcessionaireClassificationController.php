<?php

namespace App\Http\Controllers;

use App\Models\ConcessionaireClassification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ConcessionaireClassificationController extends Controller
{
    /**
     * Display classifications with search, filtering,
     * sorting, and pagination.
     */
    public function index(Request $request): View
    {
        $query = ConcessionaireClassification::query();

        // Search by classification code or name.
        $search = $request->input('search');

        if (is_string($search) && trim($search) !== '') {
            $searchTerm = '%'.mb_strtolower(trim($search)).'%';

            $query->where(function ($builder) use ($searchTerm) {
                $builder->whereRaw(
                    'LOWER(code) LIKE ?',
                    [$searchTerm]
                )->orWhereRaw(
                    'LOWER(name) LIKE ?',
                    [$searchTerm]
                );
            });
        }

        // Filter by classification status.
        $status = $request->input('status');

        if (
            is_string($status) &&
            in_array($status, ['ACTIVE', 'INACTIVE'], true)
        ) {
            $query->where('status', $status);
        }

        // Allow only approved sorting columns.
        $allowedSortColumns = [
            'name' => 'name',
            'code' => 'code',
            'status' => 'status',
            'created_at' => 'created_at',
        ];

        $sortBy = $request->input('sort_by', 'name');

        if (
            ! is_string($sortBy) ||
            ! array_key_exists($sortBy, $allowedSortColumns)
        ) {
            $sortBy = 'name';
        }

        // Allow only ascending or descending order.
        $sortDirection = $request->input(
            'sort_direction',
            'asc'
        );

        if (
            ! is_string($sortDirection) ||
            ! in_array(strtolower($sortDirection), ['asc', 'desc'], true)
        ) {
            $sortDirection = 'asc';
        } else {
            $sortDirection = strtolower($sortDirection);
        }

        // Apply sorting with a stable secondary order.
        $sortColumn = $allowedSortColumns[$sortBy];

        $query->orderBy($sortColumn, $sortDirection)
            ->orderBy('id', 'asc');

        $classifications = $query
            ->paginate(10)
            ->withQueryString();

        // Classification statistics.
        $statistics = [
            'total' => ConcessionaireClassification::count(),

            'active' => ConcessionaireClassification::where(
                'status',
                ConcessionaireClassification::STATUS_ACTIVE
            )->count(),

            'inactive' => ConcessionaireClassification::where(
                'status',
                ConcessionaireClassification::STATUS_INACTIVE
            )->count(),
        ];

        return view('classifications.index', compact(
            'classifications',
            'statistics',
            'sortBy',
            'sortDirection'
        ));
    }

    /**
     * Display the classification creation form.
     */
    public function create(): View
    {
        $this->authorizeAdmin();

        return view('classifications.create');
    }

    /**
     * Store a new classification.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAdmin();

        $request->merge([
            'code' => strtoupper(trim($request->input('code', ''))),
            'name' => trim($request->input('name', '')),
        ]);

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Za-z0-9_-]+$/',
                'unique:concessionaire_classifications,code',
            ],
            'name' => [
                'required',
                'string',
                'max:100',
                'unique:concessionaire_classifications,name',
            ],
            'description' => [
                'nullable',
                'string',
            ],
        ]);

        $validated['status'] =
            ConcessionaireClassification::STATUS_ACTIVE;

        $validated['created_by'] = $request->user()->id;

        ConcessionaireClassification::create($validated);

        return redirect()
            ->route('classifications.index')
            ->with('success', 'Classification created successfully.');
    }

    /**
     * Display the classification editing form.
     */
    public function edit(
        ConcessionaireClassification $classification
    ): View {
        $this->authorizeAdmin();

        return view('classifications.edit', compact('classification'));
    }

    /**
     * Update classification information.
     */
    public function update(
        Request $request,
        ConcessionaireClassification $classification
    ): RedirectResponse {
        $this->authorizeAdmin();

        $request->merge([
            'code' => strtoupper(trim($request->input('code', ''))),
            'name' => trim($request->input('name', '')),
        ]);

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('concessionaire_classifications', 'code')
                    ->ignore($classification->id),
            ],
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('concessionaire_classifications', 'name')
                    ->ignore($classification->id),
            ],
            'description' => [
                'nullable',
                'string',
            ],
        ]);

        $classification->update($validated);

        return redirect()
            ->route('classifications.index')
            ->with('success', 'Classification updated successfully.');
    }

    /**
     * Activate or deactivate a classification.
     */
    public function toggleStatus(
        ConcessionaireClassification $classification
    ): RedirectResponse {
        $this->authorizeAdmin();

        $classification->update([
            'status' => $classification->isActive()
                ? ConcessionaireClassification::STATUS_INACTIVE
                : ConcessionaireClassification::STATUS_ACTIVE,
        ]);

        $message = $classification->isActive()
            ? 'Classification activated successfully.'
            : 'Classification deactivated successfully.';

        return redirect()
            ->route('classifications.index')
            ->with('success', $message);
    }

    /**
     * Restrict management operations to administrators.
     */
    private function authorizeAdmin(): void
    {
        abort_unless(
            auth()->user()?->isAdmin(),
            403,
            'Only administrators can manage classifications.'
        );
    }
}
