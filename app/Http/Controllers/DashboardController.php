<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Court;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * The staff home. The sidebar and the greeting change with the role.
     */
    public function index(Request $request): View
    {
        $setting = Setting::current();
        $courts = Court::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return view('dashboard', [
            'user' => $request->user(),
            'setting' => $setting,
            'courts' => $courts,
            'staffCount' => User::query()->where('is_active', true)->count(),
            'todayBookings' => Booking::query()
                ->whereDate('booking_date', today())
                ->whereIn('status', ['pending', 'paid'])
                ->count(),
        ]);
    }
}
