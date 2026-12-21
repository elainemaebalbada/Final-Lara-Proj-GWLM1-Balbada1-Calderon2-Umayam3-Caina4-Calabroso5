<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use InvalidArgumentException;

class AuditService
{
    private const SENSITIVE_KEYS = [
        'password',
        'passwd',
        'secret',
        'token',
        'authorization',
        'credential',
        'session',
        'cookie',
        'api_key',
        'apikey',
        'private_key',
        'card_number',
        'cardnumber',
        'card_pin',
        'cvv',
        'cvc',
        'bank_account',
        'account_number',
        'otp',
        'pin',
    ];

    public function record(
        ?User $actor,
        string $action,
        string $entityType,
        string|int|null $entityKey,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
        ?string $ipAddress = null,
    ): ActivityLog {
        $action = trim($action);
        $entityType = trim($entityType);
        $description = trim($description);

        $entityKey = $entityKey === null
            ? null
            : (string) $entityKey;

        $this->validateRequiredField(
            $action,
            'Action',
            80
        );

        $this->validateRequiredField(
            $entityType,
            'Entity type',
            80
        );

        if ($description === '') {
            throw new InvalidArgumentException(
                'Audit description is required.'
            );
        }

        if (
            $entityKey !== null
            && mb_strlen($entityKey) > 100
        ) {
            throw new InvalidArgumentException(
                'Entity key must not exceed 100 characters.'
            );
        }

        if ($actor !== null && ! $actor->exists) {
            throw new InvalidArgumentException(
                'Audit actor must be a persisted user.'
            );
        }

        if (
            $ipAddress !== null
            && filter_var(
                $ipAddress,
                FILTER_VALIDATE_IP
            ) === false
        ) {
            throw new InvalidArgumentException(
                'Invalid audit IP address.'
            );
        }

        return ActivityLog::create([
            'user_id' => $actor?->getKey(),

            'actor_role' => $actor?->role?->value,

            'actor_designation' => $actor?->designation?->value,

            'action' => $action,
            'entity_type' => $entityType,
            'entity_key' => $entityKey,
            'description' => $description,

            'old_values' => $oldValues === null
                ? null
                : $this->sanitize($oldValues),

            'new_values' => $newValues === null
                ? null
                : $this->sanitize($newValues),

            'reason' => $reason,
            'ip_address' => $ipAddress,
        ]);
    }

    private function sanitize(array $values): array
    {
        $sanitized = [];

        foreach ($values as $key => $value) {
            if ($this->isSensitiveKey((string) $key)) {
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitize($value);

                continue;
            }

            if ($value !== null && ! is_scalar($value)) {
                throw new InvalidArgumentException(
                    'Audit values must contain only arrays, '
                    .'scalar values or null.'
                );
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }

    private function isSensitiveKey(string $key): bool
    {
        $normalized = preg_replace(
            '/[^a-z0-9]/',
            '',
            strtolower($key)
        );

        foreach (self::SENSITIVE_KEYS as $sensitiveKey) {
            $normalizedSensitiveKey = str_replace(
                '_',
                '',
                $sensitiveKey
            );

            if (
                str_contains(
                    $normalized,
                    $normalizedSensitiveKey
                )
            ) {
                return true;
            }
        }

        return false;
    }

    private function validateRequiredField(
        string $value,
        string $field,
        int $maximumLength,
    ): void {
        if ($value === '') {
            throw new InvalidArgumentException(
                $field.' is required.'
            );
        }

        if (mb_strlen($value) > $maximumLength) {
            throw new InvalidArgumentException(
                $field.' must not exceed '
                .$maximumLength.' characters.'
            );
        }
    }
}
