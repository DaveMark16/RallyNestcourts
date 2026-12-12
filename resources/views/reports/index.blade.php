@php
    $tabQuery = ['period' => $period, 'from' => $from->toDateString(), 'to' => $to->toDateString()];
    $exportQuery = $tabQuery + ['type' => $type, 'export' => 'csv'];
    $step = count($series ?? []) > 12 ? (int) ceil(count($series) / 12) : 1;
    $chartTitle = $period === 'monthly' ? 'Sales per month' : 'Sales per day';
    $axis = chart_axis((float) $seriesMax);
    $axisTop = max(1, $axis['top']);
@endphp

<x-staff-layout :title="__('Reports')">
    <div class="rn-page-head">
        <div>
            <h1 class="rn-h1">Reports</h1>
            <p class="rn-sub">Sales and supply from one database, no manual merging.</p>
        </div>
        <span class="rn-head-actions">
            <button type="button" class="rn-btn" onclick="window.print()">Print</button>
            <a class="rn-btn primary" href="{{ route('reports.index', $exportQuery) }}">Export CSV</a>
        </span>
    </div>

    @error('from')
        <div class="rn-err">{{ $message }}</div>
    @enderror
    @error('to')
        <div class="rn-err">{{ $message }}</div>
    @enderror

    <form method="GET" action="{{ route('reports.index') }}" class="rn-filters">
        <input type="hidden" name="type" value="{{ $type }}">
        <input type="hidden" name="period" value="{{ $period }}">

        <div class="rn-tabs">
            <a href="{{ route('reports.index', ['type' => 'sales'] + $tabQuery) }}"
               class="{{ $type === 'sales' ? 'on' : '' }}">Sales</a>
            <a href="{{ route('reports.index', ['type' => 'supply'] + $tabQuery) }}"
               class="{{ $type === 'supply' ? 'on' : '' }}">Supply</a>
        </div>

        <div class="rn-tabs">
            <a href="{{ route('reports.index', ['period' => 'daily', 'type' => $type] + $tabQuery) }}"
               class="{{ $period === 'daily' ? 'on' : '' }}">Daily</a>
            <a href="{{ route('reports.index', ['period' => 'monthly', 'type' => $type] + $tabQuery) }}"
               class="{{ $period === 'monthly' ? 'on' : '' }}">Monthly</a>
        </div>

        <label class="rn-field">From
            <input type="date" name="from" value="{{ $from->toDateString() }}" onchange="this.form.submit()">
        </label>
        <label class="rn-field">To
            <input type="date" name="to" value="{{ $to->toDateString() }}" onchange="this.form.submit()">
        </label>
    </form>

    @if ($type === 'supply')
        <div class="rn-kpis">
            <div class="rn-kpi">
                <span class="rn-label">Received</span>
                <span class="rn-value">{{ $received }}</span>
                <span class="rn-note">Stock added in these dates</span>
            </div>
            <div class="rn-kpi">
                <span class="rn-label">Sold</span>
                <span class="rn-value">{{ $sold }}</span>
                <span class="rn-note">Pieces sold at the counter</span>
            </div>
            <div class="rn-kpi">
                <span class="rn-label">Count changes</span>
                <span class="rn-value">{{ $adjustments }}</span>
                <span class="rn-note">Pieces gained or lost at a count</span>
            </div>
            <div class="rn-kpi">
                <span class="rn-label">Low stock now</span>
                <span class="rn-value">{{ $lowCount }}</span>
                <span class="rn-note">{{ $lowCount === 0 ? 'Nothing to reorder' : 'At or below the reorder level' }}</span>
            </div>
        </div>

        <div class="rn-card">
            <h3>By item</h3>

            @if ($rows->isEmpty())
                <p class="rn-note">No item yet. Add stock in the Inventory page.</p>
            @else
                <div class="rn-table-scroll">
                    <table class="rn-table">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th>Category</th>
                                <th class="r">Received</th>
                                <th class="r">Sold</th>
                                <th class="r">Other out</th>
                                <th class="r">Count change</th>
                                <th class="r">Stock now</th>
                                <th class="c">Reorder</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <td>
                                        <b>{{ $row['item']->name }}</b>
                                        @unless ($row['item']->is_active)
                                            <span class="rn-badge">Inactive</span>
                                        @endunless
                                    </td>
                                    <td>{{ $row['item']->category }}</td>
                                    <td class="r">{{ $row['received'] }}</td>
                                    <td class="r">{{ $row['sold'] }}</td>
                                    <td class="r">{{ $row['other_out'] }}</td>
                                    <td class="r">
                                        {{ $row['adjustment'] > 0 ? '+' : '' }}{{ $row['adjustment'] }}
                                    </td>
                                    <td class="r">
                                        {{ $row['item']->stock }}
                                        @if ($row['item']->isLow())
                                            <span class="rn-badge warn">Low</span>
                                        @endif
                                    </td>
                                    <td class="c">{{ $row['item']->reorder_level }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="rn-note">
                    "Count change" is the difference when staff set the stock to a counted number.
                </p>
            @endif
        </div>
    @else
        <div class="rn-kpis six">
            <div class="rn-kpi">
                <span class="rn-label">Total sales</span>
                <span class="rn-value">₱{{ number_format($total, 0) }}</span>
                <span class="rn-note">{{ $from->format('D j M') }} to {{ $to->format('D j M') }}</span>
            </div>
            <div class="rn-kpi">
                <span class="rn-label">Online bookings</span>
                <span class="rn-value">₱{{ number_format($online, 0) }}</span>
                <span class="rn-note">Paid online</span>
            </div>
            <div class="rn-kpi">
                <span class="rn-label">Walk-in court fees</span>
                <span class="rn-value">₱{{ number_format($courtFees, 0) }}</span>
                <span class="rn-note">Cash and e-wallet</span>
            </div>
            <div class="rn-kpi">
                <span class="rn-label">Open play fees</span>
                <span class="rn-value">₱{{ number_format($openPlayFees, 0) }}</span>
                <span class="rn-note">Paid at the counter</span>
            </div>
            <div class="rn-kpi">
                <span class="rn-label">Item sales</span>
                <span class="rn-value">₱{{ number_format($itemSales, 0) }}</span>
                <span class="rn-note">From the POS</span>
            </div>
            <div class="rn-kpi">
                <span class="rn-label">Reschedule fees</span>
                <span class="rn-value">₱{{ number_format($rescheduleFees, 0) }}</span>
                <span class="rn-note">From the POS</span>
            </div>
        </div>

        <div class="rn-card">
            <div class="rn-kv">
                <h3>{{ $chartTitle }}</h3>
                @if ($latest)
                    <span class="rn-note">
                        Latest, {{ $latest['full'] }}: ₱{{ number_format($latest['total'], 0) }}
                    </span>
                @endif
            </div>

            @if ($seriesMax <= 0)
                <p class="rn-note">No sale for these dates.</p>
            @else
                <div class="rn-chart-wrap">
                    <div class="rn-chart-y">
                        @foreach ($axis['ticks'] as $tick)
                            <span>₱{{ number_format($tick, 0) }}</span>
                        @endforeach
                    </div>

                    <div class="rn-chart-plot">
                        <div class="rn-chart" style="--lines: {{ $axis['divisions'] }}">
                            @foreach ($series as $point)
                                <div class="rn-chart-col {{ $loop->last ? 'now' : '' }}">
                                    <div class="rn-chart-bar"
                                         style="height: {{ max(2, (int) round($point['total'] / $axisTop * 100)) }}%"></div>
                                    <div class="rn-tip">
                                        <span class="rn-tip-date">{{ $point['full'] }}</span>
                                        <strong class="rn-tip-total">₱{{ number_format($point['total'], 0) }}</strong>
                                        <div class="rn-tip-row"><span>Online bookings</span><span>₱{{ number_format($point['online'], 0) }}</span></div>
                                        <div class="rn-tip-row"><span>Walk-ins</span><span>₱{{ number_format($point['walkins'], 0) }}</span></div>
                                        <div class="rn-tip-row"><span>Open play</span><span>₱{{ number_format($point['openPlay'], 0) }}</span></div>
                                        <div class="rn-tip-row"><span>Item sales</span><span>₱{{ number_format($point['items'], 0) }}</span></div>
                                        <div class="rn-tip-row"><span>Reschedule fees</span><span>₱{{ number_format($point['reschedule'], 0) }}</span></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="rn-chart-x">
                            @foreach ($series as $point)
                                <span>{{ ($loop->index % $step === 0 || $loop->last) ? $point['label'] : '' }}</span>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <div class="rn-card">
            <div class="rn-kv">
                <h3>{{ $period === 'monthly' ? 'Monthly breakdown' : 'Daily breakdown' }}</h3>
                <span class="rn-note">Latest first</span>
            </div>

            <div class="rn-table-scroll rows">
                <table class="rn-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th class="r">Online bookings</th>
                            <th class="r">Walk-ins</th>
                            <th class="r">Open play</th>
                            <th class="r">Item sales</th>
                            <th class="r">Reschedule fees</th>
                            <th class="r">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse (collect(array_reverse($series))->filter(fn (array $point) => $point['total'] > 0) as $point)
                            <tr>
                                <td>{{ $point['full'] }}</td>
                                <td class="r">₱{{ number_format($point['online'], 0) }}</td>
                                <td class="r">₱{{ number_format($point['walkins'], 0) }}</td>
                                <td class="r">₱{{ number_format($point['openPlay'], 0) }}</td>
                                <td class="r">₱{{ number_format($point['items'], 0) }}</td>
                                <td class="r">₱{{ number_format($point['reschedule'], 0) }}</td>
                                <td class="r"><b>₱{{ number_format($point['total'], 0) }}</b></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="rn-note">No sale for these dates.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="rn-row">
            <div class="rn-card">
                <h3>Receipts</h3>

                @if ($sales->isEmpty())
                    <p class="rn-note">No sale for these dates.</p>
                @else
                    <div class="rn-table-scroll">
                        <table class="rn-table">
                            <thead>
                                <tr>
                                    <th>Receipt</th>
                                    <th>Time</th>
                                    <th>Payment</th>
                                    <th class="r">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($sales as $sale)
                                    <tr>
                                        <td>{{ $sale->receipt_no }}</td>
                                        <td>{{ $sale->sold_at->format('j M, g:i A') }}</td>
                                        <td>{{ $sale->payment_method === 'cash' ? 'Cash' : 'E-wallet' }}</td>
                                        <td class="r">₱{{ number_format((float) $sale->total, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($count > $sales->count())
                        <p class="rn-note">Showing the latest {{ $sales->count() }} of {{ $count }} sales.</p>
                    @endif
                @endif
            </div>

            <div class="rn-card">
                <h3>Where the money came from</h3>

                <div class="rn-kv">
                    <span>Online bookings</span>
                    <span>₱{{ number_format($online, 2) }}</span>
                </div>
                <div class="rn-kv">
                    <span>Walk-in court fees</span>
                    <span>₱{{ number_format($courtFees, 2) }}</span>
                </div>
                <div class="rn-kv">
                    <span>Items</span>
                    <span>₱{{ number_format($itemSales, 2) }}</span>
                </div>
                <div class="rn-kv">
                    <span>Open play fees</span>
                    <span>₱{{ number_format($openPlayFees, 2) }}</span>
                </div>
                <div class="rn-kv">
                    <span>Reschedule fees</span>
                    <span>₱{{ number_format($rescheduleFees, 2) }}</span>
                </div>
                <div class="rn-kv">
                    <span>Total</span>
                    <span>₱{{ number_format($total, 2) }}</span>
                </div>

                <h3>Top items</h3>

                @if ($topItems->isEmpty())
                    <p class="rn-note">No item sold for these dates.</p>
                @else
                    @foreach ($topItems as $line)
                        <div class="rn-kv">
                            <span>{{ $line->description }} × {{ $line->qty }}</span>
                            <span>₱{{ number_format((float) $line->total, 2) }}</span>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    @endif
</x-staff-layout>
