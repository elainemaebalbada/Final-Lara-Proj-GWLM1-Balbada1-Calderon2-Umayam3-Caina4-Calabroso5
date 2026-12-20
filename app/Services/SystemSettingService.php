<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

class SystemSettingService
{
    public function __construct(
        private readonly AuditService $auditService,
    ) {}

    public function get(string $key): mixed
    {
        $setting = SystemSetting::query()
            ->where('setting_key', $key)
            ->firstOrFail();

        return $setting->setting_value;
    }

    public function all(): Collection
    {
        return SystemSetting::query()
            ->orderBy('setting_key')
            ->get();
    }

    public function paymentAllowanceDays(): int
    {
        return $this->getInteger(
            'payment_allowance_days',
            1
        );
    }

    public function abnormalConsumptionMultiplier(): int
    {
        return $this->getInteger(
            'abnormal_consumption_multiplier',
            1
        );
    }

    public function abnormalConsumptionPeriods(): int
    {
        return $this->getInteger(
            'abnormal_consumption_periods',
            1
        );
    }

    public function update(
        User $actor,
        string $key,
        mixed $value,
        ?string $reason = null,
        ?string $ipAddress = null,
    ): SystemSetting {
        return DB::transaction(function () use (
            $actor,
            $key,
            $value,
            $reason,
            $ipAddress,
        ): SystemSetting {
            $actor = User::query()
                ->findOrFail($actor->getKey());

            $this->authorizeAdministrator($actor);

            $setting = SystemSetting::query()
                ->where('setting_key', $key)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $setting->isEditable()) {
                throw ValidationException::withMessages([
                    'setting_key' => [
                        'This system setting is read-only.',
                    ],
                ]);
            }

            $validatedValue = $this->validateValue(
                $key,
                $value
            );

            $oldValue = $setting->setting_value;

            if ($oldValue === $validatedValue) {
                return $setting;
            }

            $reason = $reason === null
                ? null
                : trim($reason);

            if ($reason === '') {
                $reason = null;
            }

            $setting->forceFill([
                'setting_value' => $validatedValue,
                'updated_by' => $actor->id,
            ])->save();

            $this->auditService->record(
                actor: $actor,
                action: 'SYSTEM_SETTING_UPDATED',
                entityType: 'system_settings',
                entityKey: $setting->setting_key,
                description: sprintf(
                    'System setting %s was updated.',
                    $setting->setting_key,
                ),
                oldValues: [
                    'setting_key' => $setting->setting_key,
                    'setting_value' => $oldValue,
                ],
                newValues: [
                    'setting_key' => $setting->setting_key,
                    'setting_value' => $validatedValue,
                ],
                reason: $reason,
                ipAddress: $ipAddress,
            );

            return $setting->refresh();
        });
    }

    private function authorizeAdministrator(
        User $actor
    ): void {
        if (
            ! $actor->isAdmin()
            || ! $actor->isActive()
            || $actor->requiresPasswordChange()
        ) {
            throw new AuthorizationException(
                'Only authorized active administrators can update system settings.'
            );
        }
    }

    private function validateValue(
        string $key,
        mixed $value,
    ): mixed {
        return match ($key) {
            'payment_allowance_days' => $this->validatePaymentAllowanceDays($value),

            default => throw ValidationException::withMessages([
                'setting_key' => [
                    'This setting does not support updates.',
                ],
            ]),
        };
    }

    private function validatePaymentAllowanceDays(
        mixed $value
    ): int {
        if (is_string($value)) {
            $value = filter_var(
                trim($value),
                FILTER_VALIDATE_INT
            );
        }

        if (! is_int($value) || $value < 1) {
            throw ValidationException::withMessages([
                'setting_value' => [
                    'Payment allowance must be a positive whole number of days.',
                ],
            ]);
        }

        return $value;
    }

    private function getInteger(
        string $key,
        int $minimum,
    ): int {
        $value = $this->get($key);

        if (! is_int($value) || $value < $minimum) {
            throw new UnexpectedValueException(
                sprintf(
                    'System setting %s contains an invalid integer value.',
                    $key,
                )
            );
        }

        return $value;
    }
}
