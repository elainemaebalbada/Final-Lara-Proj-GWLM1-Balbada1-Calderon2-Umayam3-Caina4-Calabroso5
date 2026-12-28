<?php

namespace App\Http\Controllers;

use App\Models\ClassificationHistory;
use App\Models\ConcessionaireClassification;
use App\Services\ClassificationHistoryService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClassificationHistoryController extends Controller
{
    /**
     * Display classification history with search and filters.
     */
    public function index(
        Request $request,
        ClassificationHistoryService $historyService
    ): View {
        abort_unless(
            $request->user()?->isAdmin(),
            403,
            'Only administrators can view classification history.'
        );

        $filters = $request->only([
            'meter_number',
            'classification_id',
            'date_from',
            'date_to',
        ]);

        $history = $historyService->searchHistory(
            $filters,
            10
        );

        $classifications = ConcessionaireClassification::query()
            ->orderBy('name')
            ->get();

        $statistics = [
            'total' => ClassificationHistory::count(),

            'meters' => ClassificationHistory::query()
                ->distinct('meter_number')
                ->count('meter_number'),
        ];

        return view('classifications.history', compact(
            'history',
            'classifications',
            'statistics'
        ));
    }
}
