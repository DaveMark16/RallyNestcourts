<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    /**
     * Who did what, newest first. Owner and manager only.
     */
    public function index(Request $request): View|StreamedResponse
    {
        $this->validateFilters($request);

        $filters = $this->filters($request);
        $query = $this->query($filters);

        if ($request->query('export') === 'csv') {
            return $this->csv($query);
        }

        return view('audit.index', [
            'from' => $filters['from'],
            'to' => $filters['to'],
            'action' => $filters['action'],
            'user' => $filters['user'],
            'query' => $filters['q'],
            'logs' => $query->with('user')->orderByDesc('id')->paginate(50)->withQueryString(),
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
            'users' => AuditLog::query()
                ->whereNotNull('actor_label')
                ->distinct()
                ->orderBy('actor_label')
                ->pluck('actor_label'),
        ]);
    }

    /**
     * The same rows as the screen, written to a CSV file.
     *
     * @param  Builder<AuditLog>  $query
     */
    private function csv(Builder $query): StreamedResponse
    {
        $rows = $query->with('user')->orderByDesc('id')->limit(5000)->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');

            fputcsv($out, ['Date and time', 'User', 'Role', 'Action', 'Record', 'Details', 'IP']);

            foreach ($rows as $log) {
                fputcsv($out, array_map('csv_cell', [
                    $log->created_at?->toDateTimeString(),
                    $log->actor_label ?? 'Customer',
                    $this->roleLabel($log),
                    $log->action,
                    trim(($log->record_type ?? '').' '.($log->record_id ? '#'.$log->record_id : '')),
                    $this->detailText($log->details ?? []),
                    $log->ip,
                ]));
            }

            fclose($out);
        }, 'audit-logs-'.now()->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    private function roleLabel(AuditLog $log): string
    {
        if (! $log->user_id) {
            return 'Customer';
        }

        return match ($log->user?->role) {
            'owner' => 'Owner',
            'manager' => 'Manager',
            'onsite_manager' => 'Onsite',
            default => '—',
        };
    }

    /**
     * One short line from the details array, as the table shows it.
     */
    public static function detailText(array $details): string
    {
        $parts = [];

        foreach ($details as $key => $value) {
            if (is_array($value)) {
                $value = json_encode($value);
            }

            $parts[] = is_string($key) && ! is_numeric($key)
                ? $key.': '.$value
                : (string) $value;
        }

        return $parts === [] ? '—' : implode(', ', $parts);
    }

    private function validateFilters(Request $request): void
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'action' => ['nullable', 'string', 'max:50'],
            'user' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
    }

    /**
     * @return array{from: Carbon, to: Carbon, action: string, user: string, q: string}
     */
    private function filters(Request $request): array
    {
        return [
            'from' => $this->dateOr($request->input('from'), today()->subDays(6))->startOfDay(),
            'to' => $this->dateOr($request->input('to'), today())->endOfDay(),
            'action' => (string) $request->input('action', ''),
            'user' => (string) $request->input('user', ''),
            'q' => trim((string) $request->input('q', '')),
        ];
    }

    /**
     * @param  array{from: Carbon, to: Carbon, action: string, user: string, q: string}  $filters
     * @return Builder<AuditLog>
     */
    private function query(array $filters): Builder
    {
        $like = '%'.strtolower($filters['q']).'%';
        $pgsql = DB::connection()->getDriverName() === 'pgsql';

        return AuditLog::query()
            ->whereBetween('created_at', [$filters['from'], $filters['to']])
            ->when($filters['action'] !== '', fn ($query) => $query->where('action', $filters['action']))
            ->when($filters['user'] === 'customer', fn ($query) => $query->whereNull('user_id'))
            ->when($filters['user'] !== '' && $filters['user'] !== 'customer',
                fn ($query) => $query->where('actor_label', $filters['user']))
            ->when($filters['q'] !== '', function ($query) use ($like, $pgsql) {
                $details = $pgsql ? 'lower(details::text)' : 'lower(cast(details as text))';

                $query->where(function ($inner) use ($like, $details) {
                    $inner->whereRaw('lower(actor_label) like ?', [$like])
                        ->orWhereRaw('lower(record_type) like ?', [$like])
                        ->orWhereRaw('lower(action) like ?', [$like])
                        ->orWhereRaw("$details like ?", [$like]);
                });
            });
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
