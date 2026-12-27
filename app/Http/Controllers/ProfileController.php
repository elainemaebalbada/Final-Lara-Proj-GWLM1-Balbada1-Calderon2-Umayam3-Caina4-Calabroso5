<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Services\EmployeeManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    public function update(
        ProfileUpdateRequest $request,
        EmployeeManagementService $employees,
    ): RedirectResponse {
        $user = $request->user();

        $employees->update(
            actor: $user,
            employeeId: $user->id,
            attributes: $request->safe()->only([
                'first_name', 'middle_name', 'last_name', 'contact_number', 'reason',
            ]),
            ipAddress: $request->ip(),
        );

        return redirect()->route('profile.edit')
            ->with('status', 'profile-updated');
    }
}
