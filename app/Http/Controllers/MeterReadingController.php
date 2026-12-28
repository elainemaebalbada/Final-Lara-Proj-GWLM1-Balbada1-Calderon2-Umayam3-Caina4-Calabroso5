<?php

namespace App\Http\Controllers;

use App\Enums\ReadingStatus;
use App\Enums\ReadingType;
use App\Enums\MeterStatus;
use App\Models\Concessionaire;
use App\Models\MeterReading;
use App\Services\MeterReadingService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MeterReadingController extends Controller
{
    public function __construct(
        private readonly MeterReadingService $meterReadingService
    ) {}

    /**
     * Display meter readings with search, filtering,
     * sorting, and pagination.
     */
    public function index(Request $request)
    {
        $query = MeterReading::query()
            ->with([
                'concessionaire',
                'recordedBy',
                'verifiedBy',
                'previousReading',
            ]);

        // Search meter number or concessionaire name.
        $search = trim($request->query('search', ''));

            if ($search !== '') {
            $value = '%' . mb_strtolower($search) . '%';

            $query->where(function ($q) use ($value) {
                $q->whereRaw('LOWER(meter_number) LIKE ?', [$value])
                    ->orWhereHas('concessionaire', function ($meterQuery) use ($value) {
                        $meterQuery->whereRaw(
                            'LOWER(first_name) LIKE ?',
                            [$value]
                        )
                        ->orWhereRaw(
                            'LOWER(last_name) LIKE ?',
                            [$value]
                        )
                        ->orWhereRaw(
                            'LOWER(establishment_name) LIKE ?',
                            [$value]
                        );
                    });
            });
        }

        // Filter by reading status.
        $status = $request->query('status');

        if (in_array($status, ReadingStatus::values(), true)) {
            $query->where('status', $status);
        }

        // Filter by reading type.
        $type = $request->query('reading_type');

        if (in_array($type, ReadingType::values(), true)) {
            $query->where('reading_type', $type);
        }

        // Filter by meter number.
        $meterNumber = $request->query('meter_number');

        if ($meterNumber) {
            $query->where('meter_number', $meterNumber);
        }

        // Filter by billing period.
        $billingPeriod = $request->query('billing_period');

        if ($billingPeriod) {
            $query->whereDate('billing_period', $billingPeriod);
        }

        // Approved sortable columns.
        $allowedSorts = [
            'meter_number',
            'reading_date',
            'billing_period',
            'reading_type',
            'status',
            'created_at',
        ];

        $sort = $request->query('sort', 'reading_date');

        if (! in_array($sort, $allowedSorts, true)) {
            $sort = 'reading_date';
        }

        $direction = $request->query('direction', 'desc');

        if (! in_array($direction, ['asc', 'desc'], true)) {
            $direction = 'desc';
        }

        $readings = $query
            ->orderBy($sort, $direction)
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('meter-readings.index', [
            'readings' => $readings,
            'statuses' => ReadingStatus::cases(),
            'types' => ReadingType::cases(),
            'filters' => $request->only([
                'search',
                'status',
                'reading_type',
                'meter_number',
                'billing_period',
                'sort',
                'direction',
            ]),
        ]);
    }

    /**
     * Display the reading registration form.
     */
    public function create()
    {
        $meters = Concessionaire::query()
            ->with('serviceConnection')
            ->whereIn('status', [
                MeterStatus::ACTIVE,
                MeterStatus::DISCONNECTED,
            ])
            ->orderBy('meter_number')
            ->get();

        return view('meter-readings.create', [
            'meters' => $meters,
            'types' => ReadingType::cases(),
        ]);
    }

    /**
     * Store a new reading.
     *
     * INITIAL, REGULAR, and RECONNECTION are handled
     * by their respective service operations.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'meter_number' => [
                'required',
                'string',
                'max:50',
                Rule::exists('concessionaires', 'meter_number'),
            ],

            'reading_type' => [
                'required',
                'string',
                Rule::in([
                    ReadingType::INITIAL->value,
                    ReadingType::REGULAR->value,
                    ReadingType::RECONNECTION->value,
                ]),
            ],

            'reading_date' => [
                'required',
                'date',
            ],

            'billing_period' => [
                'required_if:reading_type,REGULAR',
                'nullable',
                'date',
            ],

            'current_reading' => [
                'required_unless:reading_type,INITIAL',
                'nullable',
                'numeric',
                'min:0',
                'decimal:0,3',
            ],

            'reason' => [
                'required_if:reading_type,RECONNECTION',
                'nullable',
                'string',
                'min:5',
                'max:1000',
            ],

            'remarks' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ]);

        $actor = $request->user();

        $data = [
            'meter_number' => $validated['meter_number'],
            'reading_date' => $validated['reading_date'],
            'remarks' => $validated['remarks'] ?? null,
        ];

        $ipAddress = $request->ip();

        switch (ReadingType::from($validated['reading_type'])) {

            case ReadingType::INITIAL:

                $reading = $this->meterReadingService->createBaseline(
                    ReadingType::INITIAL,
                    $data,
                    $actor,
                    $ipAddress
                );

                $message = 'Initial meter baseline recorded successfully.';

                break;

            case ReadingType::REGULAR:

                $data['billing_period'] = $validated['billing_period'];
                $data['current_reading'] = $validated['current_reading'];

                $reading = $this->meterReadingService->createDraft(
                    $data,
                    $actor,
                    $ipAddress
                );

                $message = 'Regular meter reading draft created successfully.';

                break;

            case ReadingType::RECONNECTION:

                $data['current_reading'] = $validated['current_reading'];

                $reading = $this->meterReadingService->reconnect(
                    $data,
                    $actor,
                    $validated['reason'],
                    $ipAddress
                );

                $message = $reading->status === ReadingStatus::FLAGGED
                    ? 'Reconnection baseline recorded and flagged for administrator review.'
                    : 'Meter and service connection successfully reconnected.';

                break;

            default:

                abort(422, 'Unsupported reading type.');
        }

        return redirect()
            ->route('meter-readings.show', $reading)
            ->with('success', $message);
    }

    /**
     * Display meter reading details.
     */
    public function show(MeterReading $meterReading)
    {
        $meterReading->load([
            'concessionaire.serviceConnection',
            'recordedBy',
            'verifiedBy',
            'previousReading.recordedBy',
            'subsequentReadings',
        ]);

        return view('meter-readings.show', [
            'reading' => $meterReading,
        ]);
    }

    /**
     * Submit a regular reading draft.
     */
    public function submit(
        Request $request,
        MeterReading $meterReading
    ) {
        $reading = $this->meterReadingService->submit(
            $meterReading,
            $request->user(),
            $request->ip()
        );

        $message = $reading->status === ReadingStatus::FLAGGED
            ? 'Reading submitted and flagged for abnormal consumption review.'
            : 'Reading submitted successfully.';

        return redirect()
            ->route('meter-readings.show', $reading)
            ->with('success', $message);
    }

    /**
     * Clear an abnormal reading flag.
     *
     * Only administrators may perform this operation.
     */
    public function clearFlag(
        Request $request,
        MeterReading $meterReading
    ) {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'reason' => [
                'required',
                'string',
                'min:5',
                'max:1000',
            ],
        ]);

        $reading = $this->meterReadingService->clearFlag(
            $meterReading,
            $request->user(),
            $validated['reason'],
            $request->ip()
        );

        return redirect()
            ->route('meter-readings.show', $reading)
            ->with(
                'success',
                'Abnormal reading flag cleared successfully.'
            );
    }

    /**
     * Complete an abnormal reconnection after
     * its flag has been reviewed and cleared.
     */
    public function completeReconnection(
        Request $request,
        MeterReading $meterReading
    ) {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'reason' => [
                'required',
                'string',
                'min:5',
                'max:1000',
            ],
        ]);

        $reading = $this->meterReadingService->completeReconnection(
            $meterReading,
            $request->user(),
            $validated['reason'],
            $request->ip()
        );

        return redirect()
            ->route('meter-readings.show', $reading)
            ->with(
                'success',
                'Reconnection completed. Meter and service connection are now active.'
            );
    }
}
