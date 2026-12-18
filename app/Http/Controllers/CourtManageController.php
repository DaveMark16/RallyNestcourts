<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Court;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CourtManageController extends Controller
{
    public function index(): View
    {
        return view('courts-manage.index', [
            'courts' => Court::query()->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', CustomerBookingController::NAME_FORMAT, Rule::unique('courts', 'name')],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $court = Court::create([
            'name' => $data['name'],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ]);

        AuditLog::record('court.created', $court, [
            'name' => $court->name,
            'is_active' => $court->is_active,
        ]);

        return back()->with('status', 'Court '.$court->name.' added.');
    }

    public function update(Request $request, Court $court): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', CustomerBookingController::NAME_FORMAT, Rule::unique('courts', 'name')->ignore($court->id)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        // Switching a court off must not strand customers who already paid for it.
        if ($court->is_active && ! $request->boolean('is_active')) {
            $upcoming = $court->bookings()
                ->whereIn('status', ['pending', 'paid'])
                ->whereDate('booking_date', '>=', today())
                ->orderBy('booking_date')
                ->first();

            if ($upcoming) {
                return back()->withErrors([
                    'is_active' => $court->name.' still has booking '.$upcoming->reference.'. Move or cancel it first.',
                ]);
            }
        }

        $court->update([
            'name' => $data['name'],
            'sort_order' => (int) ($data['sort_order'] ?? $court->sort_order),
            'is_active' => $request->boolean('is_active'),
        ]);

        AuditLog::record('court.updated', $court, [
            'name' => $court->name,
            'is_active' => $court->is_active,
        ]);

        return back()->with('status', $court->name.' updated.');
    }
}
