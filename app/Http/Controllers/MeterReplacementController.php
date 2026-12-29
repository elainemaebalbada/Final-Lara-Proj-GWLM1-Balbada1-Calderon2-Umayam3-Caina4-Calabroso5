<?php

namespace App\Http\Controllers;

use App\Enums\MeterStatus;
use App\Models\Concessionaire;
use App\Models\MeterReplacement;
use App\Models\User;
use App\Services\MeterReplacementService;
use Illuminate\Http\Request;

class MeterReplacementController extends Controller
{
    public function __construct(
        private readonly MeterReplacementService $replacementService
    ) {}

    /**
     * Display meter replacement records.
     */
    public function index(Request $request)
    {
        $query = MeterReplacement::query()
            ->with([
                'oldMeter',
                'newMeter',
                'recordedBy',
            ]);

        // Search meter numbers and replacement reason.
        $search = trim(
            $request->query('search', '')
        );

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where(
                    'old_meter_number',
                    'ILIKE',
                    "%{$search}%"
                )
                ->orWhere(
                    'new_meter_number',
                    'ILIKE',
                    "%{$search}%"
                )
                ->orWhere(
                    'reason',
                    'ILIKE',
                    "%{$search}%"
                );
            });
        }

        // Filter by replacement date.
        $replacementDate = $request->query(
            'replacement_date'
        );

        if (
            is_string($replacementDate)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $replacementDate)
        ) {
            $query->where(
                'replacement_date',
                $replacementDate
            );
        }

        $replacements = $query
            ->orderByDesc('replacement_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('meter-replacements.index', [
            'replacements' => $replacements,
        ]);
    }

    /**
     * Display the meter replacement form.
     */
    public function create()
    {
        $meters = Concessionaire::query()
            ->with('serviceConnection')
            ->where('status', MeterStatus::ACTIVE->value)
            ->whereHas('serviceConnection', fn ($query) => $query->where('status', 'ACTIVE'))
            ->orderBy('meter_number')
            ->get();

        return view('meter-replacements.create', [
            'meters' => $meters,
        ]);
    }

    /**
     * Store a new meter replacement.
     */
    public function store(Request $request)
    {
        $request->validate([
            'old_meter_number' => [
                'required',
                'string',
                'max:50',
            ],

            'new_meter_number' => [
                'required',
                'string',
                'max:50',
                'different:old_meter_number',
                'regex:/^[0-9]+$/',
                'unique:concessionaires,meter_number',
            ],

            'replacement_date' => [
                'required',
                'date_format:Y-m-d',
                'before_or_equal:'.now('Asia/Manila')->toDateString(),
            ],

            'old_final_reading' => [
                'required',
                'numeric',
                'min:0',
                'decimal:0,3',
                'max:99999999999.999',
            ],

            'new_initial_reading' => [
                'required',
                'numeric',
                'min:0',
                'decimal:0,3',
                'max:99999999999.999',
            ],

            'reason' => [
                'required',
                'string',
                'min:5',
                'max:1000',
            ],
        ]);

        $actor = $request->user();

        abort_unless(
            $actor instanceof User,
            403
        );

        $replacement = $this->replacementService->replace(
            $request->only([
                'old_meter_number',
                'new_meter_number',
                'replacement_date',
                'old_final_reading',
                'new_initial_reading',
                'reason',
            ]),
            $actor,
            $request->ip()
        );

        return redirect()
            ->route('meter-replacements.show', $replacement)
            ->with(
                'success',
                'Meter replacement recorded successfully.'
            );
    }

    /**
     * Display meter replacement details.
     */
    public function show(MeterReplacement $meterReplacement)
    {
        $meterReplacement->load([
            'oldMeter.serviceConnection',
            'newMeter.serviceConnection',
            'recordedBy',
        ]);

        return view('meter-replacements.show', [
            'replacement' => $meterReplacement,
        ]);
    }
}
