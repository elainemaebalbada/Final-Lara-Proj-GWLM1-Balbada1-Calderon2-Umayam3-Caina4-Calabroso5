<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Support\ManilaDay;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'action' => ['nullable', 'string', 'max:80'],
            'entity_type' => ['nullable', 'string', 'max:80'],
            'actor_role' => ['nullable', 'in:'.implode(',', UserRole::values())],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => [
                'nullable', 'date_format:Y-m-d',
                ...($request->filled('date_from') ? ['after_or_equal:date_from'] : []),
            ],
        ]);

        $activitiesQuery = ActivityLog::query()
            ->with('user')
            ->when(
                filled($validated['search'] ?? null),
                function (Builder $query) use ($validated): void {
                    $term = trim($validated['search']);
                    $like = '%'.$term.'%';

                    $query->where(function (Builder $searchQuery) use ($like): void {
                        $searchQuery
                            ->where('description', 'ILIKE', $like)
                            ->orWhere('action', 'ILIKE', $like)
                            ->orWhere('entity_type', 'ILIKE', $like)
                            ->orWhere('entity_key', 'ILIKE', $like)
                            ->orWhereHas('user', function (Builder $userQuery) use ($like): void {
                                $userQuery
                                    ->where('employee_number', 'ILIKE', $like)
                                    ->orWhere('first_name', 'ILIKE', $like)
                                    ->orWhere('middle_name', 'ILIKE', $like)
                                    ->orWhere('last_name', 'ILIKE', $like)
                                    ->orWhere('email', 'ILIKE', $like);
                            });
                    });
                }
            )
            ->when(
                filled($validated['action'] ?? null),
                fn (Builder $query) => $query->where('action', $validated['action'])
            )
            ->when(
                filled($validated['entity_type'] ?? null),
                fn (Builder $query) => $query->where('entity_type', $validated['entity_type'])
            )
            ->when(
                filled($validated['actor_role'] ?? null),
                fn (Builder $query) => $query->where('actor_role', $validated['actor_role'])
            )
            ->when(
                filled($validated['date_from'] ?? null),
                fn (Builder $query) => $query->where(
                    'created_at', '>=', ManilaDay::startUtc($validated['date_from'])
                )
            )
            ->when(
                filled($validated['date_to'] ?? null),
                fn (Builder $query) => $query->where(
                    'created_at', '<', ManilaDay::nextStartUtc($validated['date_to'])
                )
            );

        $activities = $activitiesQuery
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $today = now('Asia/Manila')->toDateString();

        return view('activity-logs.index', [
            'activities' => $activities,
            'totalActivities' => ActivityLog::count(),
            'todayActivities' => ActivityLog::query()
                ->where('created_at', '>=', ManilaDay::startUtc($today))
                ->where('created_at', '<', ManilaDay::nextStartUtc($today))
                ->count(),
            'actions' => ActivityLog::query()
                ->select('action')
                ->distinct()
                ->orderBy('action')
                ->pluck('action'),
            'entityTypes' => ActivityLog::query()
                ->select('entity_type')
                ->distinct()
                ->orderBy('entity_type')
                ->pluck('entity_type'),
            'roles' => UserRole::cases(),
            'filters' => $validated,
        ]);
    }

    public function show(ActivityLog $activityLog): View
    {
        $activityLog->load('user');

        return view('activity-logs.show', [
            'activity' => $activityLog,
        ]);
    }
}
