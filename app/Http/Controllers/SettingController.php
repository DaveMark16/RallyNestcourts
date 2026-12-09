<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingController extends Controller
{
    /**
     * Owner only. The rates and the open hours of the business.
     */
    public function edit(): View
    {
        return view('settings.index', [
            'setting' => Setting::current(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'court_rate' => ['required', 'numeric', 'min:0', 'max:100000'],
            'reschedule_fee' => ['required', 'numeric', 'min:0', 'max:100000'],
            'open_play_fee' => ['required', 'numeric', 'min:0', 'max:100000'],
            'open_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'close_hour' => ['required', 'integer', 'min:1', 'max:24', 'gt:open_hour'],
        ]);

        $setting = Setting::current();

        $before = $setting->only([
            'court_rate', 'reschedule_fee', 'open_play_fee', 'open_hour', 'close_hour',
        ]);

        $setting->update([
            'court_rate' => round((float) $data['court_rate'], 2),
            'reschedule_fee' => round((float) $data['reschedule_fee'], 2),
            'open_play_fee' => round((float) $data['open_play_fee'], 2),
            'open_hour' => (int) $data['open_hour'],
            'close_hour' => (int) $data['close_hour'],
        ]);

        AuditLog::record('settings.updated', $setting, [
            'before' => $before,
            'after' => $setting->only([
                'court_rate', 'reschedule_fee', 'open_play_fee', 'open_hour', 'close_hour',
            ]),
        ]);

        return redirect()
            ->route('settings.index')
            ->with('status', 'Settings saved.');
    }
}
