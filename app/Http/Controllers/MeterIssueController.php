<?php

namespace App\Http\Controllers;

use App\Enums\MeterIssueStatus;
use App\Models\Concessionaire;
use App\Models\MeterIssue;
use App\Services\MeterIssueService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MeterIssueController extends Controller
{
    public function __construct(
        private readonly MeterIssueService $meterIssueService
    ) {}

    /**
     * Display meter issues with search, filters,
     * sorting and pagination.
     */
    public function index(Request $request)
    {
        $query = MeterIssue::query()
            ->with([
                'concessionaire',
                'reportedBy',
                'resolvedBy',
            ]);

        // ==========================================
        // SEARCH
        // Case-insensitive across SQLite and PostgreSQL.
        // ==========================================

        $search = trim($request->query('search', ''));

        if ($search !== '') {
            $searchTerm = mb_strtolower($search);

            $query->where(function ($q) use ($searchTerm) {
                $q->whereRaw(
                    'LOWER(meter_number) LIKE ?',
                    ['%' . $searchTerm . '%']
                )->orWhereRaw(
                    'LOWER(description) LIKE ?',
                    ['%' . $searchTerm . '%']
                );
            });
        }

        // ==========================================
        // STATUS FILTER
        // ==========================================

        $status = $request->query('status');

        if (in_array($status, MeterIssueStatus::values(), true)) {
            $query->where('status', $status);
        }

        // ==========================================
        // ISSUE TYPE FILTER
        // ==========================================

        $allowedTypes = [
            'LEAKAGE',
            'DAMAGED_METER',
            'FAULTY_READING',
            'TAMPERING',
            'NO_WATER_FLOW',
            'OTHER',
        ];

        $issueType = $request->query('issue_type');

        if (in_array($issueType, $allowedTypes, true)) {
            $query->where('issue_type', $issueType);
        }

        // ==========================================
        // METER NUMBER FILTER
        // ==========================================

        $meterNumber = trim(
            $request->query('meter_number', '')
        );

        if ($meterNumber !== '') {
            $query->where('meter_number', $meterNumber);
        }

        // ==========================================
        // SORTING
        // Only approved columns are sortable.
        // ==========================================

        $allowedSorts = [
            'reported_at',
            'meter_number',
            'issue_type',
            'status',
            'created_at',
        ];

        $sort = $request->query('sort', 'reported_at');

        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'reported_at';
        }

        $direction = strtolower(
            $request->query('direction', 'desc')
        );

        if (!in_array($direction, ['asc', 'desc'], true)) {
            $direction = 'desc';
        }

        // ==========================================
        // PAGINATION
        // ==========================================

        $issues = $query
            ->orderBy($sort, $direction)
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('meter-issues.index', [
            'issues' => $issues,
            'statuses' => MeterIssueStatus::cases(),
            'issueTypes' => $allowedTypes,
        ]);
    }

    /**
     * Display the meter issue reporting form.
     */
    public function create()
    {
        $meters = Concessionaire::query()
            ->with('serviceConnection')
            ->orderBy('meter_number')
            ->get();

        $issueTypes = [
            'LEAKAGE',
            'DAMAGED_METER',
            'FAULTY_READING',
            'TAMPERING',
            'NO_WATER_FLOW',
            'OTHER',
        ];

        return view('meter-issues.create', [
            'meters' => $meters,
            'issueTypes' => $issueTypes,
        ]);
    }

    /**
     * Save a newly reported meter issue.
     */
    public function store(Request $request)
    {
        $issue = $this->meterIssueService->report(
            $request->only([
                'meter_number',
                'issue_type',
                'description',
                'reported_at',
            ]),
            $request->user()
        );

        return redirect()
            ->route('meter-issues.show', $issue)
            ->with(
                'success',
                'Meter issue reported successfully.'
            );
    }

    /**
     * Display meter issue details.
     */
    public function show(MeterIssue $meterIssue)
    {
        $meterIssue->load([
            'concessionaire.serviceConnection',
            'reportedBy',
            'resolvedBy',
        ]);

        return view('meter-issues.show', [
            'issue' => $meterIssue,
            'statuses' => MeterIssueStatus::cases(),
        ]);
    }

    /**
     * Change the status of a meter issue.
     * This route must be restricted to administrators.
     */
    public function changeStatus(
        Request $request,
        MeterIssue $meterIssue
    ) {
        $validated = $request->validate([
            'status' => [
                'required',
                'string',
                Rule::enum(MeterIssueStatus::class),
            ],

            'resolution' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ]);

        $updatedIssue = $this->meterIssueService->changeStatus(
            $meterIssue,
            MeterIssueStatus::from($validated['status']),
            $request->user(),
            $validated['resolution'] ?? null
        );

        return redirect()
            ->route('meter-issues.show', $updatedIssue)
            ->with(
                'success',
                'Meter issue status updated successfully.'
            );
    }
}
