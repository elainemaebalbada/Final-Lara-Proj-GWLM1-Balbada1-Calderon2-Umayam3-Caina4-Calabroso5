<?php

namespace App\Http\Controllers;

use App\Enums\StaffDesignation;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\EmployeeManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function __construct(
        private readonly EmployeeManagementService $employeeService
    ) {}

    public function index(Request $request): View
    {
        $employees = User::query()
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = mb_strtolower(
                    trim($request->string('search')->toString())
                );

                $searchTerm = '%'.$search.'%';

                $query->where(function ($builder) use ($searchTerm) {
                    foreach ([
                        'employee_number',
                        'first_name',
                        'middle_name',
                        'last_name',
                        'email',
                    ] as $column) {
                        $builder->orWhereRaw(
                            "LOWER({$column}) LIKE ?",
                            [$searchTerm]
                        );
                    }
                });
            })
            ->when(
                $request->filled('role')
                && in_array($request->input('role'), UserRole::values(), true),
                fn ($query) => $query->where('role', $request->input('role'))
            )
            ->when(
                $request->filled('status')
                && in_array($request->input('status'), UserStatus::values(), true),
                fn ($query) => $query->where('status', $request->input('status'))
            )
            ->orderBy('employee_number')
            ->paginate(10)
            ->withQueryString();

        return view('employees.index', [
            'employees' => $employees,
            'roles' => UserRole::cases(),
            'statuses' => UserStatus::cases(),
        ]);
    }

    public function create(): View
    {
        return view('employees.create', [
            'roles' => UserRole::cases(),
            'designations' => StaffDesignation::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $result = $this->employeeService->create(
            $request->user(),
            $request->all(),
            $request->ip()
        );

        return redirect()
            ->route('users.index')
            ->with('success', 'Employee created successfully.')
            ->with('temporary_password', $result['temporary_password'])
            ->with('temporary_password_employee', $result['employee']->employee_number);
    }

    public function edit(User $employee): View
    {
        return view('employees.edit', [
            'employee' => $employee,
        ]);
    }

    public function update(
        Request $request,
        User $employee
    ): RedirectResponse {
        $this->employeeService->update(
            $request->user(),
            $employee->id,
            $request->all(),
            $request->ip()
        );

        return redirect()
            ->route('users.index')
            ->with('success', 'Employee information updated successfully.');
    }

    public function updateRole(
        Request $request,
        User $employee
    ): RedirectResponse {
        $validated = $request->validate([
            'role' => ['required', 'in:ADMIN,STAFF'],
            'designation' => ['nullable', 'in:COLLECTOR,TREASURER,METER_READER'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $this->employeeService->changeRole(
            $request->user(),
            $employee->id,
            UserRole::from($validated['role']),
            isset($validated['designation'])
                ? StaffDesignation::from($validated['designation'])
                : null,
            $validated['reason'],
            $request->ip()
        );

        return back()->with('success', 'Employee assignment updated.');
    }

    public function activate(
        Request $request,
        User $employee
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $this->employeeService->activate(
            $request->user(),
            $employee->id,
            $validated['reason'],
            $request->ip()
        );

        return back()->with('success', 'Employee account activated.');
    }

    public function deactivate(
        Request $request,
        User $employee
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $this->employeeService->deactivate(
            $request->user(),
            $employee->id,
            $validated['reason'],
            $request->ip()
        );

        return back()->with('success', 'Employee account deactivated.');
    }

    public function resetPassword(
        Request $request,
        User $employee
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $result = $this->employeeService->resetPassword(
            $request->user(),
            $employee->id,
            $validated['reason'],
            $request->ip()
        );

        return back()
            ->with('success', 'Temporary password generated successfully.')
            ->with('temporary_password', $result['temporary_password'])
            ->with('temporary_password_employee', $employee->employee_number);
    }
}
