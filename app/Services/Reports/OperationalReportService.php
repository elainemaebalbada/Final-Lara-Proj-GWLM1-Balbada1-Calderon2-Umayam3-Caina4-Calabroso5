<?php

namespace App\Services\Reports;

use App\Enums\ConnectionStatus;
use App\Enums\MeterIssueStatus;
use App\Enums\MeterStatus;
use App\Enums\ReadingStatus;
use App\Models\ActivityLog;
use App\Models\Concessionaire;
use App\Models\MeterIssue;
use App\Models\MeterReading;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Support\ManilaDay;
use App\Support\OperationalAuditPresentation;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class OperationalReportService
{
    private const TABS = [
        'master' => 'Concessionaire Master List',
        'connections' => 'Connection Status',
        'readings' => 'Meter Readings and Consumption',
        'issues' => 'Meter Issues',
        'audit' => 'Audit Activity',
    ];

    public function tabs(User $actor): array
    {
        $actor = User::query()->findOrFail($actor->id);
        abort_unless($actor->isActive() && ! $actor->requiresPasswordChange(), 403);
        return match (true) {
            $actor->isAdmin() => self::TABS,
            $actor->isTreasurer() => array_intersect_key(self::TABS, array_flip(['master', 'connections', 'readings', 'issues'])),
            $actor->isMeterReader() => array_intersect_key(self::TABS, array_flip(['readings', 'issues'])),
            default => abort(403),
        };
    }

    public function report(User $actor, array $input, bool $presentAudit = false): array
    {
        $tabs = $this->tabs($actor);
        $tab = $input['tab'] ?? array_key_first($tabs);
        abort_unless(is_string($tab) && isset(self::TABS[$tab]), 404);
        abort_unless(isset($tabs[$tab]), 403);
        $actor = User::query()->findOrFail($actor->id);
        $own = $actor->isMeterReader();
        $dateReport = in_array($tab, ['readings', 'issues', 'audit'], true);
        $statuses = match ($tab) {
            'master' => MeterStatus::values(),
            'connections' => ConnectionStatus::values(),
            'readings' => ReadingStatus::values(),
            'issues' => MeterIssueStatus::values(),
            default => [],
        };
        $fields = match ($tab) {
            'master' => ['meter_number', 'classification_id', 'owner', 'status'],
            'connections' => ['connection_number', 'status'],
            'readings', 'issues' => ['meter_number', 'status'],
            'audit' => ['action', 'entity_type', 'actor_id'],
        };
        $valid = Validator::make($input, [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'through' => ['nullable', 'date_format:Y-m-d'],
            'filters' => ['nullable', 'array:'.implode(',', $fields)],
            'filters.meter_number' => ['nullable', 'string', 'max:50'],
            'filters.connection_number' => ['nullable', 'string', 'max:50'],
            'filters.classification_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/D'],
            'filters.actor_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/D'],
            'filters.owner' => ['nullable', 'string', 'max:150'],
            'filters.action' => ['nullable', 'string', 'max:80'],
            'filters.entity_type' => ['nullable', 'string', 'max:80'],
            'filters.status' => ['nullable', Rule::in($statuses)],
        ])->validate();
        $filters = array_filter($valid['filters'] ?? [], fn ($v) => $v !== null && $v !== '');
        $today = now('Asia/Manila')->toDateString();
        $from = $dateReport ? ($valid['from'] ?? substr($today, 0, 7).'-01') : null;
        $through = $dateReport ? ($valid['through'] ?? $today) : null;
        if (($dateReport && ($from > $through || $through > $today))
            || (! $dateReport && (isset($valid['from']) || isset($valid['through'])))) {
            throw ValidationException::withMessages(['from' => 'Use an ordered date range through today for activity reports only.']);
        }

        $result = match ($tab) {
            'master' => $this->master($filters),
            'connections' => $this->connections($filters),
            'readings' => $this->readings($actor, $from, $through, $filters),
            'issues' => $this->issues($actor, $from, $through, $filters),
            'audit' => $this->audit($from, $through, $filters, $presentAudit),
        };

        return $result + compact('tabs', 'tab', 'own', 'dateReport', 'statuses', 'fields', 'filters', 'from', 'through');
    }

    private function master(array $f): array
    {
        $query = Concessionaire::query()->with(['classification', 'serviceConnection']);
        foreach (['meter_number', 'classification_id', 'status'] as $field) {
            if (isset($f[$field])) {
                $query->where($field, $f[$field]);
            }
        }
        $rows = [];
        foreach ($query->orderBy('meter_number')->get() as $meter) {
            if (isset($f['owner']) && $meter->full_name !== $f['owner']) {
                continue;
            }
            $rows[] = [
                'meter_number' => $meter->meter_number,
                'owner' => $meter->full_name,
                'establishment' => $meter->establishment_name,
                'classification' => $meter->classification?->code,
                'connection' => $meter->serviceConnection?->connection_number,
                'installation' => $meter->installation_date?->toDateString(),
                'status' => $meter->status->value,
                'connection_status' => $meter->serviceConnection?->status->value,
            ];
        }
        return ['columns' => ['meter_number'=>'Meter number','owner'=>'Registered owner','establishment'=>'Establishment','classification'=>'Current classification','connection'=>'Connection number','installation'=>'Installation date','status'=>'Meter status','connection_status'=>'Connection status'], 'rows' => $rows];
    }

    private function connections(array $f): array
    {
        $query = ServiceConnection::query();
        foreach (['connection_number', 'status'] as $field) {
            if (isset($f[$field])) {
                $query->where($field, $f[$field]);
            }
        }
        $rows = $query->orderBy('connection_number')->get()->map(fn ($connection) => [
            'connection' => $connection->connection_number,
            'barangay' => $connection->barangay,
            'date' => $connection->connection_date?->toDateString(),
            'status' => $connection->status->value,
        ])->all();
        return ['columns' => ['connection'=>'Connection number','barangay'=>'Barangay','date'=>'Connection date','status'=>'Current status'], 'rows' => $rows];
    }

    private function readings(User $actor, string $from, string $through, array $f): array
    {
        $query = MeterReading::query()->whereDate('reading_date', '>=', $from)
            ->whereDate('reading_date', '<=', $through);
        if ($actor->isMeterReader()) {
            $query->where('recorded_by', $actor->id);
        }
        foreach (['meter_number','status'] as $field) {
            if (isset($f[$field])) {
                $query->where($field, $f[$field]);
            }
        }
        $rows = $query->orderBy('reading_date')->orderBy('id')->get()->map(fn ($reading) => [
            'meter_number' => $reading->meter_number,
            'date' => $reading->reading_date->toDateString(),
            'period' => $reading->billing_period?->toDateString(),
            'type' => $reading->reading_type->value,
            'previous' => $reading->previous_reading,
            'current' => $reading->current_reading,
            'consumption' => $reading->consumption,
            'abnormal' => $reading->is_abnormal ? 'Yes' : 'No',
            'status' => $reading->status->value,
            'actor' => $reading->recorded_by,
        ])->all();
        return ['columns' => ['meter_number'=>'Meter number','date'=>'Reading date','period'=>'Billing period','type'=>'Reading type','previous'=>'Previous (m³)','current'=>'Current (m³)','consumption'=>'Recorded consumption (m³)','abnormal'=>'Abnormal','status'=>'Current status','actor'=>'Recorded by (ID)'], 'rows' => $rows];
    }

    private function issues(User $actor, string $from, string $through, array $f): array
    {
        $query = MeterIssue::query()->whereDate('reported_at', '>=', $from)
            ->whereDate('reported_at', '<=', $through);
        if ($actor->isMeterReader()) {
            $query->where('reported_by', $actor->id);
        }
        foreach (['meter_number','status'] as $field) {
            if (isset($f[$field])) {
                $query->where($field, $f[$field]);
            }
        }
        $rows = $query->orderBy('reported_at')->orderBy('id')->get()->map(fn ($issue) => [
            'meter_number' => $issue->meter_number,
            'date' => $issue->reported_at->toDateString(),
            'type' => $issue->issue_type,
            'status' => $issue->status->value,
            'actor' => $issue->reported_by,
            'resolved' => $issue->resolved_at?->setTimezone('Asia/Manila')->format('Y-m-d H:i'),
        ])->all();
        return ['columns' => ['meter_number'=>'Meter number','date'=>'Reported date','type'=>'Issue type','status'=>'Current status','actor'=>'Reported by (ID)','resolved'=>'Resolved (Manila)'], 'rows' => $rows];
    }

    private function audit(string $from, string $through, array $f, bool $presentAudit): array
    {
        $query = ActivityLog::query()
            ->where('created_at', '>=', ManilaDay::startUtc($from))
            ->where('created_at', '<', ManilaDay::nextStartUtc($through));
        foreach (['action','entity_type','actor_id'] as $field) {
            if (isset($f[$field])) {
                $query->where($field === 'actor_id' ? 'user_id' : $field, $f[$field]);
            }
        }
        if ($presentAudit) {
            $query->with('user:id,name,first_name,middle_name,last_name,employee_number');
        }
        $logs = $query->orderBy('created_at')->orderBy('id')->get();
        $rows = $logs->map(fn ($log) => [
            'date' => $log->created_at->setTimezone('Asia/Manila')->format('Y-m-d H:i:s'),
            'actor' => $log->user_id,
            'role' => $log->actor_role,
            'designation' => $log->actor_designation,
            'action' => $log->action,
            'entity_type' => $log->entity_type,
            'entity_key' => $log->entity_key,
        ])->all();
        $result = ['columns' => ['date'=>'Date (Manila)','actor'=>'Employee ID','role'=>'Actor role','designation'=>'Actor designation','action'=>'Action','entity_type'=>'Entity','entity_key'=>'Record key'], 'rows' => $rows];
        if ($presentAudit) {
            $result['auditViewRows'] = $logs->map(fn ($log) => OperationalAuditPresentation::row($log))->all();
            $result['auditOptions'] = OperationalAuditPresentation::filterOptions($f);
        }
        return $result;
    }
}
