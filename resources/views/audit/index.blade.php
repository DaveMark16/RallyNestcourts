<x-staff-layout :title="__('Audit logs')">
    @php
        $actionLabel = fn (string $action) => ucfirst(str_replace(['.', '_'], ' ', $action));
        $roleLabel = function ($log) {
            if (! $log->user_id) {
                return 'Customer';
            }

            return match ($log->user?->role) {
                'owner' => 'Owner',
                'manager' => 'Manager',
                'onsite_manager' => 'Onsite',
                default => '—',
            };
        };
        $stamp = fn ($at) => $at->isToday()
            ? 'Today, '.$at->format('g:i A')
            : ($at->isYesterday() ? 'Yesterday, '.$at->format('g:i A') : $at->format('j M Y, g:i A'));
        $filters = array_filter([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'action' => $action,
            'user' => $user,
            'q' => $query,
        ], fn ($value) => $value !== '' && $value !== null);
    @endphp

    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Audit logs</h1>
            <p class="rn-sub">Who did what, and when. Read-only.</p>
        </div>
        <a class="rn-btn" href="{{ route('audit.index', $filters + ['export' => 'csv']) }}">Export CSV</a>
    </div>

    @if ($errors->any())
        <div class="rn-err">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="rn-card">
        <form method="GET" action="{{ route('audit.index') }}" class="rn-audit-filters">
            <label class="rn-field rn-field-wide">Search
                <input type="search" name="q" value="{{ $query }}" placeholder="Ref, item or name">
            </label>

            <label class="rn-field">User
                <select name="user" onchange="this.form.submit()">
                    <option value="">All users</option>
                    <option value="customer" @selected($user === 'customer')>Customer</option>
                    @foreach ($users as $name)
                        <option value="{{ $name }}" @selected($user === $name)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>

            <label class="rn-field">Action
                <select name="action" onchange="this.form.submit()">
                    <option value="">All actions</option>
                    @foreach ($actions as $name)
                        <option value="{{ $name }}" @selected($action === $name)>{{ $actionLabel($name) }}</option>
                    @endforeach
                </select>
            </label>

            <label class="rn-field">From
                <input type="date" name="from" value="{{ $from->toDateString() }}" onchange="this.form.submit()">
            </label>

            <label class="rn-field">To
                <input type="date" name="to" value="{{ $to->toDateString() }}" onchange="this.form.submit()">
            </label>
        </form>
    </div>

    <div class="rn-card">
        @if ($logs->isEmpty())
            <p class="rn-note">No entry for these filters.</p>
        @else
            <div class="rn-audit-scroll">
                <table class="rn-table">
                    <thead>
                        <tr>
                            <th>Date and time</th>
                            <th>User</th>
                            <th>Role</th>
                            <th>Action</th>
                            <th>Record</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($logs as $log)
                            <tr>
                                <td>{{ $stamp($log->created_at) }}</td>
                                <td>{{ $log->actor_label ?? 'Customer' }}</td>
                                <td>{{ $roleLabel($log) }}</td>
                                <td><span class="rn-badge">{{ $actionLabel($log->action) }}</span></td>
                                <td>
                                    @if ($log->record_type)
                                        {{ $log->record_type }}{{ $log->record_id ? ' #'.$log->record_id : '' }}
                                    @else
                                        <span class="rn-note">—</span>
                                    @endif
                                </td>
                                <td>{{ \App\Http\Controllers\AuditLogController::detailText($log->details ?? []) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="rn-pager">
                <span class="rn-note">
                    Showing {{ $logs->firstItem() }}–{{ $logs->lastItem() }} of {{ $logs->total() }}
                </span>
                <span class="rn-head-actions">
                    @if ($logs->previousPageUrl())
                        <a class="rn-btn sm" href="{{ $logs->previousPageUrl() }}">Previous</a>
                    @endif
                    @if ($logs->nextPageUrl())
                        <a class="rn-btn sm" href="{{ $logs->nextPageUrl() }}">Next</a>
                    @endif
                </span>
            </div>
        @endif
    </div>
</x-staff-layout>
