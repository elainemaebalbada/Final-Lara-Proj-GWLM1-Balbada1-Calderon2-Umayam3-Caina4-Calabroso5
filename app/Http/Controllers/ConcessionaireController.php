<?php

namespace App\Http\Controllers;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\ServiceConnection;
use App\Models\OwnershipHistory;
use App\Services\OwnershipTransferService;
use App\Services\AuditService;
use App\Services\ClassificationHistoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConcessionaireController extends Controller
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly ClassificationHistoryService $classificationHistoryService
    ) {}

    public function create(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $serviceConnections = ServiceConnection::query()
            ->where('status', ConnectionStatus::ACTIVE->value)
            ->orderBy('connection_number')
            ->get();

        $classifications = ConcessionaireClassification::active()
            ->orderBy('name')
            ->get();

        return view('concessionaires.create', compact(
            'serviceConnections',
            'classifications'
        ));
    }


    public function index(Request $request)
    {
        $query = Concessionaire::query()
            ->with([
                'serviceConnection',
                'classification',
            ]);



    // Search concessionaires (case-insensitive).
    $search = trim($request->query('search', ''));

    if ($search !== '') {

        // Split full-name searches into individual words.
        $searchTerms = preg_split(
            '/\s+/',
            mb_strtolower($search),
            -1,
            PREG_SPLIT_NO_EMPTY
        );

        // Every search term must match at least one searchable field.
        foreach ($searchTerms as $term) {

            $searchValue = '%' . $term . '%';

            $query->where(function ($q) use ($searchValue) {

                $q->whereRaw(
                    'LOWER(meter_number) LIKE ?',
                    [$searchValue]
                )
                ->orWhereRaw(
                    'LOWER(first_name) LIKE ?',
                    [$searchValue]
                )
                ->orWhereRaw(
                    'LOWER(middle_name) LIKE ?',
                    [$searchValue]
                )
                ->orWhereRaw(
                    'LOWER(last_name) LIKE ?',
                    [$searchValue]
                )
                ->orWhereRaw(
                    'LOWER(establishment_name) LIKE ?',
                    [$searchValue]
                )
                ->orWhereHas('serviceConnection', function ($connection) use ($searchValue) {

                    $connection->whereRaw(
                        'LOWER(connection_number) LIKE ?',
                        [$searchValue]
                    );

                });

            });

        }
    }


        // Filter by meter status.
        $status = $request->query('status');

        if (in_array($status, MeterStatus::values(), true)) {
            $query->where('status', $status);
        }

        // Allow only approved sortable columns.
        $allowedSorts = [
            'meter_number',
            'first_name',
            'last_name',
            'installation_date',
            'status',
        ];

        $sort = $request->query('sort', 'meter_number');

        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'meter_number';
        }

        $direction = strtolower($request->query('direction', 'asc'));

        if (!in_array($direction, ['asc', 'desc'], true)) {
            $direction = 'asc';
        }

        $query->orderBy($sort, $direction);

        // Paginate results and preserve search/filter parameters.
        $concessionaires = $query
            ->paginate(10)
            ->withQueryString();

        return view('concessionaires.index', compact(
            'concessionaires',
            'search',
            'status',
            'sort',
            'direction'
        ));
    }


    public function show(Concessionaire $concessionaire)
    {
        $concessionaire->load([
            'serviceConnection',
            'classification',
            'registeredBy',
        ]);

        $ownershipHistories = request()->user()?->isAdmin()
            ? OwnershipHistory::query()->where('meter_number', $concessionaire->meter_number)->with('finalReading')->orderByDesc('id')->get()
            : collect();
        $pendingTransfer = $ownershipHistories->firstWhere('status', OwnershipHistory::PENDING);

        return view('concessionaires.show', compact('concessionaire', 'ownershipHistories', 'pendingTransfer'));
    }


    public function edit(Concessionaire $concessionaire)
    {
        abort_unless(request()->user()?->isAdmin(), 403);

        return view('concessionaires.edit', compact(
            'concessionaire'
        ));
    }

    public function update(
        Request $request,
        Concessionaire $concessionaire
    ) {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'first_name' => [
                'required',
                'string',
                'max:100',
            ],

            'middle_name' => [
                'nullable',
                'string',
                'max:100',
            ],

            'last_name' => [
                'required',
                'string',
                'max:100',
            ],

            'establishment_name' => [
                'nullable',
                'string',
                'max:150',
            ],

            'contact_number' => [
                'nullable',
                'string',
                'max:30',
            ],
        ]);

        $actor = $request->user();

        DB::transaction(function () use (
            $concessionaire,
            $validated,
            $actor,
            $request
        ) {
            // Serialize profile snapshots with bill issuance on this connection.
            ServiceConnection::query()
                ->lockForUpdate()
                ->findOrFail($concessionaire->service_connection_id);
            OwnershipTransferService::assertNoPending($concessionaire->service_connection_id);
            $concessionaire = Concessionaire::query()
                ->lockForUpdate()
                ->findOrFail($concessionaire->meter_number);

            // Preserve the original values for audit logging.
            $oldValues = $concessionaire->only([
                'first_name',
                'middle_name',
                'last_name',
                'establishment_name',
                'contact_number',
            ]);

            // Update only permitted customer information.
            $concessionaire->update($validated);

            // Capture the updated values.
            $newValues = $concessionaire->fresh()->only([
                'first_name',
                'middle_name',
                'last_name',
                'establishment_name',
                'contact_number',
            ]);

            // Record the changes using the existing AuditService.
            $this->auditService->record(
                $actor,
                'UPDATE',
                'CONCESSIONAIRE',
                $concessionaire->meter_number,
                'Concessionaire customer information updated.',
                $oldValues,
                $newValues,
                null,
                $request->ip()
            );
        });

        return redirect()
            ->route('concessionaires.show', $concessionaire->meter_number)
            ->with(
                'success',
                'Concessionaire information updated successfully.'
            );
    }

    public function prepareTransfer(Request $request, Concessionaire $concessionaire, OwnershipTransferService $transfers)
    {
        $transfers->prepare($concessionaire, $request->user(), $request->all(), $request->ip());

        return redirect()->route('concessionaires.show', $concessionaire->meter_number)
            ->with('success', 'Final observation recorded. Ownership remains unchanged until billing and settlement are verified.');
    }

    public function completeTransfer(Request $request, Concessionaire $concessionaire, OwnershipHistory $ownershipHistory, OwnershipTransferService $transfers)
    {
        abort_unless($ownershipHistory->meter_number === $concessionaire->meter_number, 404);
        $data = $request->validate(['completion_reading' => 'required|string']);
        $transfers->complete($ownershipHistory, $request->user(), $data['completion_reading'], $request->ip());

        return redirect()->route('concessionaires.show', $concessionaire->meter_number)
            ->with('success', 'Ownership transfer completed.');
    }

    public function store(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'meter_number' => [
                'required',
                'string',
                'max:50',
                'regex:/^[0-9]+$/',
                Rule::unique('concessionaires', 'meter_number'),
            ],

            'service_connection_id' => [
                'required',
                'integer',
                Rule::exists('service_connections', 'id')
                    ->where('status', ConnectionStatus::ACTIVE->value),
            ],

            'classification_id' => [
                'required',
                'integer',
                Rule::exists('concessionaire_classifications', 'id')
                    ->where('status', 'ACTIVE'),
            ],

            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],

            'establishment_name' => [
                'nullable',
                'string',
                'max:150',
            ],

            'contact_number' => [
                'nullable',
                'string',
                'max:30',
            ],

            'installation_date' => [
                'required',
                'date',
                'before_or_equal:'.now('Asia/Manila')->toDateString(),
            ],

            'initial_reading' => [
                'required',
                'numeric',
                'decimal:0,3',
                'min:0',
                'max:99999999999.999',
            ],
        ]);

        $actor = $request->user();

        $concessionaire = DB::transaction(function () use (
            $validated,
            $actor,
            $request
        ) {
            $connection = ServiceConnection::query()
                ->whereKey($validated['service_connection_id'])
                ->lockForUpdate()
                ->firstOrFail();

            // Recheck registration eligibility under the connection lock.
            if ($connection->status !== ConnectionStatus::ACTIVE) {
                throw ValidationException::withMessages([
                    'service_connection_id' => 'The service connection must be active.',
                ]);
            }

            $classification = ConcessionaireClassification::query()
                ->whereKey($validated['classification_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if (! $classification->isActive()) {
                throw ValidationException::withMessages([
                    'classification_id' => 'The classification must be active for a new assignment.',
                ]);
            }

            $hasCurrentMeter = Concessionaire::query()
                ->where(
                    'service_connection_id',
                    $connection->id
                )
                ->where(
                    'status',
                    '!=',
                    MeterStatus::REPLACED->value
                )
                ->exists();

            if ($hasCurrentMeter) {
                throw ValidationException::withMessages([
                    'service_connection_id' => 'This service connection already has a current meter.',
                ]);
            }

            $concessionaire = Concessionaire::create([
                ...$validated,
                'status' => MeterStatus::ACTIVE->value,
                'registered_by' => $actor->id,
                'registered_at' => now(),
            ]);

            $assignment = $this->classificationHistoryService
                ->recordInitialAssignment($concessionaire, $actor);

            $this->auditService->record(
                $actor,
                'CREATE',
                'CONCESSIONAIRE',
                $concessionaire->meter_number,
                'New concessionaire and meter registered.',
                null,
                [
                    'meter_number' => $concessionaire->meter_number,
                    'service_connection_id' => $concessionaire->service_connection_id,
                    'classification_id' => $concessionaire->classification_id,
                    'classification_history_id' => $assignment->id,
                    'first_name' => $concessionaire->first_name,
                    'last_name' => $concessionaire->last_name,
                    'initial_reading' => $concessionaire->initial_reading,
                    'status' => $concessionaire->status->value,
                ],
                null,
                $request->ip()
            );

            return $concessionaire;
        });

        return redirect()
            ->route('dashboard')
            ->with(
                'success',
                'Concessionaire registered successfully.'
            );
    }
}
