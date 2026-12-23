<?php

namespace App\Http\Controllers;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\ServiceConnection;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConcessionaireController extends Controller
{
    public function __construct(
        private readonly AuditService $auditService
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
                'before_or_equal:today',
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
