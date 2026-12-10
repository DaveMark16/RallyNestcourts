<x-staff-layout :title="__('Audit logs')">
    @php
        $actionLabel = fn (string $action) => ucfirst(str_replace(['.', '_'], ' ', $action));
    @endphp

    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Audit logs</h1>
            <p class="rn-sub">Every change in the business: who did it, when, and on which record.</p>
        </div>
        <span class="rn-badge">{{ $logs->total() }} {{ $logs->total() === 1 ? 'entry' : 'entries' }}</span>
    </div>

    <form method="GET" action="{{ route('audit.index') }}" class="rn-filters">
        <label class="rn-field">From
            <input type="date" name="from" value="{{ $from->toDateString() }}">
        </label>
        <label class="rn-field">To
            <input type="date" name="to" value="{{ $to->toDateString() }}">
        </label>
        <label class="rn-field">Action
            <select name="action">
                <option value="">All actions</option>
                @foreach ($actions as $name)
                    <option value="{{ $name }}" @selected($action === $name)>{{ $actionLabel($name) }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="rn-btn primary">Show</button>
        <a class="rn-btn" href="{{ route('audit.index') }}">Reset</a>
    </form>

    @if ($errors->any())
        <div class="rn-err">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="rn-card">
        @if ($logs->isEmpty())
            <p class="rn-note">No entry for these dates and this action.</p>
        @else
            <table class="rn-table">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Staff</th>
                        <th>Action</th>
                        <th>Record</th>
                        <th>Details</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td>{{ $log->created_at->format('j M Y, g:i A') }}</td>
                            <td>{{ $log->actor_label ?? 'Guest' }}</td>
                            <td>{{ $actionLabel($log->action) }}</td>
                            <td>
                                {{ $log->record_type }}
                                @if ($log->record_id)
                                    <span class="rn-note">#{{ $log->record_id }}</span>
                                @endif
                            </td>
                            <td>
                                @forelse (($log->details ?? []) as $key => $value)
                                    <div class="rn-note">
                                        {{ $key }}:
                                        {{ is_array($value) ? json_encode($value) : $value }}
                                    </div>
                                @empty
                                    <span class="rn-note">—</span>
                                @endforelse
                            </td>
                            <td class="rn-note">{{ $log->ip ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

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
