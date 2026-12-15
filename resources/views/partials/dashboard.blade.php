@php
    use Illuminate\Support\Number;
    use Illuminate\Support\Str;
    $s = $stats;
    $tones = ['', 'info', 'danger'];
    $trackerTones = ['', 'accent', 'danger'];
@endphp
<div class="la-grid">
    <section class="la-card la-hero la-col-6">
        <h2 class="la-card-title">Records overview</h2>
        <p class="la-hero-sub">{{ number_format($s['total']) }} {{ Str::plural('record', $s['total']) }} across {{ count($s['resources']) }} {{ Str::plural('resource', count($s['resources'])) }}</p>
        <h3 class="la-hero-label">Resources</h3>
        @if ($s['resources'])
            <ul class="la-hero-list">
                @foreach (array_slice($s['resources'], 0, 4) as $res)
                    <li><span class="la-hero-chip">{{ Number::abbreviate($res['count']) }}</span><a href="{{ $res['url'] }}">{{ $res['label'] }}</a></li>
                @endforeach
            </ul>
        @else
            <p>Add a resource class to config/lara-admin.php to see it here.</p>
        @endif
        <div class="la-hero-art" aria-hidden="true"><i class="ti ti-chart-donut-3"></i></div>
    </section>

    <section class="la-card la-col-3">
        <div class="la-card-body" style="padding-bottom:0">
            <h2 class="la-card-title">Records added</h2>
            <p class="la-card-subtitle" style="margin-top:12px">Last 14 days</p>
            <p class="la-figure-sm">{{ number_format($s['fortnight']) }}</p>
        </div>
        <svg class="la-spark" viewBox="0 0 300 100" preserveAspectRatio="none" role="img" aria-label="Records added per day over the last 14 days">
            <defs><linearGradient id="la-spark-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#98bdff" stop-opacity="0.32"/><stop offset="1" stop-color="#98bdff" stop-opacity="0"/></linearGradient></defs>
            <path class="area" d="{{ $s['spark']['area'] }}"/><path class="line" d="{{ $s['spark']['line'] }}"/>
        </svg>
    </section>

    <section class="la-card la-col-3">
        <div class="la-card-body">
            <div style="display:flex;justify-content:space-between;gap:8px">
                <p style="color:var(--la-body)">Added this week</p>
                @if ($s['weekChange'] !== null)
                    <span class="{{ $s['weekChange'] >= 0 ? 'la-up' : 'la-down' }}">{{ $s['weekChange'] >= 0 ? '+' : '' }}{{ $s['weekChange'] }}%</span>
                @endif
            </div>
            <p class="la-figure-sm">{{ number_format($s['thisWeek']) }}</p>
            <div class="la-versus">
                <div class="la-versus-col">
                    <p class="la-versus-label">This week</p>
                    <p class="la-figure-sm" style="font-size:18px;margin-top:14px">{{ $s['weekShare'] }}%</p>
                    <p class="la-small la-muted">{{ number_format($s['thisWeek']) }}</p>
                </div>
                <div class="la-versus-divider"><span class="la-vs">VS</span></div>
                <div class="la-versus-col">
                    <p class="la-versus-label">Last week</p>
                    <p class="la-figure-sm" style="font-size:18px;margin-top:14px">{{ 100 - $s['weekShare'] }}%</p>
                    <p class="la-small la-muted">{{ number_format($s['lastWeek']) }}</p>
                </div>
            </div>
            <div class="la-split" role="img" aria-label="This week {{ $s['weekShare'] }} percent, last week {{ 100 - $s['weekShare'] }} percent"><span style="width:{{ $s['weekShare'] }}%"></span></div>
        </div>
    </section>

    <section class="la-card la-col-6">
        <div class="la-card-header">
            <div><h2 class="la-card-title">Weekly report</h2><p class="la-card-subtitle">Records added per day</p></div>
        </div>
        <div class="la-card-body" style="padding-top:0">
            <div class="la-report">
                <div>
                    <div class="la-report-figure">
                        <span class="la-figure">{{ number_format($s['thisWeek']) }}</span>
                        @if ($s['weekChange'] !== null)
                            <span class="{{ $s['weekChange'] >= 0 ? 'la-badge--success' : 'la-badge--danger' }}">{{ $s['weekChange'] >= 0 ? '+' : '' }}{{ $s['weekChange'] }}%</span>
                        @endif
                    </div>
                    <p class="la-report-note">Added this week, compared with {{ number_format($s['lastWeek']) }} last week.</p>
                </div>
                <div class="la-bars" role="img" aria-label="Records added each day this week">
                    @foreach ($s['days'] as $day)
                        <div @class(['la-bar', 'la-bar--today' => $day['today']]) title="{{ $day['count'] }} on {{ $day['label'] }}">
                            <div class="la-bar-track"><span class="la-bar-fill" style="height:{{ $day['height'] }}%"></span></div>
                            <small>{{ $day['label'] }}</small>
                        </div>
                    @endforeach
                </div>
            </div>
            @if ($s['resources'])
                <div class="la-report-split">
                    @foreach (array_slice($s['resources'], 0, 3) as $i => $res)
                        @php($tone = $tones[$i % 3])
                        <div>
                            <h3><span @class(['la-tile la-tile--sm', 'la-tile--'.$tone => $tone])><i class="ti ti-{{ $res['icon'] }}"></i></span><span>{{ $res['label'] }}</span></h3>
                            <p class="la-figure-sm">{{ number_format($res['week']) }}</p>
                            <div @class(['la-progress', 'la-progress--'.$tone => $tone])><span style="width:{{ $s['thisWeek'] ? round($res['week'] / $s['thisWeek'] * 100) : 0 }}%"></span></div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="la-card la-col-6">
        <div class="la-card-header">
            <div><h2 class="la-card-title">Records tracker</h2><p class="la-card-subtitle">All resources</p></div>
        </div>
        <div class="la-card-body" style="padding-top:0">
            <div class="la-tracker">
                <div>
                    <p class="la-figure">{{ number_format($s['total']) }}</p>
                    <p>Total records</p>
                    <ul class="la-tracker-list">
                        @foreach (array_slice($s['resources'], 0, 3) as $i => $res)
                            @php($tone = $trackerTones[$i % 3])
                            <li>
                                <span @class(['la-tile la-tile--lg', 'la-tile--'.$tone => $tone])><i class="ti ti-{{ $res['icon'] }}"></i></span>
                                <div><a href="{{ $res['url'] }}"><strong>{{ $res['label'] }}</strong></a><small>{{ number_format($res['count']) }}</small></div>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="la-gauge" role="img" aria-label="{{ $s['monthShare'] }} percent of records were added this month">
                    <svg viewBox="0 0 200 200" aria-hidden="true">
                        @foreach ($s['gauge'] as $t)
                            <line x1="{{ $t['x1'] }}" y1="{{ $t['y1'] }}" x2="{{ $t['x2'] }}" y2="{{ $t['y2'] }}" @class(['on' => $t['on']])/>
                        @endforeach
                    </svg>
                    <div class="la-gauge-label"><small>Added this month</small><strong>{{ $s['monthShare'] }}%</strong></div>
                </div>
            </div>
        </div>
    </section>

    <section class="la-card la-col-12">
        <div class="la-table-header" style="padding-bottom:20px">
            <div><h2 class="la-card-title">Latest records</h2><p class="la-card-subtitle">Newest first, across all resources</p></div>
        </div>
        <div class="la-table-wrap">
            <table class="la-table">
                <thead><tr><th scope="col">Record</th><th scope="col">Resource</th><th scope="col">Added</th><th class="la-cell-acts" scope="col"><span class="la-sr">Actions</span></th></tr></thead>
                <tbody>
                @forelse ($s['latest'] as $row)
                    <tr>
                        <td><div class="la-cell-main"><span class="la-tile"><i class="ti ti-{{ $row['icon'] }}"></i></span><strong>{{ $row['title'] }}</strong></div></td>
                        <td>{{ $row['resource'] }}</td>
                        <td>{{ $row['date'] }}</td>
                        <td class="la-cell-acts">@if ($row['url'])<a class="la-icon-btn" href="{{ $row['url'] }}" aria-label="Edit {{ $row['title'] }}"><i class="ti ti-pencil"></i></a>@endif</td>
                    </tr>
                @empty
                    <tr><td class="la-empty" colspan="4">Nothing has been added yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
