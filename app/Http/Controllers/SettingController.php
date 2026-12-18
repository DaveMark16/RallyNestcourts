<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Court;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            'courtCount' => Court::query()->count(),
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
            'courts' => ['nullable', 'integer', 'min:1', 'max:8'],
            // Printed on every invoice (BIR RR 7-2024). Blank until the business registers.
            'registered_name' => ['nullable', 'string', 'max:150'],
            'tin' => ['nullable', 'string', 'max:20', Setting::TIN_FORMAT],
            'business_address' => ['nullable', 'string', 'max:255'],
            'vat_registered' => ['nullable', 'boolean'],
            'invoice_permit' => ['nullable', 'string', 'max:200'],
        ], [
            'tin.regex' => 'Enter the TIN as 000-000-000-00000.',
        ]);

        $setting = Setting::current();
        $courtCount = (int) ($data['courts'] ?? Court::query()->count());

        if ($courtCount < Court::query()->count()) {
            $blocked = $this->courtWithRecords($courtCount);

            if ($blocked) {
                return back()
                    ->withInput()
                    ->withErrors(['courts' => $blocked->name.' still has bookings or open play. Remove them first, or keep the count as it is.']);
            }
        }

        // A shorter day must not leave a booking outside the open hours.
        $openHour = (int) $data['open_hour'];
        $closeHour = (int) $data['close_hour'];

        if ($openHour !== $setting->open_hour || $closeHour !== $setting->close_hour) {
            $outside = Booking::query()
                ->whereIn('status', ['pending', 'paid'])
                ->whereDate('booking_date', '>=', today())
                ->where(function ($query) use ($openHour, $closeHour) {
                    $query->where('start_hour', '<', $openHour)
                        ->orWhereRaw('start_hour + hours > ?', [$closeHour]);
                })
                ->orderBy('booking_date')
                ->orderBy('start_hour')
                ->first();

            if ($outside) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'open_hour' => 'Booking '.$outside->reference.' would fall outside the new hours. Move or cancel it first.',
                    ]);
            }
        }

        $before = $setting->only([
            'court_rate', 'reschedule_fee', 'open_play_fee', 'open_hour', 'close_hour',
            'registered_name', 'tin', 'business_address', 'vat_registered', 'invoice_permit',
        ]);

        $setting->update([
            'court_rate' => round((float) $data['court_rate'], 2),
            'reschedule_fee' => round((float) $data['reschedule_fee'], 2),
            'open_play_fee' => round((float) $data['open_play_fee'], 2),
            'open_hour' => $openHour,
            'close_hour' => $closeHour,
            'registered_name' => $data['registered_name'] ?? null,
            'tin' => $data['tin'] ?? null,
            'business_address' => $data['business_address'] ?? null,
            'vat_registered' => (bool) ($data['vat_registered'] ?? false),
            'invoice_permit' => $data['invoice_permit'] ?? null,
        ]);

        $this->setCourtCount($courtCount);

        AuditLog::record('settings.updated', $setting, [
            'before' => $before,
            'after' => $setting->only([
                'court_rate', 'reschedule_fee', 'open_play_fee', 'open_hour', 'close_hour',
            'registered_name', 'tin', 'business_address', 'vat_registered', 'invoice_permit',
            ]),
        ]);

        return redirect()
            ->route('settings.index')
            ->with('status', 'Settings saved.');
    }

    /**
     * A court above the new count that still holds a booking, an open play
     * game or a request. It cannot be removed.
     */
    private function courtWithRecords(int $keep): ?Court
    {
        $extra = Court::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->slice($keep);

        return $extra->first(fn (Court $court) => $this->courtIsUsed($court));
    }

    private function courtIsUsed(Court $court): bool
    {
        return $court->bookings()->exists()
            || DB::table('reschedule_requests')->where('court_id', $court->id)->exists()
            || DB::table('open_play_session_courts')->where('court_id', $court->id)->exists()
            || DB::table('open_play_games')->where('court_id', $court->id)->exists();
    }

    /**
     * Add courts at the end, or remove the free ones at the end.
     */
    private function setCourtCount(int $count): void
    {
        $courts = Court::query()->orderBy('sort_order')->orderBy('id')->get();

        if ($count < $courts->count()) {
            foreach ($courts->slice($count) as $court) {
                AuditLog::record('court.removed', $court, ['name' => $court->name]);
                $court->delete();
            }

            return;
        }

        $highest = $courts->last()?->sort_order ?? 0;

        for ($number = $courts->count() + 1; $number <= $count; $number++) {
            $highest++;

            $court = Court::create([
                'name' => 'Court '.$number,
                'sort_order' => $highest,
                'is_active' => true,
            ]);

            AuditLog::record('court.created', $court, ['name' => $court->name]);
        }
    }
}
