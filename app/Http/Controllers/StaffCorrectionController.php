<?php

namespace App\Http\Controllers;

use App\Models\CorrectionRequest;
use App\Services\CorrectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffCorrectionController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $requests = CorrectionRequest::query()
            ->where('requested_by', $user->id)
            ->where('entity_type', 'users')
            ->where('entity_key', (string) $user->id)
            ->whereIn('correction_type', array_map('strtoupper', array_keys(CorrectionService::PROFILE_FIELDS)))
            ->latest('id')
            ->paginate(10);

        return view('staff-corrections.index', [
            'employee' => $user,
            'fields' => CorrectionService::PROFILE_FIELDS,
            'requests' => $requests,
        ]);
    }

    public function store(Request $request, CorrectionService $service): RedirectResponse
    {
        $data = $request->validate([
            'field' => ['required', 'string', Rule::in(array_keys(CorrectionService::PROFILE_FIELDS))],
            'value' => ['present', 'nullable', 'string'],
            'reason' => ['required', 'string', 'max:2000'],
            'entity_key' => ['missing'],
            'entity_type' => ['missing'],
            'requested_by' => ['missing'],
            'original_values' => ['missing'],
            'status' => ['missing'],
        ]);

        $field = $data['field'];
        $correction = $service->submit(
            requester: $request->user(),
            entityType: 'users',
            entityKey: (string) $request->user()->id,
            correctionType: strtoupper($field),
            reason: $data['reason'],
            requestedChanges: [$field => $data['value']],
            originalValues: [], // The service reads the locked employee record.
            ipAddress: $request->ip(),
        );

        return redirect()->route('staff-corrections.index')
            ->with('success', "Request {$correction->number} submitted for review.");
    }
}
