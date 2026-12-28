<?php

namespace App\Http\Controllers;

use App\Services\SystemSettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SystemSettingController extends Controller
{
    public function __construct(
        private readonly SystemSettingService $settings,
    ) {}

    public function index(): View
    {
        $settings = $this->settings->all()->load('updatedBy')->keyBy('setting_key');

        return view('system-settings.index', compact('settings'));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'setting_key' => ['missing'],
            'setting_value' => ['required'],
            'reason' => ['nullable', 'string'],
        ]);

        $this->settings->update(
            actor: $request->user(),
            key: 'payment_allowance_days',
            value: $data['setting_value'],
            reason: $data['reason'] ?? null,
            ipAddress: $request->ip(),
        );

        return redirect()->route('system-settings.index')
            ->with('success', 'Payment allowance saved. Existing due dates remain unchanged.');
    }
}
