<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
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
        ProfileUpdateRequest $request
    ): RedirectResponse {
        $user = $request->user();

        $user->fill($request->safe()->only([
            'first_name',
            'middle_name',
            'last_name',
            'contact_number',
        ]));

        $user->name = implode(' ', array_filter([
            $user->first_name,
            $user->middle_name,
            $user->last_name,
        ]));

        $user->save();

        return redirect()->route('profile.edit')
            ->with('status', 'profile-updated');
    }
}
