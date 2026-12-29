<?php

namespace App\Support;

use App\Models\ActivityLog;
use Illuminate\Support\Str;

class AuditRecordLabel
{
    public static function type(?string $entityType): string
    {
        return match ($entityType) {
            'users' => 'Employee',
            'correction_requests' => 'Correction Request',
            'system_settings' => 'System Setting',
            'activity_logs' => 'Activity Log',

            'concessionaires' => 'Concessionaire',
            'service_connections' => 'Service Connection',
            'meter_readings' => 'Meter Reading',
            'meter_replacements' => 'Meter Replacement',

            'concessionaire_classifications' => 'Classification',
            'classification_histories' => 'Classification History',

            'water_rates' => 'Water Tariff',
            'water_rate_tiers' => 'Water Rate Tier',

            'bills' => 'Water Bill',
            'payments' => 'Payment',
            'receipts' => 'Receipt',
            'billing_adjustments' => 'Billing Adjustment',
            'payment_reversals' => 'Payment Reversal',
            'refunds' => 'Refund',

            'remittances' => 'Remittance',
            'reconciliation_discrepancies' => 'Reconciliation Discrepancy',

            null, '' => 'Unknown Record Type',

            default => Str::headline($entityType === strtoupper($entityType) ? strtolower($entityType) : $entityType),
        };
    }

    public static function reference(ActivityLog $activity): string
    {
        $entityType = $activity->entity_type;
        $entityKey = $activity->entity_key;

        if ($entityType === 'system_settings') {
            return $entityKey !== null && $entityKey !== ''
                ? Str::headline((string) $entityKey)
                : 'No record reference';
        }

        $identifierField = match ($entityType) {
            'users' => 'employee_number',
            'correction_requests' => 'number',
            'concessionaires' => 'meter_number',
            'bills',
            'payments',
            'receipts',
            'remittances',
            'refunds' => 'number',

            default => null,
        };

        if ($identifierField !== null) {
            foreach ([
                $activity->new_values,
                $activity->old_values,
            ] as $snapshot) {

                if (! is_array($snapshot)) {
                    continue;
                }

                $identifier = $snapshot[$identifierField] ?? null;

                if (
                    is_string($identifier)
                    && trim($identifier) !== ''
                    && mb_strlen($identifier) <= 100
                ) {
                    return trim($identifier);
                }
            }
        }

        if ($entityKey === null || $entityKey === '') {
            return 'No record reference';
        }

        if (ctype_digit((string) $entityKey)) {
            return 'Record #'.$entityKey;
        }

        return (string) $entityKey;
    }
}
