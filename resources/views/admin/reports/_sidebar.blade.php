@php
    $periodLabels = [
        'season' => 'Stagione',
        'today' => 'Oggi',
        'week' => 'Settimana',
        'month' => 'Mese',
        'quarter' => 'Trimestre',
        'year' => 'Anno',
        'all' => 'Tutto',
    ];
    $current = $current ?? 'index';
    $exportType = $exportType ?? null;
    $routeName = [
        'index' => 'admin.reports.index', 'revenue' => 'admin.reports.revenue',
        'bookings' => 'admin.reports.bookings', 'occupancy' => 'admin.reports.occupancy',
    ][$current] ?? 'admin.reports.index';
    $q = $rp->query();
    $seasons = \App\Models\Season::archive();
@endphp
<aside class="rpt-aside">
    <div class="rpt-aside-section">
        <div class="rpt-aside-label">Periodo</div>
        <div class="rpt-chips">
            @foreach($periodLabels as $value => $label)
                <a href="{{ route($routeName, ['period' => $value]) }}"
                   class="rpt-chip {{ $period === $value ? 'is-active' : '' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
    </div>

    {{-- Stagioni: archivio + confronto --}}
    <div class="rpt-aside-section">
        <div class="rpt-aside-label">Stagione</div>
        <form method="GET" action="{{ route($routeName) }}" class="d-flex flex-column gap-2">
            <input type="hidden" name="period" value="season">
            <select name="season" class="form-select form-select-sm" onchange="this.form.submit()">
                @foreach($seasons as $s)
                    <option value="{{ $s->id }}" @selected($rp->season?->is($s))>
                        {{ $s->name }}{{ $s->isCurrent() ? ' (in corso)' : '' }}
                    </option>
                @endforeach
                @unless($rp->season)
                    <option value="" selected>Scegli una stagione…</option>
                @endunless
            </select>
            @if($rp->season)
                <label class="small text-muted mb-0">Confronta con</label>
                <select name="compare" class="form-select form-select-sm" onchange="this.form.submit()">
                    @foreach($seasons as $s)
                        @continue($rp->season->is($s))
                        <option value="{{ $s->id }}" @selected($rp->compareSeason?->is($s))>{{ $s->name }}</option>
                    @endforeach
                </select>
            @endif
        </form>
        <a href="{{ route('admin.reports.seasons') }}" class="small d-inline-block mt-2"><i class="bi bi-pencil-square me-1"></i>Modifica date stagioni</a>
    </div>

    {{-- Intervallo personalizzato --}}
    <div class="rpt-aside-section">
        <div class="rpt-aside-label">Intervallo personalizzato</div>
        <form method="GET" action="{{ route($routeName) }}" class="d-flex flex-column gap-2">
            <input type="hidden" name="period" value="custom">
            <input type="date" name="from" class="form-control form-control-sm" required
                   value="{{ $period === 'custom' ? $startDate->toDateString() : '' }}" aria-label="Dal">
            <input type="date" name="to" class="form-control form-control-sm" required
                   value="{{ $period === 'custom' ? $endDate->toDateString() : '' }}" aria-label="Al">
            <button class="btn btn-sm btn-outline-primary">Applica</button>
        </form>
    </div>

    <div class="rpt-aside-section">
        <div class="rpt-aside-label">Report</div>
        <nav class="rpt-nav">
            <a href="{{ route('admin.reports.index', $q) }}"
               class="rpt-nav-link {{ $current === 'index' ? 'is-active' : '' }}">
                <i class="bi bi-grid-1x2"></i>Overview
            </a>
            <a href="{{ route('admin.reports.revenue', $q) }}"
               class="rpt-nav-link {{ $current === 'revenue' ? 'is-active' : '' }}">
                <i class="bi bi-cash-coin"></i>Ricavi
            </a>
            <a href="{{ route('admin.reports.bookings', $q) }}"
               class="rpt-nav-link {{ $current === 'bookings' ? 'is-active' : '' }}">
                <i class="bi bi-receipt"></i>Prenotazioni
            </a>
            <a href="{{ route('admin.reports.occupancy', $q) }}"
               class="rpt-nav-link {{ $current === 'occupancy' ? 'is-active' : '' }}">
                <i class="bi bi-bar-chart-fill"></i>Occupazione
            </a>
        </nav>
    </div>

    <div class="rpt-aside-section">
        <a href="{{ route('admin.reports.export-excel', $q) }}"
           class="rpt-aside-btn">
            <i class="bi bi-file-earmark-excel"></i>Esporta tutto (Excel)
        </a>
        @if($exportType)
            <a href="{{ route('admin.reports.export', array_merge($q, ['type' => $exportType])) }}"
               class="rpt-aside-btn rpt-aside-btn-ghost">
                <i class="bi bi-download"></i>Esporta CSV (questa scheda)
            </a>
        @endif
    </div>
</aside>
