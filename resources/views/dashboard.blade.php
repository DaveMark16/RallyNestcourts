@php
    $axis = chart_axis((float) $chartMax);
    $chartTop = max(1, $axis['top']);
@endphp

<x-staff-layout :title="__('Dashboard')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Dashboard</h1>
            <p class="rn-sub">{{ now()->format('D, j M Y') }}</p>
        </div>
        <div class="rn-head-actions">
            <a class="rn-btn" href="{{ route('reports.index') }}">View reports</a>
        </div>
    </div>

    <div class="rn-cards">
        <div class="rn-card">
            <span class="rn-label">Today's bookings</span>
            <span class="rn-value">{{ $todayBookings }}</span>
            <span class="rn-note">{{ $onlineBookings }} online · {{ $walkInBookings }} walk-in</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">Today's sales</span>
            <span class="rn-value">₱{{ number_format($todaySales, 0) }}</span>
            <span class="rn-note">Court fees, items and fees</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">Reschedule requests</span>
            <span class="rn-value">{{ $pendingRequests }}</span>
            <span class="rn-note">Waiting for review</span>
        </div>

        <div class="rn-card">
            <span class="rn-label">Low-stock items</span>
            <span class="rn-value">{{ $lowStock->count() }}</span>
            <span class="rn-note">{{ $lowStock->pluck('name')->join(', ') ?: 'All stocked' }}</span>
        </div>
    </div>

    <div class="rn-dash">
        <div class="rn-dash-main">
            <div class="rn-card">
                <div class="rn-kv">
                    <h3>Sales, last 14 days</h3>
                    <span class="rn-note">
                        ₱{{ number_format($chartTotal, 0) }}
                        @if ($change !== null)
                            · {{ $change >= 0 ? '+' : '−' }}{{ abs($change) }}% vs the 14 days before
                        @else
                            · no sales in the 14 days before
                        @endif
                    </span>
                </div>

                @if ($chartTotal > 0)
                    <div class="rn-chart-wrap">
                        <div class="rn-chart-y">
                            @foreach ($axis['ticks'] as $tick)
                                <span>₱{{ number_format($tick, 0) }}</span>
                            @endforeach
                        </div>

                        <div class="rn-chart-plot">
                            <div class="rn-chart" style="--lines: {{ $axis['divisions'] }}">
                                @foreach ($days as $day)
                                    <div class="rn-chart-col {{ $loop->last ? 'now' : '' }}">
                                        <div class="rn-chart-bar"
                                             style="height: {{ max(2, (int) round($day['total'] / $chartTop * 100)) }}%"></div>
                                        <div class="rn-tip">
                                            <span class="rn-tip-date">{{ $day['full'] }}</span>
                                            <strong class="rn-tip-total">₱{{ number_format($day['total'], 0) }}</strong>
                                            <div class="rn-tip-row"><span>Online bookings</span><span>₱{{ number_format($day['online'], 0) }}</span></div>
                                            <div class="rn-tip-row"><span>Walk-ins</span><span>₱{{ number_format($day['walkins'], 0) }}</span></div>
                                            <div class="rn-tip-row"><span>Open play</span><span>₱{{ number_format($day['openPlay'], 0) }}</span></div>
                                            <div class="rn-tip-row"><span>Item sales</span><span>₱{{ number_format($day['items'], 0) }}</span></div>
                                            <div class="rn-tip-row"><span>Reschedule fees</span><span>₱{{ number_format($day['reschedule'], 0) }}</span></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="rn-chart-x">
                                @foreach ($days as $day)
                                    <span>{{ $day['date']->format('j') }}</span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @else
                    <p class="rn-note">No sales in the last 14 days.</p>
                @endif
            </div>

            <div class="rn-card">
                <div class="rn-kv">
                    <h3>Today on the courts</h3>
                    <span class="rn-note">{{ $usedPercent }}% of court hours in use</span>
                </div>

                <div class="rn-legend">
                    <span><i class="rn-sw booked"></i>Booked</span>
                    <span><i class="rn-sw openplay"></i>Open play</span>
                    <span><i class="rn-sw"></i>Free</span>
                    @if ($nowLeft !== null)
                        <span><i class="rn-sw now"></i>Now</span>
                    @endif
                </div>

                <div class="rn-tl">
                    @foreach ($courtRows as $row)
                        <div class="rn-tl-row">
                            <span class="rn-tl-name"><x-court-mark />{{ $row['court']->name }}</span>
                            <div class="rn-tl-cells">
                                @foreach ($row['cells'] as $cell)
                                    <span class="rn-tl-cell {{ $cell['state'] }}">
                                        @if (in_array($cell['state'], ['booked', 'openplay', 'blocked'], true))
                                            <span class="rn-tl-tip">
                                                <span class="rn-tl-tip-when">{{ $row['court']->name }} · {{ hour_label($cell['hour']) }} to {{ hour_label($cell['hour'] + 1) }}</span>
                                                <strong>{{ $cell['text'] }}</strong>
                                            </span>
                                        @endif
                                    </span>
                                @endforeach
                                @if ($nowLeft !== null)
                                    <i class="rn-tl-now" style="left: {{ $nowLeft }}%"></i>
                                @endif
                            </div>
                            <span class="rn-tl-used">{{ $row['used'] }} of {{ count($row['cells']) }} hrs</span>
                        </div>
                    @endforeach
                </div>

                @if ($courtRows->isNotEmpty())
                    <div class="rn-tl-axis">
                        <span class="rn-tl-axis-space"></span>
                        <div class="rn-tl-axis-labels">
                            @foreach ($courtRows->first()['cells'] as $index => $cell)
                                <span>{{ $index % 3 === 0 ? str_replace(':00', '', hour_label($cell['hour'])) : '' }}</span>
                            @endforeach
                        </div>
                        <span class="rn-tl-used"></span>
                    </div>
                @endif
            </div>

            <div class="rn-card">
                <div class="rn-kv">
                    <h3>Recent activity</h3>
                    <a class="rn-link" href="{{ route('audit.index') }}">All logs</a>
                </div>

                @forelse ($recent as $log)
                    @php
                        $record = $log->record_type
                            ? ' '.class_basename($log->record_type).($log->record_id ? ' #'.$log->record_id : '')
                            : '';
                        $detail = $log->details
                            ? ': '.collect($log->details)->take(3)->map(fn ($value) => is_scalar($value) ? $value : json_encode($value))->join(', ')
                            : '';
                    @endphp
                    <div class="rn-activity">
                        <span class="rn-activity-when">{{
                            ($log->created_at->isToday() ? 'Today' : $log->created_at->format('j M'))
                            .', '.$log->created_at->format('g:i A').' · '.($log->actor_label ?? 'Guest')
                        }}</span>
                        · {{ ucfirst(str_replace(['.', '_'], ' ', $log->action)) }}{{ $record }}{{ $detail }}
                    </div>
                @empty
                    <p class="rn-note">No activity yet.</p>
                @endforelse
            </div>

            <div class="rn-card">
                <h3>Business</h3>
                <div class="rn-kv">
                    <span>Name</span>
                    <span>RallyNest Courts</span>
                </div>
                <div class="rn-kv">
                    <span>Where</span>
                    <span>Baguio District, Davao City</span>
                </div>
                <div class="rn-kv">
                    <span>Rate per hour</span>
                    <span>₱{{ number_format((float) $setting->court_rate) }}</span>
                </div>
                <div class="rn-kv">
                    <span>Open play</span>
                    <span>₱{{ number_format((float) $setting->open_play_fee) }} per player</span>
                </div>
                <div class="rn-kv">
                    <span>Open hours</span>
                    <span>{{ hour_label($setting->open_hour) }} to {{ hour_label($setting->close_hour) }}</span>
                </div>
                <div class="rn-kv">
                    <span>Staff accounts</span>
                    <span>{{ $staffCount }}</span>
                </div>
            </div>
        </div>

        <aside class="rn-side-panel">
            <h3>Needs attention</h3>

            @if ($pendingRequests > 0)
                <div class="rn-attention">
                    <span>{{ $pendingRequests }} reschedule {{ $pendingRequests === 1 ? 'request' : 'requests' }} waiting</span>
                    <a class="rn-btn sm" href="{{ route('reschedules.index') }}">Review</a>
                </div>
            @endif

            @foreach ($sessions as $session)
                <div class="rn-attention">
                    <span>
                        Open play {{ hour_label($session->start_hour) }} to {{ hour_label($session->start_hour + $session->hours) }}:
                        {{ $session->players_count }} of {{ $session->max_players }} players
                    </span>
                    <a class="rn-btn sm" href="{{ route('open-play.show', $session) }}">Open play</a>
                </div>
            @endforeach

            @foreach ($lowStock as $item)
                <div class="rn-attention">
                    <span>{{ $item->name }}: {{ $item->stock }} left</span>
                    <a class="rn-btn sm" href="{{ route('inventory.index') }}">Inventory</a>
                </div>
            @endforeach

            @if ($cartCount > 0)
                <div class="rn-attention">
                    <span>Unfinished sale in POS ({{ $cartCount }} {{ $cartCount === 1 ? 'line' : 'lines' }})</span>
                    <a class="rn-btn sm" href="{{ route('pos.index') }}">POS</a>
                </div>
            @endif

            <div class="rn-attention">
                <span>Raining? Move affected bookings</span>
                <a class="rn-btn sm" href="{{ route('rain.index') }}">Rain reschedule</a>
            </div>
        </aside>
    </div>
</x-staff-layout>
