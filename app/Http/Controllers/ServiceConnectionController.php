<?php

namespace App\Http\Controllers;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Enums\ReadingType;
use App\Models\ConnectionStatusHistory;
use App\Models\ServiceConnection;
use App\Services\AuditService;
use App\Services\LifecycleReadingService;
use App\Support\WaterOperationsAccess;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ServiceConnectionController extends Controller
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly LifecycleReadingService $lifecycleReadings,
    ) {}

    /**
     * Display service connections.
     */
    public function index(Request $request)
    {
        $query = ServiceConnection::query()
            ->with('registeredBy');

        // Search service connections.
        $search = trim($request->query('search', ''));

        if ($search !== '') {
            $terms = preg_split(
                '/\s+/',
                mb_strtolower($search),
                -1,
                PREG_SPLIT_NO_EMPTY
            );

            foreach ($terms as $term) {
                $value = '%'.$term.'%';

                $query->where(function ($q) use ($value) {
                    $q->whereRaw(
                        'LOWER(connection_number) LIKE ?',
                        [$value]
                    )
                    ->orWhereRaw(
                        'LOWER(service_address) LIKE ?',
                        [$value]
                    )
                    ->orWhereRaw(
                        'LOWER(barangay) LIKE ?',
                        [$value]
                    );
                });
            }
        }

        // Filter by connection status.
        $status = $request->query('status');

        if (in_array($status, ConnectionStatus::values(), true)) {
            $query->where('status', $status);
        }

        // Approved sortable columns.
        $allowedSorts = [
            'connection_number',
            'barangay',
            'connection_date',
            'status',
        ];

        $sort = $request->query(
            'sort',
            'connection_number'
        );

        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'connection_number';
        }

        $direction = strtolower(
            $request->query('direction', 'asc')
        );

        if (!in_array($direction, ['asc', 'desc'], true)) {
            $direction = 'asc';
        }

        $query->orderBy($sort, $direction);

        $serviceConnections = $query
            ->paginate(10)
            ->withQueryString();

        return view(
            'service-connections.index',
            compact(
                'serviceConnections',
                'search',
                'status',
                'sort',
                'direction'
            )
        );
    }

    /**
     * Display the registration form.
     */
    public function create(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        return view('service-connections.create');
    }

    /**
     * Save a new service connection.
     */
    public function store(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'connection_number' => [
                'required',
                'string',
                'max:40',
                'regex:/^[A-Za-z0-9-]+$/',
                Rule::unique(
                    'service_connections',
                    'connection_number'
                ),
            ],

            'service_address' => [
                'required',
                'string',
                'max:1000',
            ],

            'barangay' => [
                'required',
                'string',
                'max:100',
            ],

            'connection_date' => [
                'required',
                'date',
                'before_or_equal:'.now('Asia/Manila')->toDateString(),
            ],
        ]);

        $actor = $request->user();

        $connection = ServiceConnection::create([
            ...$validated,
            'status' => ConnectionStatus::ACTIVE->value,
            'registered_by' => $actor->id,
            'current_ownership_version' => 1,
        ]);

        $this->auditService->record(
            $actor,
            'CREATE',
            'SERVICE_CONNECTION',
            $connection->id,
            'New service connection registered.',
            null,
            [
                'connection_number' => $connection->connection_number,
                'service_address' => $connection->service_address,
                'barangay' => $connection->barangay,
                'connection_date' => $connection->connection_date
                    ->toDateString(),
                'status' => $connection->status->value,
            ],
            null,
            $request->ip()
        );

        return redirect()
            ->route('service-connections.show', $connection)
            ->with(
                'success',
                'Service connection registered successfully.'
            );
    }

    /**
     * Display service connection details.
     */
    public function show(
        Request $request,
        ServiceConnection $serviceConnection
    ) {
        $serviceConnection->load([
            'registeredBy',
            'concessionaires.classification',
            'statusHistories.authorizedBy',
            'statusHistories.finalReading',
            'statusHistories.baselineReading',
        ]);

        return view(
            'service-connections.show',
            compact('serviceConnection')
        );
    }

    /**
     * Display the edit form.
     */
    public function edit(
        Request $request,
        ServiceConnection $serviceConnection
    ) {
        abort_unless($request->user()?->isAdmin(), 403);

        return view(
            'service-connections.edit',
            compact('serviceConnection')
        );
    }

    /**
     * Update editable service connection information.
     *
     * Status, registration ownership, and ownership version
     * are deliberately excluded from ordinary editing.
     */
    public function update(
        Request $request,
        ServiceConnection $serviceConnection
    ) {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'connection_number' => [
                'required',
                'string',
                'max:40',
                'regex:/^[A-Za-z0-9-]+$/',
                Rule::unique(
                    'service_connections',
                    'connection_number'
                )->ignore($serviceConnection->id),
            ],

            'service_address' => [
                'required',
                'string',
                'max:1000',
            ],

            'barangay' => [
                'required',
                'string',
                'max:100',
            ],

            'connection_date' => [
                'required',
                'date',
                'before_or_equal:'.now('Asia/Manila')->toDateString(),
            ],
        ]);

        $oldValues = [
            'connection_number' => $serviceConnection->connection_number,
            'service_address' => $serviceConnection->service_address,
            'barangay' => $serviceConnection->barangay,
            'connection_date' => $serviceConnection->connection_date
                ->toDateString(),
        ];

        $serviceConnection->update($validated);

        $this->auditService->record(
            $request->user(),
            'UPDATE',
            'SERVICE_CONNECTION',
            $serviceConnection->id,
            'Service connection information updated.',
            $oldValues,
            [
                'connection_number' => $serviceConnection->connection_number,
                'service_address' => $serviceConnection->service_address,
                'barangay' => $serviceConnection->barangay,
                'connection_date' => $serviceConnection->connection_date
                    ->toDateString(),
            ],
            null,
            $request->ip()
        );

        return redirect()
            ->route('service-connections.show', $serviceConnection)
            ->with(
                'success',
                'Service connection updated successfully.'
            );
    }

    /**
     * Change the status of a service connection.
     *
     * Only administrators may perform this action.
     * Every successful change creates a permanent history
     * record and an audit record.
     */
    public function changeStatus(
        Request $request,
        ServiceConnection $serviceConnection
    ) {
        abort_unless(WaterOperationsAccess::allows($request->user(), 'administer'), 403);

        $validated = $request->validate([
            'status' => [
                'required',
                'string',
                Rule::in(ConnectionStatus::values()),
            ],

            'final_reading' => ['nullable', 'string', 'regex:/^\d{1,11}(?:\.\d{1,3})?$/D'],

            'reason' => [
                'required',
                'string',
                'min:5',
                'max:1000',
            ],
        ]);

        $actor = $request->user();

        DB::transaction(function () use (
            $validated,
            $serviceConnection,
            $actor,
            $request
        ) {
            // Lock the connection to prevent simultaneous changes.
            $connection = ServiceConnection::query()
                ->whereKey($serviceConnection->id)
                ->lockForUpdate()
                ->firstOrFail();

            $previousStatus = $connection->status;

            $newStatus = ConnectionStatus::from(
                $validated['status']
            );

            // Prevent duplicate transitions.
            if ($previousStatus === $newStatus) {
                throw ValidationException::withMessages([
                    'status' => 'The service connection already has this status.',
                ]);
            }

            $meters = $connection->concessionaires()
                ->where('status', '!=', MeterStatus::REPLACED->value)
                ->orderBy('meter_number')->lockForUpdate()->get();
            if ($meters->count() > 1) {
                throw ValidationException::withMessages(['status' => 'Resolve conflicting current meter registrations first.']);
            }

            $meter = $meters->first();
            $meterNumber = $meter?->meter_number;
            $final = null;
            $oldMeterStatus = $meter?->status->value;
            $reason = trim($validated['reason']);
            if (mb_strlen($reason) < 5) {
                throw ValidationException::withMessages(['reason' => 'A meaningful reason is required.']);
            }

            // Installed connections cannot reactivate through a generic status update.
            if ($newStatus === ConnectionStatus::ACTIVE
                && ($meter || $previousStatus === ConnectionStatus::DISCONNECTED)) {
                throw ValidationException::withMessages([
                    'status' => 'Reactivation requires an authorized baseline reading workflow.',
                ]);
            }

            if ($meter) {
                if ($meter->status->value !== $previousStatus->value) {
                    throw ValidationException::withMessages(['status' => 'Meter and connection status conflict; review the existing lifecycle records first.']);
                }
                if ($previousStatus === ConnectionStatus::INACTIVE) {
                    throw ValidationException::withMessages(['status' => 'A closed metered connection cannot change status through this operation.']);
                }
                if (! isset($validated['final_reading']) || $validated['final_reading'] === '') {
                    throw ValidationException::withMessages(['final_reading' => 'Enter the actual observed final reading. Never estimate it.']);
                }

                $type = $newStatus === ConnectionStatus::DISCONNECTED
                    ? ReadingType::DISCONNECTION_FINAL
                    : ReadingType::CLOSURE_FINAL;

                // The status is effective now, so record today's actual observation.
                $final = $this->lifecycleReadings->recordFinal(
                    $meter, $actor, $type, now('Asia/Manila')->toDateString(),
                    $validated['final_reading'], $reason, 'final_reading', 'final_reading'
                );
                $meter->update(['status' => MeterStatus::from($newStatus->value)]);
            } elseif (isset($validated['final_reading'])) {
                throw ValidationException::withMessages(['final_reading' => 'An unmetered connection has no meter observation to record.']);
            }

            // Update the connection status.
            $connection->status = $newStatus;
            $connection->save();

            // Create permanent status history.
            ConnectionStatusHistory::create([
                'service_connection_id' => $connection->id,
                'meter_number' => $meterNumber,
                'final_reading_id' => $final?->id,
                'previous_status' => $previousStatus->value,
                'new_status' => $newStatus->value,
                'effective_at' => now(),
                'reason' => trim($validated['reason']),
                'authorized_by' => $actor->id,
            ]);

            // Record the status change in the audit system.
            $this->auditService->record(
                $actor,
                'STATUS_CHANGE',
                'SERVICE_CONNECTION',
                $connection->id,
                'Service connection status changed.',
                [
                    'status' => $previousStatus->value,
                    ...($meter ? ['meter_status' => $oldMeterStatus] : []),
                ],
                [
                    'status' => $newStatus->value,
                    ...($meter ? [
                        'meter_status' => $meter->status->value,
                        'final_reading_id' => $final?->id,
                        'final_reading' => $final?->current_reading,
                        'consumption' => $final?->consumption,
                    ] : []),
                ],
                trim($validated['reason']),
                $request->ip()
            );
        });

        return redirect()
            ->route('service-connections.show', $serviceConnection)
            ->with(
                'success',
                'Service connection status updated successfully.'
            );
    }
}
