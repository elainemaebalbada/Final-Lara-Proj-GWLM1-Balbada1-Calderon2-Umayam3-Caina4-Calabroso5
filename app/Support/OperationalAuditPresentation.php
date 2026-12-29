<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Str;

final class OperationalAuditPresentation
{
    public static function action(?string $value): string
    {
        return match (strtoupper(trim((string) $value))) {
            'CREATE' => 'Created',
            'SUBMIT' => 'Submitted',
            'UPDATE' => 'Updated',
            'DELETE' => 'Deleted',
            'APPROVE' => 'Approved',
            'REJECT' => 'Rejected',
            'VIEW' => 'Viewed',
            'ACTIVATE' => 'Activated',
            'SCHEDULE' => 'Scheduled',
            'STATUS_CHANGE' => 'Status Changed',
            'SUPERSEDE' => 'Superseded',
            'RECONNECTION' => 'Reconnected',
            'OWNERSHIP_TRANSFER_COMPLETED' => 'Ownership Transferred',
            'CLEAR_ABNORMAL_FLAG' => 'Abnormal Flag Cleared',
            '' => 'Unknown Action',
            default => Str::headline(strtolower((string) $value)),
        };
    }

    public static function color(?string $value): string
    {
        $action = strtoupper(trim((string) $value));

        return match (true) {
            preg_match('/(?:^|_)(DELETE|DELETED|REJECT|REJECTED|REVERSED|REVERSE|VOIDED|CANCELLED|DEACTIVATED|DISCONNECT|DISCONNECTED)(?:_|$)/', $action) === 1 => 'aq-badge-danger',
            str_contains($action, 'OWNERSHIP_TRANSFER') || str_contains($action, 'ROLE_CHANGED') || str_contains($action, 'SUPERSEDE') => 'bg-violet-100 text-violet-800',
            preg_match('/(?:^|_)(UPDATE|UPDATED|CHANGE|CHANGED|REQUESTED|PASSWORD_RESET|FLAGGED|IDENTIFIED|PREPARED)(?:_|$)/', $action) === 1 => 'aq-badge-warning',
            preg_match('/(?:^|_)(CREATE|CREATED|ISSUED|APPROVE|APPROVED|EXECUTED|ACTIVATE|ACTIVATED|RESOLVED|RECONCILED|COMPLETED|DISBURSED|RECONNECTION)(?:_|$)/', $action) === 1 => 'aq-badge-success',
            preg_match('/(?:^|_)(SUBMIT|SUBMITTED|REPORTED|RECORDED|VERIFIED|REVIEWED|REVIEW|SCHEDULE|SCHEDULED|EXPLAINED|BASELINE|CLEARED)(?:_|$)/', $action) === 1 || $action === 'CLEAR_ABNORMAL_FLAG' => 'aq-badge-info',
            default => 'aq-badge-neutral',
        };
    }

    private static function normalizedType(?string $value): string
    {
        $value = trim((string) $value);
        return $value === strtoupper($value) ? strtolower($value) : Str::snake($value);
    }

    public static function module(?string $value): string
    {
        return match (self::normalizedType($value)) {
            'users', 'user' => 'Employee Management',
            'concessionaire' => 'Concessionaire',
            'service_connection' => 'Service Connection',
            'meter_reading' => 'Meter Reading',
            'meter_replacement' => 'Meter Replacement',
            'meter_issue', 'meter_issues', 'meterissue' => 'Meter Issues',
            'bills', 'bill' => 'Billing',
            'payments', 'payment' => 'Payments',
            'receipts', 'receipt' => 'Receipts',
            'water_rates', 'water_rate', 'waterrate' => 'Water Tariffs',
            'concessionaire_classifications', 'classification' => 'Classifications',
            default => AuditRecordLabel::type($value === null ? null : self::normalizedType($value)),
        };
    }

    public static function employee(?User $user): string
    {
        if (!$user) {
            return 'System / Unavailable Employee';
        }

        return $user->full_name ?: 'Unavailable Employee';
    }

    public static function reference(ActivityLog $log): string
    {
        // Use only identifiers recorded as part of the original event.
        $type = self::normalizedType($log->entity_type);
        $fields = match ($type) {
            'meter_reading', 'meter_readings', 'meter_issue', 'meter_issues', 'meterissue', 'concessionaire', 'concessionaires' => ['meter_number'],
            'service_connection', 'service_connections' => ['connection_number'],
            'meter_replacement', 'meter_replacements' => ['new_meter_number', 'old_meter_number'],
            'bills', 'bill', 'payments', 'payment', 'receipts', 'receipt', 'remittances', 'refunds', 'correction_requests' => ['number'],
            'users', 'user' => ['employee_number'],
            default => [],
        };

        foreach ([$log->new_values, $log->old_values] as $snapshot) {
            foreach ($fields as $field) {
                $value = is_array($snapshot) ? ($snapshot[$field] ?? null) : null;
                if (is_string($value) && trim($value) !== '' && mb_strlen($value) <= 100) {
                    return trim($value);
                }
            }
        }

        if ($type === 'system_settings') {
            return AuditRecordLabel::reference($log);
        }

        // Do not substitute an internal numeric record key for a business reference.
        return 'Not recorded';
    }

    public static function row(ActivityLog $log): array
    {
        return [
            'id' => $log->id,
            'date' => $log->created_at->setTimezone('Asia/Manila')->format('M d, Y'),
            'time' => $log->created_at->setTimezone('Asia/Manila')->format('h:i:s A'),
            'employee' => self::employee($log->user),
            'employee_number' => $log->user?->employee_number,
            'role' => $log->actor_role,
            'designation' => $log->actor_designation
                ? Str::headline(strtolower($log->actor_designation)) : '—',
            'action' => self::action($log->action),
            'action_color' => self::color($log->action),
            'module' => self::module($log->entity_type),
            'reference' => self::reference($log),
        ];
    }

    public static function filterOptions(array $filters): array
    {
        // Called only after the operational report service has authorized Audit Activity.
        $options = [];
        foreach (['action', 'entity_type'] as $field) {
            $values = ActivityLog::query()->select($field)->distinct()->orderBy($field)->pluck($field)->all();
            if (isset($filters[$field])) {
                $values[] = $filters[$field];
            }
            foreach (array_unique($values) as $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $options[$field][$value] = $field === 'action' ? self::action($value) : self::module($value);
            }
            $options[$field] ??= [];
            // Preserve exact original codes as option values. If aliases share a label,
            // number the choices rather than showing implementation names.
            $counts = array_count_values($options[$field]);
            $seen = [];
            foreach ($options[$field] as &$label) {
                if ($counts[$label] > 1) {
                    $original = $label;
                    $seen[$original] = ($seen[$original] ?? 0) + 1;
                    $label .= ' ('.$seen[$original].')';
                }
            }
            unset($label);
            asort($options[$field], SORT_NATURAL | SORT_FLAG_CASE);
        }

        $actorIds = ActivityLog::query()->whereNotNull('user_id')->distinct()->pluck('user_id')->all();
        if (isset($filters['actor_id'])) {
            $actorIds[] = $filters['actor_id'];
        }
        $actorIds = array_unique($actorIds);
        $users = User::query()->whereIn('id', $actorIds)
            ->get(['id', 'name', 'first_name', 'middle_name', 'last_name', 'employee_number'])->keyBy('id');
        $options['actor_id'] = [];
        foreach ($actorIds as $id) {
            $user = $users->get($id);
            $options['actor_id'][$id] = self::employee($user)
                .($user?->employee_number ? ' · '.$user->employee_number : '');
        }
        asort($options['actor_id'], SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }
}
