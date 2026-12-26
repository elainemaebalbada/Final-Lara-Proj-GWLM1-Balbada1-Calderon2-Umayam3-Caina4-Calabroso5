<?php

namespace App\Services;

use App\Rules\PhilippineMobileNumber;
use App\Enums\StaffDesignation;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class EmployeeManagementService
{
    public function __construct(
        private readonly AuditService $auditService,
    ) {}

    public function create(
        User $actor,
        array $attributes,
        ?string $ipAddress = null,
    ): array {
        return DB::transaction(function () use (
            $actor,
            $attributes,
            $ipAddress
        ): array {
            $this->lockEmployeeManagement();
            $actor = $this->authorizeAdministrator($actor);

            $validated = $this->validatePersonalInformation($attributes);
            $assignment = $this->validateAssignment($attributes);
            $temporaryPassword = $this->generateTemporaryPassword();

            $employee = new User;

            $employee->forceFill([
                'employee_number' => $this->generateEmployeeNumber(),
                'name' => $this->buildFullName($validated),
                'first_name' => $validated['first_name'],
                'middle_name' => $validated['middle_name'],
                'last_name' => $validated['last_name'],
                'email' => $validated['email'],
                'contact_number' => $validated['contact_number'],
                'password' => Hash::make($temporaryPassword),
                'role' => $assignment['role'],
                'designation' => $assignment['designation'],
                'status' => UserStatus::ACTIVE,
                'must_change_password' => true,

                // Employees must verify their email themselves.
                'email_verified_at' => null,

                'last_login_at' => null,
                'remember_token' => null,
            ]);

            $employee->save();

            $this->auditService->record(
                actor: $actor,
                action: 'EMPLOYEE_CREATED',
                entityType: 'users',
                entityKey: $employee->id,
                description: sprintf(
                    'Employee account %s was created.',
                    $employee->employee_number
                ),
                newValues: $this->auditSnapshot($employee),
                ipAddress: $ipAddress,
            );

            return [
                'employee' => $employee->refresh(),
                'temporary_password' => $temporaryPassword,
            ];
        });
    }

    public function update(
        User $actor,
        int $employeeId,
        array $attributes,
        ?string $ipAddress = null,
    ): User {
        return DB::transaction(function () use (
            $actor,
            $employeeId,
            $attributes,
            $ipAddress
        ): User {
            $this->lockEmployeeManagement();
            $actor = $this->authorizeAdministrator($actor);
            $employee = $this->findEmployee($employeeId);

            $reason = Validator::make($attributes, [
                'reason' => ['required', 'string'],
            ])->validate()['reason'];
            $reason = $this->validateReason($reason);

            // Profile edits cannot change the login email. Use the locked record
            // for omitted fields so an unrelated edit preserves their values.
            $attributes += $employee->only([
                'middle_name', 'contact_number',
            ]);
            if ($actor->is($employee) && ! array_key_exists('email', $attributes)) {
                $attributes['email'] = $employee->email;
            }

            $validated = $this->validatePersonalInformation(
                $attributes,
                $employee
            );

            $oldValues = $this->auditSnapshot($employee);
            $emailChanged = $employee->email !== $validated['email'];

            if ($emailChanged) {
                // Invalidate the reset token before replacing the old email.
                Password::deleteToken($employee);
            }

            $employee->forceFill([
                'name' => $this->buildFullName($validated),
                'first_name' => $validated['first_name'],
                'middle_name' => $validated['middle_name'],
                'last_name' => $validated['last_name'],
                'email' => $validated['email'],
                'contact_number' => $validated['contact_number'],
            ]);

            if (! $employee->isDirty()) {
                return $employee;
            }

            if ($emailChanged) {
                // Require verification of the new email address.
                $employee->forceFill([
                    'email_verified_at' => null,
                    'remember_token' => Str::random(60),
                ]);
            }

            $employee->save();

            if ($emailChanged) {
                $this->invalidateEmployeeSessions($employee);
            }

            $this->auditService->record(
                actor: $actor,
                action: 'EMPLOYEE_UPDATED',
                entityType: 'users',
                entityKey: $employee->id,
                description: sprintf(
                    'Employee information for %s was updated.',
                    $employee->employee_number
                ),
                oldValues: $oldValues,
                newValues: $this->auditSnapshot($employee),
                reason: $reason,
                ipAddress: $ipAddress,
            );

            return $employee->refresh();
        });
    }

    public function changeRole(
        User $actor,
        int $employeeId,
        UserRole $role,
        ?StaffDesignation $designation,
        string $reason,
        ?string $ipAddress = null,
    ): User {
        return DB::transaction(function () use (
            $actor,
            $employeeId,
            $role,
            $designation,
            $reason,
            $ipAddress
        ): User {
            $this->lockEmployeeManagement();
            $actor = $this->authorizeAdministrator($actor);
            $employee = $this->findEmployee($employeeId);
            $reason = $this->validateReason($reason);

            $assignment = $this->validateAssignment([
                'role' => $role->value,
                'designation' => $designation?->value,
            ]);

            if ($actor->is($employee)) {
                throw ValidationException::withMessages([
                    'role' => [
                        'You cannot change your own role or designation.',
                    ],
                ]);
            }

            if (
                $employee->role === $role
                && $employee->designation === $designation
            ) {
                return $employee;
            }

            if (
                $employee->isAdmin()
                && $employee->isActive()
                && $role !== UserRole::ADMIN
            ) {
                $this->ensureAdministratorProtection($employee);
            }

            $oldValues = $this->auditSnapshot($employee);

            $employee->forceFill([
                'role' => $assignment['role'],
                'designation' => $assignment['designation'],
                'remember_token' => Str::random(60),
            ])->save();

            $this->invalidateEmployeeSessions($employee);

            $this->auditService->record(
                actor: $actor,
                action: 'EMPLOYEE_ROLE_CHANGED',
                entityType: 'users',
                entityKey: $employee->id,
                description: sprintf(
                    'Role or designation of %s was changed.',
                    $employee->employee_number
                ),
                oldValues: $oldValues,
                newValues: $this->auditSnapshot($employee),
                reason: $reason,
                ipAddress: $ipAddress,
            );

            return $employee->refresh();
        });
    }

    public function activate(
        User $actor,
        int $employeeId,
        string $reason,
        ?string $ipAddress = null,
    ): User {
        return $this->changeStatus(
            actor: $actor,
            employeeId: $employeeId,
            status: UserStatus::ACTIVE,
            reason: $reason,
            ipAddress: $ipAddress,
        );
    }

    public function deactivate(
        User $actor,
        int $employeeId,
        string $reason,
        ?string $ipAddress = null,
    ): User {
        return $this->changeStatus(
            actor: $actor,
            employeeId: $employeeId,
            status: UserStatus::INACTIVE,
            reason: $reason,
            ipAddress: $ipAddress,
        );
    }

    public function resetPassword(
        User $actor,
        int $employeeId,
        string $reason,
        ?string $ipAddress = null,
    ): array {
        return DB::transaction(function () use (
            $actor,
            $employeeId,
            $reason,
            $ipAddress
        ): array {
            $this->lockEmployeeManagement();
            $actor = $this->authorizeAdministrator($actor);
            $employee = $this->findEmployee($employeeId);
            $reason = $this->validateReason($reason);

            if ($actor->is($employee)) {
                throw ValidationException::withMessages([
                    'employee' => [
                        'Use your personal password settings to change your own password.',
                    ],
                ]);
            }

            if (! $employee->isActive()) {
                throw ValidationException::withMessages([
                    'employee' => [
                        'Reactivate the employee before resetting the password.',
                    ],
                ]);
            }

            $temporaryPassword = $this->generateTemporaryPassword();

            $employee->forceFill([
                'password' => Hash::make($temporaryPassword),
                'must_change_password' => true,
                'remember_token' => Str::random(60),
            ])->save();

            $this->invalidateEmployeeSessions($employee);

            $this->auditService->record(
                actor: $actor,
                action: 'EMPLOYEE_PASSWORD_RESET',
                entityType: 'users',
                entityKey: $employee->id,
                description: sprintf(
                    'A temporary password was issued to %s.',
                    $employee->employee_number
                ),
                reason: $reason,
                ipAddress: $ipAddress,
            );

            return [
                'employee' => $employee->refresh(),
                'temporary_password' => $temporaryPassword,
            ];
        });
    }

    private function changeStatus(
        User $actor,
        int $employeeId,
        UserStatus $status,
        string $reason,
        ?string $ipAddress = null,
    ): User {
        return DB::transaction(function () use (
            $actor,
            $employeeId,
            $status,
            $reason,
            $ipAddress
        ): User {
            $this->lockEmployeeManagement();
            $actor = $this->authorizeAdministrator($actor);
            $employee = $this->findEmployee($employeeId);
            $reason = $this->validateReason($reason);

            if (
                $actor->is($employee)
                && $status === UserStatus::INACTIVE
            ) {
                throw ValidationException::withMessages([
                    'status' => [
                        'You cannot deactivate your own account.',
                    ],
                ]);
            }

            if ($employee->status === $status) {
                return $employee;
            }

            if (
                $employee->isAdmin()
                && $employee->isActive()
                && $status === UserStatus::INACTIVE
            ) {
                $this->ensureAdministratorProtection($employee);
            }

            $oldValues = $this->auditSnapshot($employee);

            $employee->forceFill([
                'status' => $status,
                'remember_token' => Str::random(60),
            ])->save();

            $this->invalidateEmployeeSessions($employee);

            $action = $status === UserStatus::ACTIVE
                ? 'EMPLOYEE_ACTIVATED'
                : 'EMPLOYEE_DEACTIVATED';

            $this->auditService->record(
                actor: $actor,
                action: $action,
                entityType: 'users',
                entityKey: $employee->id,
                description: sprintf(
                    'Employee account %s was %s.',
                    $employee->employee_number,
                    $status === UserStatus::ACTIVE
                        ? 'activated'
                        : 'deactivated'
                ),
                oldValues: $oldValues,
                newValues: $this->auditSnapshot($employee),
                reason: $reason,
                ipAddress: $ipAddress,
            );

            return $employee->refresh();
        });
    }

    private function authorizeAdministrator(User $actor): User
    {
        $actor = User::query()
            ->lockForUpdate()
            ->findOrFail($actor->getKey());

        if (
            ! $actor->isAdmin()
            || ! $actor->isActive()
            || $actor->requiresPasswordChange()
        ) {
            throw new AuthorizationException(
                'Only authorized active administrators can manage employees.'
            );
        }

        return $actor;
    }

    private function findEmployee(int $employeeId): User
    {
        return User::query()
            ->lockForUpdate()
            ->findOrFail($employeeId);
    }

    private function validatePersonalInformation(
        array $attributes,
        ?User $employee = null,
    ): array {
        $fields = [
            'first_name',
            'middle_name',
            'last_name',
            'email',
            'contact_number',
        ];

        $normalized = [];

        foreach ($fields as $field) {
            $value = $attributes[$field] ?? null;

            if (is_string($value)) {
                $value = trim($value);

                if ($field === 'email') {
                    $value = Str::lower($value);
                }

                if ($value === '') {
                    $value = null;
                }
            }

            $normalized[$field] = $value;
        }

        $emailRule = Rule::unique('users', 'email');

        if ($employee !== null) {
            $emailRule->ignore($employee->id);
        }

        return Validator::make($normalized, [
            'first_name' => [
                'required',
                'string',
                'max:100',
            ],
            'middle_name' => [
                'nullable',
                'string',
                'max:100',
            ],
            'last_name' => [
                'required',
                'string',
                'max:100',
            ],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                $emailRule,
            ],
            'contact_number' => [
                'nullable',
                'string',
                new PhilippineMobileNumber(),
            ],
        ])->validate();
    }

    private function validateAssignment(array $attributes): array
    {
        $validated = Validator::make($attributes, [
            'role' => [
                'required',
                Rule::enum(UserRole::class),
            ],
            'designation' => [
                'nullable',
                Rule::enum(StaffDesignation::class),
            ],
        ])->validate();

        $role = UserRole::from($validated['role']);

        $designation = isset($validated['designation'])
            ? StaffDesignation::from($validated['designation'])
            : null;

        if (
            $role === UserRole::ADMIN
            && $designation !== null
        ) {
            throw ValidationException::withMessages([
                'designation' => [
                    'Administrators cannot have a staff designation.',
                ],
            ]);
        }

        if (
            $role === UserRole::STAFF
            && $designation === null
        ) {
            throw ValidationException::withMessages([
                'designation' => [
                    'Staff accounts require exactly one designation.',
                ],
            ]);
        }

        return [
            'role' => $role,
            'designation' => $designation,
        ];
    }

    private function validateReason(string $reason): string
    {
        $validated = Validator::make([
            'reason' => trim($reason),
        ], [
            'reason' => [
                'required',
                'string',
                'max:2000',
            ],
        ])->validate();

        return $validated['reason'];
    }

    private function buildFullName(array $attributes): string
    {
        return implode(' ', array_filter([
            $attributes['first_name'],
            $attributes['middle_name'],
            $attributes['last_name'],
        ], fn ($value) => $value !== null && $value !== ''));
    }

    private function generateEmployeeNumber(): string
    {
        $highestNumber = 0;

        $numbers = User::query()
            ->where('employee_number', 'like', 'AQ-EMP-%')
            ->pluck('employee_number');

        foreach ($numbers as $number) {
            if (
                preg_match(
                    '/^AQ-EMP-(\d{4,9})$/',
                    $number,
                    $matches
                ) === 1
            ) {
                $highestNumber = max(
                    $highestNumber,
                    (int) $matches[1]
                );
            }
        }

        if ($highestNumber >= 999999999) {
            throw new RuntimeException(
                'Employee number sequence has been exhausted.'
            );
        }

        return sprintf(
            'AQ-EMP-%04d',
            $highestNumber + 1
        );
    }

    private function generateTemporaryPassword(): string
    {
        return Str::password(
            length: 20,
            letters: true,
            numbers: true,
            symbols: true,
            spaces: false,
        );
    }

    private function ensureAdministratorProtection(
        User $employee,
    ): void {
        $anotherAdministratorExists = User::query()
            ->where('role', UserRole::ADMIN->value)
            ->where('status', UserStatus::ACTIVE->value)
            ->where('id', '!=', $employee->id)
            ->exists();

        if (! $anotherAdministratorExists) {
            throw ValidationException::withMessages([
                'employee' => [
                    'The last active administrator cannot be deactivated or demoted.',
                ],
            ]);
        }
    }

    public function lockEmployeeManagement(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::select(
                'SELECT pg_advisory_xact_lock(11012, 4)'
            );
        }
    }

    private function invalidateEmployeeSessions(
        User $employee,
    ): void {
        Password::deleteToken($employee);

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $employee->id)
                ->delete();
        }
    }

    private function auditSnapshot(User $employee): array
    {
        return [
            'employee_number' => $employee->employee_number,
            'name' => $employee->name,
            'first_name' => $employee->first_name,
            'middle_name' => $employee->middle_name,
            'last_name' => $employee->last_name,
            'email' => $employee->email,
            'contact_number' => $employee->contact_number,
            'role' => $employee->role?->value,
            'designation' => $employee->designation?->value,
            'status' => $employee->status?->value,
        ];
    }
}
