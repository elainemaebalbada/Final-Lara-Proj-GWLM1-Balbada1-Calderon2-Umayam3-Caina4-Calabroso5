<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RequiredPasswordChangeController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if (!$request->user()->requiresPasswordChange()) {
            return redirect()->route('dashboard');
        }

        return view('auth.change-required-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (!$user->requiresPasswordChange()) {
            return redirect()->route('dashboard');
        }

        $validated = $request->validate([
            'current_password' => [
                'required',
                'current_password',
            ],
            'password' => [
                'required',
                'confirmed',
                'different:current_password',
                Password::min(8),
            ],
        ]);

        DB::transaction(function () use ($user, $validated, $request) {
            $user->forceFill([
                'password' => Hash::make($validated['password']),
                'must_change_password' => false,
                'remember_token' => Str::random(60),
            ])->save();

            PasswordBroker::deleteToken($user);

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $request->session()->getId())
                    ->delete();
            }
        });

        $request->session()->regenerate(true);

        return redirect()->route('dashboard')
            ->with('status', 'Password changed successfully.');
    }
}
