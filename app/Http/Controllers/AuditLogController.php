<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    /**
     * Who did what, newest first. Owner and manager only.
     */
    public function index(Request $request): View
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'action' => ['nullable', 'string', 'max:50'],
        ]);

        $from = $this->dateOr($request->input('from'), today()->subDays(6))->startOfDay();
        $to = $this->dateOr($request->input('to'), today())->endOfDay();
        $action = (string) $request->input('action', '');

        return view('audit.index', [
            'from' => $from,
            'to' => $to,
            'action' => $action,
            'logs' => AuditLog::query()
                ->whereBetween('created_at', [$from, $to])
                ->when($action !== '', fn ($query) => $query->where('action', $action))
                ->orderByDesc('id')
                ->paginate(50)
                ->withQueryString(),
            'actions' => AuditLog::query()
                ->distinct()
                ->orderBy('action')
                ->pluck('action'),
        ]);
    }

    private function dateOr(mixed $value, Carbon $fallback): Carbon
    {
        $value = (string) $value;

        if ($value !== '' && Carbon::hasFormat($value, 'Y-m-d')) {
            return Carbon::parse($value);
        }

        return $fallback;
    }
}
