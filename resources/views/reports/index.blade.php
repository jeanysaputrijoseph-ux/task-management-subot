@extends('layouts.dashboard')

@section('title', 'Laporan & Analitik')

@section('content')
    @php
        $activeReportTab = $filters['tab'] ?? 'tasks';
        $reportSections = $activeReportTab === 'schedule'
            ? [
                'summary' => ['Ringkasan', 'space_dashboard'],
                'branches' => ['Cabang & Divisi', 'domain'],
                'details' => ['Detail Jadwal', 'event_note'],
            ]
            : [
                'summary' => ['Ringkasan', 'space_dashboard'],
                'branches' => ['Cabang & Divisi', 'domain'],
                'employees' => ['Kinerja Karyawan', 'groups'],
                'details' => ['Detail Penugasan', 'table_view'],
            ];
        $activeSection = $filters['section'] ?? 'summary';
        $sectionFilters = collect($filters)->except(['employee_detail', 'employee_assignment_page'])->all();
    @endphp
    <div class="dashboard-content reports-page">
        @if (session('status'))
            <p class="form-success" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="form-errors" role="alert">
                <strong>Data belum dapat disimpan.</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="welcome-card reports-header" aria-labelledby="reports-title">
            <div class="welcome-card__copy">
                <h1 id="reports-title"><span class="material-symbols-outlined" aria-hidden="true">monitoring</span>Laporan &amp; Analitik</h1>
                <p class="reports-header__description">Pantau kinerja dan aktivitas tim Sukarobot.</p>
                <p class="reports-header__period">
                    <span class="material-symbols-outlined" aria-hidden="true">calendar_today</span>
                    {{ $period['start']->locale('id')->translatedFormat('d M Y') }} – {{ $period['end']->locale('id')->translatedFormat('d M Y') }}
                </p>
            </div>
            <details class="reports-export-menu">
                <summary class="button button--orange reports-export__trigger">
                    <span class="material-symbols-outlined" aria-hidden="true">download</span>
                    <span>Ekspor Laporan</span>
                    <span class="material-symbols-outlined reports-export__chevron" aria-hidden="true">expand_more</span>
                </summary>
                <div class="reports-export-menu__options">
                    @foreach (['xlsx' => ['Unduh Excel (.xlsx)', 'table_view'], 'pdf' => ['Unduh PDF (.pdf)', 'picture_as_pdf'], 'csv' => ['Unduh CSV (.csv)', 'csv']] as $format => [$label, $icon])
                        <a href="{{ route('reports.export', [...$filters, 'format' => $format]) }}">
                            <span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
            </details>
        </section>

        <nav class="reports-type-tabs" aria-label="Jenis laporan">
            @foreach (['tasks' => ['Laporan Penugasan', 'task_alt'], 'schedule' => ['Laporan Jadwal', 'calendar_month']] as $tabKey => [$tabLabel, $tabIcon])
                <a class="reports-tabs__link {{ ($filters['tab'] ?? 'tasks') === $tabKey ? 'is-active' : '' }}"
                    href="{{ route('reports.index', collect($filters)->only(['period_mode', 'period', 'month', 'year', 'start', 'end', 'branch', 'division', 'employee', 'trend', 'schedule_type', 'schedule_source', 'schedule_status', 'schedule_q', 'participant', 'include_personal'])->merge(['tab' => $tabKey, 'section' => 'summary'])->all()) }}"
                    @if (($filters['tab'] ?? 'tasks') === $tabKey) aria-current="page" @endif>
                    <span class="material-symbols-outlined" aria-hidden="true">{{ $tabIcon }}</span>{{ $tabLabel }}
                </a>
            @endforeach
        </nav>

        @if (($filters['tab'] ?? 'tasks') === 'tasks')
        @if (! $historyAvailable)
            <div class="reports-notice" role="status">
                <span class="material-symbols-outlined" aria-hidden="true">info</span>
                <p>
                    Data historis belum tersedia untuk seluruh periode ini. Pelacakan penugasan dimulai
                    {{ $historyTrackingStartedAt?->locale('id')->translatedFormat('d M Y') ?? 'tanpa tanggal yang tercatat' }};
                    metrik periode ini tidak ditampilkan agar data yang tidak tercatat tidak diperkirakan.
                </p>
            </div>
        @endif
        @endif

        <form class="filter-panel card reports-filters" method="GET" action="{{ route('reports.index') }}" aria-label="Filter laporan">
            <div class="reports-filter-heading">
                <h2><span class="material-symbols-outlined" aria-hidden="true">filter_alt</span>Filter Laporan</h2>
                <a class="reports-filter-reset" href="{{ route('reports.index', ['tab' => $filters['tab'] ?? 'tasks', 'section' => $activeSection]) }}">Atur ulang</a>
            </div>
            <div class="reports-filter-grid">
                <label class="reports-filter-field" for="reports-period-mode">
                    <span>Periode</span>
                    <select class="field-control" id="reports-period-mode" name="period_mode">
                        <option value="monthly" @selected(($filters['period_mode'] ?? 'monthly') === 'monthly')>Bulanan</option>
                        <option value="yearly" @selected(($filters['period_mode'] ?? '') === 'yearly')>Tahunan</option>
                        <option value="custom" @selected(($filters['period_mode'] ?? '') === 'custom')>Rentang khusus</option>
                    </select>
                </label>
                <div class="reports-period-month-year">
                    <span class="reports-period-month-year__label">Bulan &amp; Tahun</span>
                    <div class="reports-period-month-year__controls">
                        <label class="reports-filter-field reports-period-month" for="reports-month" @if (($filters['period_mode'] ?? 'monthly') !== 'monthly') hidden @endif>
                            <span class="sr-only">Bulan</span>
                            <select class="field-control" id="reports-month" name="month">
                                @foreach ([1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'] as $monthNumber => $monthName)
                                    <option value="{{ $monthNumber }}" @selected((int) ($filters['month'] ?? now()->month) === $monthNumber)>{{ $monthName }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="reports-filter-field reports-period-year" for="reports-year" @if (($filters['period_mode'] ?? 'monthly') === 'custom') hidden @endif>
                            <span class="sr-only">Tahun</span>
                            <input class="field-control" id="reports-year" name="year" type="number" min="2000" max="{{ now()->year }}" value="{{ $filters['year'] ?? now()->year }}">
                        </label>
                    </div>
                </div>
                <div class="custom-range reports-date-range" @if (($filters['period_mode'] ?? '') !== 'custom') hidden @endif>
                    <label class="reports-filter-field" for="reports-start">
                        <span>Tanggal mulai</span>
                        <input class="field-control" id="reports-start" name="start" type="date" value="{{ $filters['start'] ?? '' }}" @required(($filters['period_mode'] ?? '') === 'custom')>
                    </label>
                    <label class="reports-filter-field" for="reports-end">
                        <span>Tanggal akhir</span>
                        <input class="field-control" id="reports-end" name="end" type="date" value="{{ $filters['end'] ?? '' }}" @required(($filters['period_mode'] ?? '') === 'custom')>
                    </label>
                </div>
            @if (auth()->user()->isSuperAdmin())
                <label class="reports-filter-field" for="reports-branch">
                    <span>Cabang</span>
                    <select class="field-control" id="reports-branch" name="branch">
                        <option value="">Semua Cabang</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((string) ($filters['branch'] ?? '') === (string) $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            @if (($filters['tab'] ?? 'tasks') === 'tasks')
                <label class="reports-filter-field" for="reports-division">
                    <span>Divisi</span>
                    <select class="field-control" id="reports-division" name="division">
                        <option value="">Semua divisi</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected((string) ($filters['division'] ?? '') === (string) $division->id)>{{ $division->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            </div>
            <details class="reports-filter-more">
                <summary><span class="material-symbols-outlined" aria-hidden="true">tune</span>Filter lanjutan</summary>
                <div class="reports-filter-more__grid">
                    @if (($filters['tab'] ?? 'tasks') === 'tasks')
                        @if (auth()->user()->isSuperAdmin() || auth()->user()->isBranchAdmin())
                            <label class="reports-filter-field" for="reports-employee">
                                <span>Karyawan</span>
                                <select class="field-control" id="reports-employee" name="employee">
                                    <option value="">Semua karyawan</option>
                                    @foreach ($reportEmployees as $reportEmployee)
                                        <option value="{{ $reportEmployee->id }}" @selected((string) ($filters['employee'] ?? '') === (string) $reportEmployee->id)>{{ $reportEmployee->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                    @else
                        <label class="reports-filter-field" for="reports-schedule-type">
                            <span>Jenis jadwal</span>
                            <select class="field-control" id="reports-schedule-type" name="schedule_type">
                                <option value="">Semua jenis</option>
                                @foreach (\App\Models\CalendarEvent::EVENT_TYPES as $eventType)
                                    <option value="{{ $eventType }}" @selected(($filters['schedule_type'] ?? '') === $eventType)>{{ \App\Models\CalendarEvent::EVENT_TYPE_LABELS[$eventType] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="reports-filter-field" for="reports-schedule-status">
                            <span>Status</span>
                            <select class="field-control" id="reports-schedule-status" name="schedule_status">
                                @foreach (['all' => 'Semua status', 'scheduled' => 'Terjadwal', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $statusKey => $statusLabel)
                                    <option value="{{ $statusKey }}" @selected(($filters['schedule_status'] ?? 'all') === $statusKey)>{{ $statusLabel }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="reports-filter-field" for="reports-schedule-source">
                            <span>Sumber jadwal</span>
                            <select class="field-control" id="reports-schedule-source" name="schedule_source">
                                <option value="">Semua sumber</option>
                                <option value="manual" @selected(($filters['schedule_source'] ?? '') === 'manual')>Manual</option>
                                <option value="google" @selected(($filters['schedule_source'] ?? '') === 'google')>Google Calendar</option>
                            </select>
                        </label>
                        <label class="reports-filter-field" for="reports-schedule-search">
                            <span>Nama jadwal</span>
                            <input class="field-control" id="reports-schedule-search" type="search" name="schedule_q" value="{{ $filters['schedule_q'] ?? '' }}" placeholder="Cari nama jadwal">
                        </label>
                        @if (auth()->user()->isSuperAdmin() || auth()->user()->isBranchAdmin())
                            <label class="reports-filter-field" for="reports-participant">
                                <span>Peserta</span>
                                <select class="field-control" id="reports-participant" name="participant">
                                    <option value="">Semua peserta</option>
                                    @foreach ($participants as $participant)
                                        <option value="{{ $participant->id }}" @selected((string) ($filters['participant'] ?? '') === (string) $participant->id)>{{ $participant->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                        <label class="reports-personal-filter">
                            <input type="checkbox" name="include_personal" value="1" @checked((bool) ($filters['include_personal'] ?? false))>
                            <span>Sertakan jadwal pribadi</span>
                        </label>
                    @endif
                    <label class="reports-filter-field" for="reports-trend">
                        <span>Interval grafik</span>
                        <select class="field-control" id="reports-trend" name="trend">
                            <option value="daily" @selected(($filters['trend'] ?? 'daily') === 'daily')>Harian</option>
                            <option value="weekly" @selected(($filters['trend'] ?? 'daily') === 'weekly')>Mingguan</option>
                            <option value="monthly" @selected(($filters['trend'] ?? 'daily') === 'monthly')>Bulanan</option>
                        </select>
                    </label>
                </div>
            </details>
            @foreach ($filters as $key => $value)
                @if (! in_array($key, ['period', 'period_mode', 'month', 'year', 'start', 'end', 'branch', 'division', 'employee', 'trend', 'tab', 'section', 'branch_page', 'division_page', 'employee_page', 'assignment_page', 'schedule_page', 'schedule_q', 'schedule_type', 'schedule_source', 'schedule_status', 'participant', 'include_personal'], true))
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach
            <input type="hidden" name="tab" value="{{ $filters['tab'] ?? 'tasks' }}">
            <input type="hidden" name="section" value="{{ $activeSection }}">
            <div class="reports-filter-actions">
                <button class="button button--orange" type="submit" data-loading-text="Memuat laporan…">Terapkan Filter</button>
            </div>
        </form>

        <nav class="reports-section-tabs" aria-label="Bagian laporan">
            @foreach ($reportSections as $sectionKey => [$sectionLabel, $sectionIcon])
                <a href="{{ route('reports.index', [...$sectionFilters, 'section' => $sectionKey]) }}"
                    class="reports-section-tabs__link {{ $activeSection === $sectionKey ? 'is-active' : '' }}"
                    @if ($activeSection === $sectionKey) aria-current="page" @endif>
                    <span class="material-symbols-outlined" aria-hidden="true">{{ $sectionIcon }}</span>{{ $sectionLabel }}
                </a>
            @endforeach
        </nav>

        @if (($filters['tab'] ?? 'tasks') === 'tasks')
        @if ($activeSection === 'summary')

        <section class="reports-section" aria-labelledby="reports-overview-title">
            <div class="reports-section__heading">
                <div>
                    <h2 id="reports-overview-title">Ringkasan Penugasan</h2>
                    <p>Ikhtisar kondisi penugasan pada periode terpilih.</p>
                </div>
            </div>
            <div class="reports-kpi-grid">
                @foreach ([
                    ['Total Penugasan', $summary['total_assignments'], 'assignment', 'orange', null, false, 'Penugasan dalam kelompok laporan; satu tugas dapat memiliki beberapa penugasan.'],
                    ['Selesai', $summary['completed_assignments'], 'task_alt', 'teal', $comparison['completed'], false, 'Penugasan berstatus selesai pada akhir periode.'],
                    ['Terlambat', $summary['overdue_at_period_end'], 'warning', 'red', null, false, 'Penugasan aktif yang melewati tenggat pada akhir periode.'],
                    ['Tingkat Penyelesaian', $summary['completion_rate'], 'donut_small', 'blue', $comparison['completion_rate'], true, 'Penugasan selesai dibandingkan kelompok yang tidak dibatalkan atau dialihkan.'],
                ] as [$label, $value, $icon, $tone, $comparisonMetric, $isRate, $detail])
                    <article class="reports-kpi-card reports-kpi-card--{{ $tone }}" title="{{ $detail }}">
                        <div class="reports-kpi-card__top">
                            <span>{{ $label }}</span>
                            <span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>
                        </div>
                        <strong class="reports-kpi-card__value">
                            @if ($value === null)
                                Belum tersedia
                            @elseif ($isRate)
                                {{ number_format((float) $value, 1) }}%
                            @else
                                {{ number_format((int) $value) }}
                            @endif
                        </strong>
                        @if ($comparisonMetric !== null)
                            <small class="reports-kpi-card__comparison">
                                @if ($comparisonMetric['previous'] === null)
                                    Periode sebelumnya: belum tersedia
                                @else
                                    Sebelumnya {{ $isRate ? number_format((float) $comparisonMetric['previous'], 1).'%' : number_format((int) $comparisonMetric['previous']) }}
                                @endif
                            </small>
                        @endif
                    </article>
                @endforeach
            </div>
            <div class="reports-secondary-stats" aria-label="Statistik penugasan lainnya">
                @foreach ([
                    ['Sedang Dikerjakan', $summary['in_progress_assignments'], 'autorenew'],
                    ['Belum Dimulai', $summary['not_started_assignments'], 'pending_actions'],
                    ['Dibatalkan', $summary['cancelled_assignments'], 'block'],
                    ['Tepat Waktu', $summary['on_time_completion_rate'], 'schedule'],
                ] as [$label, $value, $icon])
                    <div class="reports-secondary-stats__item">
                        <span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>
                        <span>{{ $label }}</span>
                        <strong>
                            @if ($value === null)
                                Belum tersedia
                            @elseif ($label === 'Tepat Waktu')
                                {{ number_format((float) $value, 1) }}%
                            @else
                                {{ number_format((int) $value) }}
                            @endif
                        </strong>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="reports-summary-panels">
        <section class="card reports-panel reports-panel--trend" aria-labelledby="reports-trend-title">
            @php
                $trendChart = [
                    'width' => max(760, count($trend['points']) * 88),
                    'left' => 58,
                    'right' => max(760, count($trend['points']) * 88) - 20,
                    'top' => 22,
                    'bottom' => 222,
                    'height' => 200,
                    'series' => [
                        'created' => ['height' => 'created_height', 'value' => 'created', 'label' => 'Dibuat', 'class' => 'created', 'points' => []],
                        'completed' => ['height' => 'completed_height', 'value' => 'completed', 'label' => 'Selesai', 'class' => 'completed', 'points' => []],
                        'became_overdue' => ['height' => 'overdue_height', 'value' => 'became_overdue', 'label' => 'Mulai terlambat', 'class' => 'overdue', 'points' => []],
                    ],
                    'points' => [],
                ];
                $trendChart['maximum'] = max(1, ...array_map(
                    fn (array $point): int => max($point['created'] ?? 0, $point['completed'] ?? 0, $point['became_overdue'] ?? 0),
                    $trend['points'],
                ));
                $trendChart['ticks'] = array_map(
                    fn (int $step): string => number_format(
                        $trendChart['maximum'] * (3 - $step) / 3,
                        $trendChart['maximum'] < 4 && $step < 3 ? 1 : 0,
                    ),
                    range(0, 3),
                );

                foreach ($trend['points'] as $index => $point) {
                    $pointCount = count($trend['points']);
                    $x = $pointCount > 1
                        ? $trendChart['left'] + $index * ($trendChart['right'] - $trendChart['left']) / ($pointCount - 1)
                        : ($trendChart['left'] + $trendChart['right']) / 2;
                    $trendChart['points'][] = ['x' => $x, 'label' => $point['label']];

                    foreach ($trendChart['series'] as $key => $series) {
                        $height = $point[$series['height']] ?? null;
                        if ($height === null || ($key !== 'created' && ! $trend['history_available'])) {
                            continue;
                        }

                        $trendChart['series'][$key]['points'][] = [
                            'x' => $x,
                            'y' => $trendChart['bottom'] - ($height / 100 * $trendChart['height']),
                            'label' => $point['label'],
                            'value' => $point[$series['value']],
                        ];
                    }
                }

                foreach ($trendChart['series'] as $key => $series) {
                    $firstPoint = $series['points'][0] ?? null;
                    $lastPoint = $series['points'] === [] ? null : $series['points'][count($series['points']) - 1];
                    $pathCommands = [];
                    foreach ($series['points'] as $index => $point) {
                        if ($index === 0) {
                            $pathCommands[] = 'M '.$point['x'].' '.$point['y'];
                            continue;
                        }

                        $previous = $series['points'][$index - 1];
                        $beforePrevious = $series['points'][max(0, $index - 2)];
                        $next = $series['points'][min(count($series['points']) - 1, $index + 1)];
                        $controlOne = [
                            $previous['x'] + ($point['x'] - $beforePrevious['x']) / 6,
                            $previous['y'] + ($point['y'] - $beforePrevious['y']) / 6,
                        ];
                        $controlTwo = [
                            $point['x'] - ($next['x'] - $previous['x']) / 6,
                            $point['y'] - ($next['y'] - $previous['y']) / 6,
                        ];
                        $pathCommands[] = sprintf(
                            'C %.2f %.2f %.2f %.2f %.2f %.2f',
                            $controlOne[0],
                            $controlOne[1],
                            $controlTwo[0],
                            $controlTwo[1],
                            $point['x'],
                            $point['y'],
                        );
                    }
                    $linePath = implode(' ', $pathCommands);
                    $areaPoints = $firstPoint && $lastPoint
                        ? $linePath.' L '.$lastPoint['x'].' '.$trendChart['bottom'].' L '.$firstPoint['x'].' '.$trendChart['bottom'].' Z'
                        : '';
                    $trendChart['series'][$key]['line_path'] = $linePath;
                    $trendChart['series'][$key]['area_path'] = $areaPoints;
                }
            @endphp
            <div class="reports-panel__heading">
                <div>
                    <span class="material-symbols-outlined" aria-hidden="true">show_chart</span>
                    <div><h2 id="reports-trend-title">Tren Kinerja Tugas</h2><p>Perubahan penugasan berdasarkan tanggal aktivitas.</p></div>
                </div>
                <span class="reports-panel__aside">{{ ['daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan'][$trend['granularity']] }}</span>
            </div>
            <div class="reports-chart-legend" aria-label="Keterangan grafik">
                <span><i class="reports-chart-legend__swatch reports-chart-legend__swatch--created"></i>Dibuat</span>
                @if ($trend['history_available'])
                    <span><i class="reports-chart-legend__swatch reports-chart-legend__swatch--completed"></i>Selesai</span>
                    <span><i class="reports-chart-legend__swatch reports-chart-legend__swatch--overdue"></i>Mulai terlambat</span>
                @endif
            </div>
            @if (! $trend['history_available'])
                <p class="reports-empty-state">Tren belum tersedia untuk periode ini karena sebagian rentang waktunya mendahului awal pelacakan histori.</p>
            @elseif ($trend['points'] === [])
                <p class="reports-empty-state">Belum ada data penugasan pada periode ini.</p>
            @else
                @php
                    $trendMaximum = max(1, ...array_map(
                        fn (array $point): int => max(
                            (int) ($point['created'] ?? 0),
                            $trend['history_available'] ? (int) ($point['completed'] ?? 0) : 0,
                            $trend['history_available'] ? (int) ($point['became_overdue'] ?? 0) : 0,
                        ),
                        $trend['points'],
                    ));
                    $trendSeries = [
                        'created' => ['label' => 'Dibuat', 'class' => 'created'],
                        'completed' => ['label' => 'Selesai', 'class' => 'completed'],
                        'became_overdue' => ['label' => 'Mulai terlambat', 'class' => 'overdue'],
                    ];
                @endphp
                <div class="reports-trend">
                    <div class="reports-bar-chart__axis" aria-hidden="true">
                        @foreach (range(4, 0) as $tick)
                            <span>{{ (int) ceil($trendMaximum * $tick / 4) }}</span>
                        @endforeach
                    </div>
                    <div class="reports-bar-chart__scroll">
                        <div class="reports-bar-chart__plot" style="--trend-point-count: {{ count($trend['points']) }}" role="img" aria-label="Grafik batang berkelompok penugasan dibuat, selesai, dan mulai terlambat">
                            @foreach ($trend['points'] as $point)
                                <div class="reports-bar-chart__group">
                                    <div class="reports-bar-chart__bars">
                                        @foreach ($trendSeries as $seriesKey => $series)
                                            @php
                                                $barValue = (int) ($point[$seriesKey] ?? 0);
                                                $barVisible = $seriesKey === 'created' || $trend['history_available'];
                                            @endphp
                                            @if ($barVisible)
                                                <span class="reports-bar-chart__bar reports-bar-chart__bar--{{ $series['class'] }}"
                                                    style="--bar-height: {{ $barValue === 0 ? 0 : max(3, (int) round($barValue / $trendMaximum * 100)) }}%"
                                                    title="{{ $point['label'] }} · {{ $series['label'] }}: {{ $barValue }}"
                                                    aria-hidden="true"></span>
                                            @endif
                                        @endforeach
                                    </div>
                                    <span class="reports-bar-chart__label">{{ $point['label'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
            <div class="reports-overdue-summary">
                <div><span>Menjadi terlambat pada periode</span><strong>{{ $summary['became_overdue'] === null ? 'Belum tersedia' : number_format($summary['became_overdue']) }}</strong></div>
                <div><span>Terlambat pada akhir periode</span><strong>{{ $summary['overdue_at_period_end'] === null ? 'Belum tersedia' : number_format($summary['overdue_at_period_end']) }}</strong></div>
                <div><span>Terlambat saat ini</span><strong>{{ number_format($summary['current_overdue']) }}</strong></div>
            </div>
        </section>

        <section class="card reports-panel reports-panel--distribution" aria-labelledby="reports-distribution-title">
            <div class="reports-panel__heading">
                <div>
                    <span class="material-symbols-outlined" aria-hidden="true">stacked_bar_chart</span>
                    <div><h2 id="reports-distribution-title">Distribusi Status Tugas</h2><p>Kategori alur kerja penugasan aktif pada akhir periode.</p></div>
                </div>
                <span class="reports-panel__aside">{{ $distributionAvailable ? number_format($distributionTotal).' Penugasan' : 'Belum tersedia' }}</span>
            </div>
            @if (! $distributionAvailable)
                <p class="reports-empty-state">Distribusi status belum tersedia untuk akhir periode yang dipilih.</p>
            @elseif ($distributionTotal === 0)
                <p class="reports-empty-state">Tidak ada penugasan aktif pada periode ini.</p>
            @else
                <div class="reports-distribution">
                    <div class="reports-status-stacked-bar" role="img" aria-label="Distribusi {{ number_format($distributionTotal) }} penugasan">
                        @foreach ($distribution as $category)
                            @if ($category['count'] > 0)
                                <span class="reports-status-stacked-bar__segment reports-status-stacked-bar__segment--{{ $category['key'] }}"
                                    style="--segment-width: {{ $category['percentage'] }}%"
                                    title="{{ $category['label'] }}: {{ number_format($category['count']) }}"></span>
                            @endif
                        @endforeach
                    </div>
                    <div class="reports-distribution__legend">
                        @foreach ($distribution as $category)
                            <div class="reports-distribution__item">
                                <i class="reports-status-stacked-bar__swatch reports-status-stacked-bar__swatch--{{ $category['key'] }}"></i>
                                <span>{{ $category['label'] }}</span>
                                <strong>{{ number_format($category['count']) }}</strong>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
            <p class="reports-panel__note">Penugasan yang dialihkan atau dibatalkan tidak ditampilkan sebagai kategori alur kerja.</p>
        </section>
        </div>
        @endif

        @if ($activeSection === 'branches')
        <div class="reports-branch-report-list">
            @if (auth()->user()->isSuperAdmin() || auth()->user()->isBranchAdmin())
                <section class="card reports-panel reports-branch-comparison" aria-labelledby="reports-branch-comparison-title">
                    <div class="reports-panel__heading">
                        <div>
                            <span class="material-symbols-outlined" aria-hidden="true">monitoring</span>
                            <div><h2 id="reports-branch-comparison-title">Perbandingan Kinerja Cabang</h2><p>Tingkat penyelesaian dihitung dari penugasan dalam periode laporan.</p></div>
                        </div>
                        @if (isset($filters['branch']))
                            <a class="reports-filter-reset" href="{{ route('reports.index', collect($filters)->except(['branch', 'division', 'branch_page', 'division_page'])->all()) }}">Lihat semua cabang</a>
                        @endif
                    </div>
                    <div class="reports-branch-comparison-list">
                        @forelse ($branchComparison as $branch)
                            <div class="reports-branch-comparison-row">
                                <a href="{{ route('reports.index', [...collect($sectionFilters)->except(['branch_page', 'division_page'])->all(), 'branch' => $branch['id'], 'section' => 'branches']) }}">
                                    <span>{{ $branch['name'] }}</span>
                                    <strong>{{ $branch['total'] === null ? 'Belum tersedia' : number_format($branch['total']).' penugasan' }}</strong>
                                </a>
                                @if ($branch['completion_rate'] === null)
                                    <span class="reports-branch-comparison-row__unavailable">Tingkat penyelesaian belum tersedia</span>
                                @else
                                    <div class="reports-progress">
                                        <span><i style="width: {{ min(100, max(0, $branch['completion_rate'])) }}%"></i></span>
                                        <strong>{{ number_format($branch['completion_rate'], 1) }}%</strong>
                                    </div>
                                @endif
                            </div>
                        @empty
                            <p class="reports-empty-state">Belum ada data cabang untuk periode ini.</p>
                        @endforelse
                    </div>
                </section>

                <section class="card reports-panel" aria-labelledby="reports-branch-title">
                    <div class="reports-panel__heading">
                        <div>
                            <span class="material-symbols-outlined" aria-hidden="true">domain</span>
                            <div><h2 id="reports-branch-title">Rincian Cabang</h2><p>Jumlah dihitung per penugasan individual.</p></div>
                        </div>
                    </div>
                    <div class="reports-table-wrap">
                        <table class="reports-table reports-table--compact">
                            <thead><tr><th scope="col">Cabang</th><th scope="col">Penugasan</th><th scope="col">Selesai</th><th scope="col">Sedang dikerjakan</th><th scope="col">Belum dimulai</th><th scope="col">Terlambat</th><th scope="col">Tingkat penyelesaian</th><th scope="col">Detail</th></tr></thead>
                            <tbody>
                                @forelse ($branchPerformance as $branch)
                                    <tr>
                                        <th scope="row">{{ $branch['name'] }}</th>
                                        <td>{{ $branch['total'] === null ? 'Belum tersedia' : number_format($branch['total']) }}</td>
                                        <td>{{ $branch['completed'] === null ? 'Belum tersedia' : number_format($branch['completed']) }}</td>
                                        <td>{{ $branch['in_progress'] === null ? 'Belum tersedia' : number_format($branch['in_progress']) }}</td>
                                        <td>{{ $branch['not_started'] === null ? 'Belum tersedia' : number_format($branch['not_started']) }}</td>
                                        <td><span class="reports-status-badge reports-status-badge--late">{{ $branch['overdue'] === null ? 'Belum tersedia' : number_format($branch['overdue']) }}</span></td>
                                        <td>
                                            @if ($branch['completion_rate'] === null)
                                                Belum tersedia
                                            @else
                                                <div class="reports-progress"><span><i style="width: {{ min(100, max(0, $branch['completion_rate'])) }}%"></i></span><strong>{{ number_format($branch['completion_rate'], 1) }}%</strong></div>
                                            @endif
                                        </td>
                                        <td><a class="button button--outline-neutral reports-table__action" href="{{ route('reports.index', [...collect($sectionFilters)->except(['branch_page', 'division_page'])->all(), 'branch' => $branch['id'], 'section' => 'branches']) }}">Lihat divisi</a></td>
                                    </tr>
                                @empty
                                    <tr><td class="reports-table__empty" colspan="8">Belum ada data cabang untuk periode ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <x-reports.pagination
                        :paginator="$branchPerformance"
                        :filters="$filters"
                        :page-size-options="$pageSizeOptions"
                        page-key="branch_page"
                        per-page-key="branch_per_page"
                        record-label="cabang"
                    />
                </section>

                <section class="card reports-panel" aria-labelledby="reports-division-title">
                    <div class="reports-panel__heading">
                        <div>
                            <span class="material-symbols-outlined" aria-hidden="true">groups</span>
                            <div><h2 id="reports-division-title">Rincian Divisi</h2><p>Nama cabang membedakan divisi yang memiliki nama sama.</p></div>
                        </div>
                    </div>
                    <div class="reports-table-wrap">
                        <table class="reports-table reports-table--compact">
                            <thead><tr><th scope="col">Divisi</th><th scope="col">Cabang</th><th scope="col">Penugasan</th><th scope="col">Selesai</th><th scope="col">Terlambat</th><th scope="col">Tingkat penyelesaian</th></tr></thead>
                            <tbody>
                                @forelse ($divisionPerformance as $division)
                                    <tr>
                                        <th scope="row">{{ $division['name'] }}</th>
                                        <td>{{ $division['branch'] }}</td>
                                        <td>{{ $division['total'] === null ? 'Belum tersedia' : number_format($division['total']) }}</td>
                                        <td>{{ $division['completed'] === null ? 'Belum tersedia' : number_format($division['completed']) }}</td>
                                        <td><span class="reports-status-badge reports-status-badge--late">{{ $division['overdue'] === null ? 'Belum tersedia' : number_format($division['overdue']) }}</span></td>
                                        <td>
                                            @if ($division['completion_rate'] === null)
                                                Belum tersedia
                                            @else
                                                <div class="reports-progress"><span><i style="width: {{ min(100, max(0, $division['completion_rate'])) }}%"></i></span><strong>{{ number_format($division['completion_rate'], 1) }}%</strong></div>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td class="reports-table__empty" colspan="6">Belum ada data divisi untuk periode ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <x-reports.pagination :paginator="$divisionPerformance" :filters="$filters" :page-size-options="$pageSizeOptions" page-key="division_page" per-page-key="division_per_page" record-label="divisi" />
                </section>
            @else
                <div class="card reports-panel reports-empty-panel">
                    <span class="material-symbols-outlined" aria-hidden="true">lock</span>
                    <p>Rekap cabang dan divisi hanya tersedia bagi Admin Cabang dan Super Admin.</p>
                </div>
            @endif
        </div>
        @endif

        @if ($activeSection === 'employees')
        <section class="card reports-panel" aria-labelledby="reports-employee-title">
            <div class="reports-panel__heading">
                <div>
                    <span class="material-symbols-outlined" aria-hidden="true">groups</span>
                    <div><h2 id="reports-employee-title">Beban Kerja &amp; Kinerja Karyawan</h2><p>Setiap baris mewakili seorang karyawan dan penugasan pada periode.</p></div>
                </div>
            </div>
            <form class="reports-subfilters" method="GET" action="{{ route('reports.index') }}" aria-label="Cari dan urutkan karyawan">
                @foreach ($filters as $key => $value)
                    @if (! in_array($key, ['employee_q', 'employee_sort', 'employee_direction', 'employee_page', 'assignment_page'], true))
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endif
                @endforeach
                <label class="reports-search"><span class="sr-only">Cari karyawan</span><input class="field-control" type="search" name="employee_q" value="{{ $filters['employee_q'] ?? '' }}" placeholder="Cari nama karyawan…"></label>
                <label><span class="sr-only">Urutkan karyawan berdasarkan</span>
                    <select class="field-control" name="employee_sort">
                        @foreach (['name' => 'Nama karyawan', 'total' => 'Total penugasan', 'completed' => 'Selesai', 'in_progress' => 'Sedang dikerjakan', 'not_started' => 'Belum dimulai', 'overdue' => 'Terlambat pada akhir periode'] as $sortKey => $sortLabel)
                            <option value="{{ $sortKey }}" @selected(($filters['employee_sort'] ?? 'name') === $sortKey)>{{ $sortLabel }}</option>
                        @endforeach
                    </select>
                </label>
                <label><span class="sr-only">Arah pengurutan</span>
                    <select class="field-control" name="employee_direction">
                        <option value="asc" @selected(($filters['employee_direction'] ?? 'asc') === 'asc')>Naik</option>
                        <option value="desc" @selected(($filters['employee_direction'] ?? 'asc') === 'desc')>Turun</option>
                    </select>
                </label>
                <button class="button button--subtle" type="submit" data-loading-text="Memuat karyawan…">Terapkan</button>
            </form>
            <div class="reports-table-wrap">
                <table class="reports-table">
                    <thead><tr><th scope="col">Nama karyawan</th><th scope="col">Cabang</th><th scope="col">Divisi</th><th scope="col">Penugasan</th><th scope="col">Selesai</th><th scope="col">Sedang dikerjakan</th><th scope="col">Belum dimulai</th><th scope="col">Terlambat</th><th scope="col">Tingkat penyelesaian</th><th scope="col">Tepat waktu</th><th scope="col">Dibatalkan</th><th scope="col">Detail</th></tr></thead>
                    <tbody>
                        @forelse ($employeePerformance as $employee)
                            <tr>
                                <th scope="row">{{ $employee['name'] }}</th><td>{{ $employee['branch'] }}</td><td>{{ $employee['division'] }}</td>
                                <td>{{ $employee['total'] === null ? 'Belum tersedia' : number_format($employee['total']) }}</td>
                                <td>{{ $employee['completed'] === null ? 'Belum tersedia' : number_format($employee['completed']) }}</td>
                                <td>{{ $employee['in_progress'] === null ? 'Belum tersedia' : number_format($employee['in_progress']) }}</td>
                                <td>{{ $employee['not_started'] === null ? 'Belum tersedia' : number_format($employee['not_started']) }}</td>
                                <td><span class="reports-status-badge reports-status-badge--late">{{ $employee['overdue'] === null ? 'Belum tersedia' : number_format($employee['overdue']) }}</span></td>
                                <td>
                                    @if ($employee['completion_rate'] === null)
                                        Belum tersedia
                                    @else
                                        <div class="reports-progress"><span><i style="width: {{ min(100, max(0, $employee['completion_rate'])) }}%"></i></span><strong>{{ number_format($employee['completion_rate'], 1) }}%</strong></div>
                                    @endif
                                </td>
                                <td>{{ $employee['on_time_rate'] === null ? 'Belum tersedia' : number_format($employee['on_time_rate'], 1).'%' }}</td>
                                <td>{{ $employee['cancelled'] === null ? 'Belum tersedia' : number_format($employee['cancelled']) }}</td>
                                <td><a class="button button--outline-neutral reports-table__action" href="{{ route('reports.index', [...$sectionFilters, 'section' => 'employees', 'employee_detail' => $employee['id'], 'employee_assignment_page' => 1]) }}">Lihat detail</a></td>
                            </tr>
                        @empty
                            <tr><td class="reports-table__empty" colspan="12">Tidak ada data karyawan yang cocok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-reports.pagination
                :paginator="$employeePerformance"
                :filters="$filters"
                :page-size-options="$pageSizeOptions"
                page-key="employee_page"
                per-page-key="employee_per_page"
                record-label="karyawan"
            />
        </section>
        @endif
        @if ($employeeDetail !== null)
            <dialog class="reports-detail-dialog" id="employee-report-detail-dialog" data-reports-detail-dialog aria-labelledby="employee-report-detail-title">
                <div class="reports-detail-dialog__header">
                    <div>
                        <span class="material-symbols-outlined" aria-hidden="true">person_search</span>
                        <div>
                            <h2 id="employee-report-detail-title">{{ $employeeDetail->name }}</h2>
                            <p>{{ $employeeDetail->branch?->name ?? 'Cabang tidak tersedia' }} · {{ $employeeDetail->division?->name ?? 'Divisi tidak tersedia' }}</p>
                        </div>
                    </div>
                    <button class="reports-detail-dialog__close" type="button" data-close-dialog aria-label="Tutup detail karyawan">
                        <span class="material-symbols-outlined" aria-hidden="true">close</span>
                    </button>
                </div>
                <div class="reports-detail-dialog__body">
                    <div class="reports-detail-metrics">
                        @foreach ([
                            ['Penugasan', 'total'],
                            ['Selesai', 'completed'],
                            ['Sedang dikerjakan', 'in_progress'],
                            ['Belum dimulai', 'not_started'],
                            ['Terlambat', 'overdue'],
                        ] as [$metricLabel, $metricKey])
                            <div><span>{{ $metricLabel }}</span><strong>{{ $employeeDetailMetrics[$metricKey] === null ? 'Belum tersedia' : number_format($employeeDetailMetrics[$metricKey]) }}</strong></div>
                        @endforeach
                    </div>
                    <div class="reports-panel__heading reports-detail-dialog__section-heading">
                        <div><span class="material-symbols-outlined" aria-hidden="true">assignment</span><div><h3>Rincian penugasan</h3><p>Histori dan status penugasan pada periode terpilih.</p></div></div>
                    </div>
                    <div class="reports-table-wrap">
                        <table class="reports-table reports-table--compact">
                            <thead><tr><th scope="col">Tugas</th><th scope="col">Status</th><th scope="col">Tenggat</th><th scope="col">Selesai</th></tr></thead>
                            <tbody>
                                @forelse ($employeeDetailAssignments as $assignment)
                                    <tr>
                                        <th scope="row">
                                            @if ($assignment->task)
                                                <a class="reports-task-link" href="{{ route('reports.index', [...$sectionFilters, 'section' => 'details', 'task_id' => $assignment->task_id]) }}">{{ $assignment->task->title }}</a>
                                            @else
                                                Tugas tidak tersedia
                                            @endif
                                        </th>
                                        <td><span class="reports-status-badge" style="--report-status-color: {{ $assignment->status?->color ?? '#64748b' }}">{{ $assignment->status?->name ?? 'Status tidak tersedia' }}</span></td>
                                        <td>{{ $assignment->deadline_at?->locale('id')->translatedFormat('d M Y H:i') ?? 'Belum ditentukan' }}</td>
                                        <td>{{ $assignment->completed_at?->locale('id')->translatedFormat('d M Y H:i') ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td class="reports-table__empty" colspan="4">Tidak ada penugasan pada periode ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <x-reports.pagination
                        :paginator="$employeeDetailAssignments"
                        :filters="$filters"
                        :page-size-options="$pageSizeOptions"
                        page-key="employee_assignment_page"
                        per-page-key="employee_assignment_per_page"
                        record-label="penugasan"
                    />
                </div>
            </dialog>
        @endif

        @if ($activeSection === 'details')
        <section class="card reports-panel" aria-labelledby="reports-detail-title">
            <div class="reports-panel__heading">
                <div>
                    <span class="material-symbols-outlined" aria-hidden="true">table_view</span>
                    <div><h2 id="reports-detail-title">Laporan Tugas Terperinci</h2><p>Detail setiap penugasan dengan batas akses sesuai peran.</p></div>
                </div>
            </div>
            @if (isset($filters['task_id']))
                <div class="reports-selected-task">
                    <span>Menampilkan seluruh penugasan untuk tugas terpilih yang dapat Anda akses.</span>
                    <a href="{{ route('reports.index', collect($filters)->except(['task_id', 'assignment_page'])->all()) }}">Hapus pilihan tugas</a>
                </div>
            @endif
            <form class="reports-subfilters reports-subfilters--detail" method="GET" action="{{ route('reports.index') }}" aria-label="Filter laporan tugas terperinci">
                @foreach ($filters as $key => $value)
                    @if (! in_array($key, ['task_q', 'task_employee', 'task_status', 'task_priority', 'task_overdue', 'task_id', 'employee_page', 'assignment_page'], true))
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endif
                @endforeach
                <input class="field-control" type="search" name="task_q" value="{{ $filters['task_q'] ?? '' }}" placeholder="Cari judul tugas…" aria-label="Cari judul tugas">
                <input class="field-control" type="search" name="task_employee" value="{{ $filters['task_employee'] ?? '' }}" placeholder="Cari karyawan…" aria-label="Cari karyawan">
                <select class="field-control" name="task_status" aria-label="Filter status">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->slug }}" @selected(($filters['task_status'] ?? '') === $status->slug)>{{ $status->name }}</option>
                    @endforeach
                </select>
                <select class="field-control" name="task_priority" aria-label="Filter prioritas">
                    <option value="">Semua prioritas</option>
                    <option value="high" @selected(($filters['task_priority'] ?? '') === 'high')>Tinggi</option>
                    <option value="medium" @selected(($filters['task_priority'] ?? '') === 'medium')>Sedang</option>
                    <option value="low" @selected(($filters['task_priority'] ?? '') === 'low')>Rendah</option>
                </select>
                <select class="field-control" name="task_overdue" aria-label="Filter penugasan terlambat">
                    <option value="">Semua tenggat</option>
                    <option value="yes" @selected(($filters['task_overdue'] ?? '') === 'yes')>Terlambat saat ini</option>
                    <option value="no" @selected(($filters['task_overdue'] ?? '') === 'no')>Tidak terlambat saat ini</option>
                </select>
                <button class="button button--subtle" type="submit" data-loading-text="Memuat laporan…">Cari</button>
            </form>
            <div class="reports-table-wrap">
                <table class="reports-table reports-table--detail">
                    <thead>
                        <tr><th>Tugas</th><th>Dibuat oleh / tanggal</th><th>Prioritas</th><th>Penanggung jawab</th><th>Cabang</th><th>Divisi</th><th>Status</th><th>Tenggat waktu</th><th>Tanggal selesai</th><th>Ketepatan</th><th>Siklus</th><th>Detail</th><th>Aksi</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($assignments as $assignment)
                            @php
                                $statusProgress = $assignment->status?->progress;
                                $isCompletedAssignment = $statusProgress === 'completed';
                                $isOnTime = $assignment->completed_at && $assignment->completion_deadline_at
                                    ? $assignment->completed_at->lessThanOrEqualTo($assignment->completion_deadline_at)
                                    : null;
                            @endphp
                            <tr data-report-assignment-record
                                data-assignment-title="{{ $assignment->task?->title ?? 'Tugas tidak tersedia' }}"
                                data-assignment-creator="{{ $assignment->task?->creator?->name ?? 'Pengguna dihapus' }}"
                                data-assignment-created="{{ $assignment->task?->created_at?->locale('id')->translatedFormat('d M Y') ?? 'Tanggal tidak tersedia' }}"
                                data-assignment-priority="{{ ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi'][$assignment->task?->priority ?? ''] ?? ($assignment->task?->priority ?? '—') }}"
                                data-assignment-assignee="{{ $assignment->user?->name ?? 'Pengguna dihapus' }}"
                                data-assignment-branch="{{ $assignment->branch?->name ?? 'Cabang tidak tersedia' }}"
                                data-assignment-division="{{ $assignment->division?->name ?? 'Divisi tidak tersedia' }}"
                                data-assignment-status="{{ $assignment->status?->name ?? 'Status tidak tersedia' }}"
                                data-assignment-deadline="{{ $assignment->deadline_at?->locale('id')->translatedFormat('d M Y H:i') ?? 'Belum ditentukan' }}"
                                data-assignment-completed="{{ $assignment->completed_at?->locale('id')->translatedFormat('d M Y H:i') ?? ($isCompletedAssignment ? 'Belum tersedia' : '—') }}"
                                data-assignment-timeliness="{{ $isOnTime === null ? 'Belum tersedia' : ($isOnTime ? 'Tepat waktu' : 'Terlambat') }}"
                                data-assignment-lifecycle="{{ $assignment->lifecycle_status === 'reassigned' ? 'Dialihkan'.($assignment->reassignments->last()?->newAssignee ? ' kepada '.$assignment->reassignments->last()->newAssignee->name : '') : ($assignment->lifecycle_status === 'cancelled' ? 'Dibatalkan'.($assignment->cancellations->last()?->reason ? ': '.$assignment->cancellations->last()->reason : '') : 'Aktif') }}">
                                <th scope="row">
                                    <a class="reports-task-link" href="{{ route('reports.index', array_merge($filters, ['task_id' => $assignment->task_id, 'assignment_page' => 1])) }}">{{ $assignment->task?->title ?? 'Tugas tidak tersedia' }}</a>
                                    <small>#{{ $assignment->task_id }}</small>
                                </th>
                                <td>{{ $assignment->task?->creator?->name ?? 'Pengguna dihapus' }}<small>{{ $assignment->task?->created_at?->locale('id')->translatedFormat('d M Y') ?? 'Tanggal tidak tersedia' }}</small></td>
                                <td>{{ ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi'][$assignment->task?->priority ?? ''] ?? ($assignment->task?->priority ?? '—') }}</td>
                                <td>{{ $assignment->user?->name ?? 'Pengguna dihapus' }}</td>
                                <td>{{ $assignment->branch?->name ?? 'Cabang tidak tersedia' }}</td>
                                <td>{{ $assignment->division?->name ?? 'Divisi tidak tersedia' }}</td>
                                <td><span class="reports-status-badge" style="--report-status-color: {{ $assignment->status?->color ?? '#64748b' }}">{{ $assignment->status?->name ?? 'Status tidak tersedia' }}</span></td>
                                <td>{{ $assignment->deadline_at?->locale('id')->translatedFormat('d M Y H:i') ?? 'Belum ditentukan' }}</td>
                                <td>{{ $assignment->completed_at?->locale('id')->translatedFormat('d M Y H:i') ?? ($isCompletedAssignment ? 'Belum tersedia' : '—') }}</td>
                                <td>
                                    @if ($isOnTime === null)
                                        Belum tersedia
                                    @else
                                        <span class="{{ $isOnTime ? 'reports-result reports-result--on-time' : 'reports-result reports-result--late' }}">{{ $isOnTime ? 'Tepat waktu' : 'Terlambat' }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($assignment->lifecycle_status === 'reassigned')
                                        <span class="reports-lifecycle reports-lifecycle--reassigned">Dialihkan</span>
                                        @if ($assignment->reassignments->last()?->newAssignee)<small>Kepada {{ $assignment->reassignments->last()->newAssignee->name }}</small>@endif
                                    @elseif ($assignment->lifecycle_status === 'cancelled')
                                        <span class="reports-lifecycle reports-lifecycle--cancelled">Dibatalkan</span>
                                        @if ($assignment->cancellations->last()?->reason)<small>{{ $assignment->cancellations->last()->reason }}</small>@endif
                                    @else
                                        <span class="reports-lifecycle reports-lifecycle--active">Aktif</span>
                                    @endif
                                </td>
                                <td><button class="button button--outline-neutral reports-table__action" type="button" data-report-assignment-open>Lihat detail</button></td>
                                <td>
                                    @if (auth()->user()->isSuperAdmin() && $assignment->task)
                                        <a class="button button--outline-neutral" href="{{ route('tasks.index', ['task' => $assignment->task_id]) }}">Kelola</a>
                                    @elseif (auth()->user()->isBranchAdmin() && $assignment->lifecycle_status === 'active' && ! $isCompletedAssignment)
                                        <details class="reports-actions">
                                            <summary class="button button--outline-neutral">Kelola</summary>
                                            <div class="reports-actions__menu">
                                                <form method="POST" action="{{ route('reports.assignments.deadline', $assignment) }}">
                                                    @csrf
                                                    @method('PUT')
                                                    <label>Tenggat waktu penugasan
                                                        <input class="field-control" type="datetime-local" name="deadline_at" min="{{ now()->addMinute()->format('Y-m-d\TH:i') }}" value="{{ $assignment->deadline_at?->format('Y-m-d\TH:i') }}" required>
                                                    </label>
                                                    <button class="button button--subtle" type="submit">Perbarui tenggat waktu</button>
                                                </form>
                                                @php
                                                    $availableReplacementTargets = $reassignmentTargets->reject(
                                                        fn (\App\Models\User $target): bool => (int) $target->id === (int) $assignment->user_id,
                                                    );
                                                @endphp
                                                @if ($availableReplacementTargets->isNotEmpty())
                                                    <form method="POST" action="{{ route('reports.assignments.reassign', $assignment) }}">
                                                        @csrf
                                                        <label>Alihkan kepada
                                                            <select class="field-control" name="replacement_user_id" required>
                                                                <option value="">Pilih karyawan</option>
                                                                @foreach ($availableReplacementTargets as $target)
                                                                    <option value="{{ $target->id }}">{{ $target->name }} — {{ $target->branch?->name }} / {{ $target->division?->name }}</option>
                                                                @endforeach
                                                            </select>
                                                        </label>
                                                        <button class="button button--subtle" type="submit">Alihkan penugasan</button>
                                                    </form>
                                                @endif
                                                <form method="POST" action="{{ route('reports.assignments.cancel', $assignment) }}" data-confirm-message="Batalkan penugasan ini? Tindakan ini tidak dapat dibatalkan.">
                                                    @csrf
                                                    <label>Alasan pembatalan
                                                        <textarea class="field-control" name="reason" rows="2" maxlength="2000" required></textarea>
                                                    </label>
                                                    <button class="button button--danger" type="submit">Batalkan penugasan</button>
                                                </form>
                                            </div>
                                        </details>
                                    @else
                                        <span class="reports-actions__unavailable">Tidak dapat diubah</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td class="reports-table__empty" colspan="13">Tidak ada penugasan yang cocok dengan filter.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-reports.pagination
                :paginator="$assignments"
                :filters="$filters"
                :page-size-options="$pageSizeOptions"
                page-key="assignment_page"
                per-page-key="assignment_per_page"
                record-label="penugasan"
            />
            <p class="reports-panel__note">Saat tugas dipilih, seluruh penugasannya yang berada dalam cakupan akses akan ditampilkan, termasuk riwayat yang dialihkan atau dibatalkan.</p>
        </section>
        <dialog class="reports-detail-dialog" id="assignment-report-detail-dialog" aria-labelledby="assignment-report-detail-title">
            <div class="reports-detail-dialog__header">
                <div>
                    <span class="material-symbols-outlined" aria-hidden="true">assignment</span>
                    <div><h2 id="assignment-report-detail-title" data-assignment-detail-field="title"></h2><p data-assignment-detail-field="status"></p></div>
                </div>
                <button class="reports-detail-dialog__close" type="button" data-close-dialog aria-label="Tutup detail penugasan">
                    <span class="material-symbols-outlined" aria-hidden="true">close</span>
                </button>
            </div>
            <div class="reports-detail-dialog__body">
                <dl class="reports-schedule-detail-grid">
                    <div><dt>Dibuat oleh</dt><dd data-assignment-detail-field="creator"></dd></div>
                    <div><dt>Tanggal dibuat</dt><dd data-assignment-detail-field="created"></dd></div>
                    <div><dt>Prioritas</dt><dd data-assignment-detail-field="priority"></dd></div>
                    <div><dt>Penanggung jawab</dt><dd data-assignment-detail-field="assignee"></dd></div>
                    <div><dt>Cabang</dt><dd data-assignment-detail-field="branch"></dd></div>
                    <div><dt>Divisi</dt><dd data-assignment-detail-field="division"></dd></div>
                    <div><dt>Tenggat waktu</dt><dd data-assignment-detail-field="deadline"></dd></div>
                    <div><dt>Tanggal selesai</dt><dd data-assignment-detail-field="completed"></dd></div>
                    <div><dt>Ketepatan</dt><dd data-assignment-detail-field="timeliness"></dd></div>
                    <div class="reports-schedule-detail-grid__description"><dt>Siklus dan histori</dt><dd data-assignment-detail-field="lifecycle"></dd></div>
                </dl>
            </div>
        </dialog>
        @endif
        @else
        @if ($activeSection === 'summary')
        <section class="reports-section" aria-labelledby="schedule-summary-title">
            <div class="reports-section__heading">
                <div>
                    <h2 id="schedule-summary-title">Ringkasan Jadwal</h2>
                    <p>Jadwal manual dan Google Calendar yang beririsan dengan periode terpilih.</p>
                </div>
            </div>
            <div class="reports-kpi-grid reports-kpi-grid--schedule">
                @foreach ([
                    ['Total Jadwal', $summary['total'], 'calendar_month', 'orange', 'Kegiatan unik yang terlihat dalam periode.'],
                    ['Terlaksana', $summary['completed'], 'event_available', 'teal', 'Jadwal yang sudah selesai menurut status sistem.'],
                    ['Terjadwal', $summary['scheduled'], 'event_upcoming', 'blue', 'Jadwal yang belum berakhir.'],
                    ['Dibatalkan', $summary['cancelled'], 'event_busy', 'red', 'Jadwal yang dibatalkan.'],
                ] as [$label, $value, $icon, $tone, $detail])
                    <article class="reports-kpi-card reports-kpi-card--{{ $tone }}" title="{{ $detail }}">
                        <div class="reports-kpi-card__top">
                            <span>{{ $label }}</span>
                            <span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>
                        </div>
                        <strong class="reports-kpi-card__value">{{ number_format($value) }}</strong>
                    </article>
                @endforeach
            </div>
        </section>

        <div class="reports-schedule-summary-grid">
        <section class="card reports-panel reports-panel--trend" aria-labelledby="schedule-trend-title">
            <div class="reports-panel__heading">
                <div>
                    <span class="material-symbols-outlined" aria-hidden="true">show_chart</span>
                    <div><h2 id="schedule-trend-title">Tren Jadwal</h2><p>Jumlah kegiatan berdasarkan tanggal mulai atau tanggal pertama dalam periode.</p></div>
                </div>
                <span class="reports-panel__aside">{{ ['daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan'][$trend['granularity']] }}</span>
            </div>
            @if ($trend['points'] === [])
                <p class="reports-empty-state">Belum ada data jadwal pada periode ini.</p>
            @else
                @php
                    $scheduleTrendMax = max(1, ...array_column($trend['points'], 'total'));
                @endphp
                <div class="reports-schedule-trend" role="img" aria-label="Grafik tren jumlah jadwal">
                    @foreach ($trend['points'] as $point)
                        <div class="reports-schedule-trend__item" title="{{ $point['label'] }}: {{ $point['total'] }} jadwal">
                            <span class="reports-schedule-trend__value">{{ $point['total'] }}</span>
                            <span class="reports-schedule-trend__bar" style="--schedule-trend-height: {{ max(4, (int) round($point['total'] / $scheduleTrendMax * 100)) }}%"></span>
                            <span class="reports-schedule-trend__label">{{ $point['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <div class="reports-schedule-breakdowns">
            <section class="card reports-panel" aria-labelledby="schedule-type-title">
                <div class="reports-panel__heading">
                    <div><span class="material-symbols-outlined" aria-hidden="true">category</span><div><h2 id="schedule-type-title">Jenis Jadwal</h2><p>Seluruh jenis kegiatan yang didukung sistem.</p></div></div>
                </div>
                <div class="reports-schedule-breakdown-list">
                    @foreach ($typeBreakdown as $type)
                        @php
                            $typeTone = [
                                'meeting' => 'meeting',
                                'briefing' => 'briefing',
                                'training' => 'training',
                                'agenda' => 'agenda',
                                'personal' => 'personal',
                            ][$type['key']] ?? 'agenda';
                        @endphp
                        <div class="reports-schedule-type-row reports-schedule-type-row--{{ $typeTone }}"><span>{{ $type['label'] }}</span><strong>{{ number_format($type['count']) }}</strong></div>
                    @endforeach
                </div>
            </section>
            <section class="card reports-panel" aria-labelledby="schedule-source-title">
                <div class="reports-panel__heading">
                    <div><span class="material-symbols-outlined" aria-hidden="true">sync</span><div><h2 id="schedule-source-title">Sumber Jadwal</h2><p>Asal data pada jadwal yang terlihat.</p></div></div>
                </div>
                <div class="reports-schedule-breakdown-list">
                    <div><span>Manual</span><strong>{{ number_format($summary['manual']) }}</strong></div>
                    <div><span>Google Calendar</span><strong>{{ number_format($summary['google']) }}</strong></div>
                </div>
            </section>
        </div>
        </div>
        @endif

        @if ($activeSection === 'branches')
        <div class="reports-schedule-branch-report">
            <section class="card reports-panel" aria-labelledby="schedule-branch-title">
                <div class="reports-panel__heading">
                    <div><span class="material-symbols-outlined" aria-hidden="true">domain</span><div><h2 id="schedule-branch-title">Jadwal per Cabang</h2><p>Setiap jadwal dihitung sekali per cabang yang dituju.</p></div></div>
                </div>
                @php
                    $maxScheduleBranchTotal = max(1, (int) collect($branchPerformance)->max('total'));
                @endphp
                <div class="reports-schedule-breakdown-list">
                    @forelse ($branchPerformance as $branch)
                        <div class="reports-schedule-branch-row">
                            <div>
                                <span class="material-symbols-outlined" aria-hidden="true">domain</span>
                                <strong>{{ $branch['name'] }}</strong>
                                <span>{{ number_format($branch['total']) }} jadwal</span>
                            </div>
                            <span class="reports-schedule-branch-row__track"><i style="width: {{ min(100, max(0, $branch['total'] / $maxScheduleBranchTotal * 100)) }}%"></i></span>
                        </div>
                    @empty
                        <p class="reports-empty-state">Tidak ada jadwal bercabang untuk periode ini.</p>
                    @endforelse
                </div>
                <p class="reports-panel__note">Batang menunjukkan perbandingan jumlah jadwal antarcabang.</p>
            </section>
            <section class="card reports-panel" aria-labelledby="schedule-division-title">
                <div class="reports-panel__heading">
                    <div><span class="material-symbols-outlined" aria-hidden="true">groups</span><div><h2 id="schedule-division-title">Aktivitas per Divisi</h2><p>Dikelompokkan dari penyelenggara dan peserta yang terlihat.</p></div></div>
                </div>
                <div class="reports-table-wrap">
                    <table class="reports-table reports-table--compact">
                        <thead>
                            <tr><th scope="col">Divisi</th><th scope="col">Cabang</th><th scope="col">Jadwal</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($divisionPerformance as $division)
                                <tr>
                                    <th scope="row">{{ $division['name'] }}</th>
                                    <td>{{ $division['branch'] }}</td>
                                    <td>{{ number_format($division['total']) }}</td>
                                </tr>
                            @empty
                                <tr><td class="reports-table__empty" colspan="3">Belum ada data divisi untuk periode ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="reports-panel__note">Satu jadwal bersama dapat melibatkan beberapa cabang. Total per cabang dapat berbeda dari jumlah jadwal unik organisasi.</p>
            </section>
        </div>
        @endif

        @if ($activeSection === 'details')
        <section class="card reports-panel" aria-labelledby="schedule-details-title">
            <div class="reports-panel__heading">
                <div>
                    <span class="material-symbols-outlined" aria-hidden="true">event_note</span>
                    <div><h2 id="schedule-details-title">Rincian Jadwal</h2><p>Setiap kegiatan tampil satu kali dan tanggalnya mengikuti rentang aktual.</p></div>
                </div>
            </div>
            <p class="reports-panel__note">Jadwal pribadi disembunyikan secara default. Aktifkan filter “Sertakan jadwal pribadi” untuk memasukkannya sesuai hak akses Anda.</p>
            <div class="reports-table-wrap reports-schedule-desktop">
                <table class="reports-table reports-table--schedule">
                    <thead>
                        <tr>
                            <th scope="col">Kegiatan</th>
                            <th scope="col">Jenis</th>
                            <th scope="col">Tanggal &amp; waktu</th>
                            <th scope="col">Cabang</th>
                            <th scope="col">Penyelenggara</th>
                            <th scope="col">Peserta</th>
                            <th scope="col">Sumber</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($events as $event)
                            <tr data-schedule-report-record
                                data-event-title="{{ $event['title'] }}"
                                data-event-type="{{ $event['type_label'] }}"
                                data-event-date="{{ $event['date_label'] }}"
                                data-event-time="{{ $event['time_label'] }}"
                                data-event-branch="{{ $event['branch_label'] !== '' ? $event['branch_label'] : '—' }}"
                                data-event-creator="{{ $event['creator'] }}"
                                data-event-owner="{{ $event['owner'] }}"
                                data-event-participants="{{ implode(', ', $event['participant_names']) }}"
                                data-event-participants-count="{{ $event['participants_count'] }}"
                                data-event-source="{{ $event['source_label'] }}"
                                data-event-status="{{ $event['status_label'] }}"
                                data-event-description="{{ $event['description'] ?? '' }}"
                                data-event-meeting-url="{{ $event['meeting_url'] ?? '' }}">
                                <th scope="row">
                                    <span class="reports-schedule-detail-trigger">{{ $event['title'] }}</span>
                                </th>
                                <td><span class="reports-schedule-category reports-schedule-category--{{ $event['event_type'] }}">{{ $event['type_label'] }}</span></td>
                                <td>{{ $event['date_label'] }}<small>{{ $event['time_label'] }}</small></td>
                                <td>{{ $event['branch_label'] !== '' ? $event['branch_label'] : '—' }}</td>
                                <td>{{ $event['creator'] }}</td>
                                <td>
                                    {{ number_format($event['participants_count']) }} peserta
                                    @if ($event['participant_names'] !== [])
                                        <small>{{ implode(', ', $event['participant_names']) }}</small>
                                    @endif
                                </td>
                                <td>{{ $event['source_label'] }}</td>
                                <td><span class="reports-schedule-status reports-schedule-status--{{ $event['status'] }}">{{ $event['status_label'] }}</span></td>
                                <td><button class="button button--outline-neutral reports-table__action" type="button" data-schedule-report-open>Lihat detail</button></td>
                            </tr>
                        @empty
                            <tr><td class="reports-table__empty" colspan="9">Tidak ada jadwal yang sesuai dengan periode dan filter ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="reports-schedule-mobile-list">
                @forelse ($events as $event)
                    <article class="reports-schedule-mobile-card reports-schedule-mobile-card--{{ $event['event_type'] }}"
                        data-schedule-report-record
                        data-event-title="{{ $event['title'] }}"
                        data-event-type="{{ $event['type_label'] }}"
                        data-event-date="{{ $event['date_label'] }}"
                        data-event-time="{{ $event['time_label'] }}"
                        data-event-branch="{{ $event['branch_label'] !== '' ? $event['branch_label'] : '—' }}"
                        data-event-creator="{{ $event['creator'] }}"
                        data-event-owner="{{ $event['owner'] }}"
                        data-event-participants="{{ implode(', ', $event['participant_names']) }}"
                        data-event-participants-count="{{ $event['participants_count'] }}"
                        data-event-source="{{ $event['source_label'] }}"
                        data-event-status="{{ $event['status_label'] }}"
                        data-event-description="{{ $event['description'] ?? '' }}"
                        data-event-meeting-url="{{ $event['meeting_url'] ?? '' }}">
                        <div class="reports-schedule-mobile-card__heading">
                            <span class="reports-schedule-category reports-schedule-category--{{ $event['event_type'] }}">{{ $event['type_label'] }}</span>
                            <span class="reports-schedule-status reports-schedule-status--{{ $event['status'] }}">{{ $event['status_label'] }}</span>
                        </div>
                        <strong class="reports-schedule-mobile-card__title">{{ $event['title'] }}</strong>
                        <p class="reports-schedule-mobile-card__datetime">{{ $event['date_label'] }} · {{ $event['time_label'] }}</p>
                        <div class="reports-schedule-mobile-card__meta">
                            <span>{{ $event['branch_label'] !== '' ? $event['branch_label'] : '—' }}</span>
                            <span>{{ $event['creator'] }}</span>
                            <span>{{ number_format($event['participants_count']) }} peserta</span>
                            <span>{{ $event['source_label'] }}</span>
                        </div>
                        <button class="reports-schedule-mobile-card__action" type="button" data-schedule-report-open>Lihat detail</button>
                    </article>
                @empty
                    <p class="reports-empty-state">Tidak ada jadwal yang sesuai dengan periode dan filter ini.</p>
                @endforelse
            </div>
            <x-reports.pagination
                :paginator="$events"
                :filters="$filters"
                :page-size-options="[12, 24]"
                page-key="schedule_page"
                per-page-key="schedule_per_page"
                record-label="jadwal"
            />
        </section>
        <dialog class="reports-detail-dialog" id="schedule-report-detail-dialog" aria-labelledby="schedule-report-detail-title">
            <div class="reports-detail-dialog__header">
                <div>
                    <span class="material-symbols-outlined" aria-hidden="true">event_note</span>
                    <div><h2 id="schedule-report-detail-title" data-event-detail-field="title"></h2><p data-event-detail-field="type"></p></div>
                </div>
                <button class="reports-detail-dialog__close" type="button" data-close-dialog aria-label="Tutup detail jadwal">
                    <span class="material-symbols-outlined" aria-hidden="true">close</span>
                </button>
            </div>
            <div class="reports-detail-dialog__body">
                <dl class="reports-schedule-detail-grid">
                    <div><dt>Tanggal</dt><dd data-event-detail-field="date"></dd></div>
                    <div><dt>Waktu</dt><dd data-event-detail-field="time"></dd></div>
                    <div><dt>Cabang</dt><dd data-event-detail-field="branch"></dd></div>
                    <div><dt>Penyelenggara</dt><dd data-event-detail-field="creator"></dd></div>
                    <div><dt>Pemilik</dt><dd data-event-detail-field="owner"></dd></div>
                    <div><dt>Peserta</dt><dd data-event-detail-field="participants"></dd></div>
                    <div><dt>Sumber</dt><dd data-event-detail-field="source"></dd></div>
                    <div><dt>Status</dt><dd data-event-detail-field="status"></dd></div>
                    <div class="reports-schedule-detail-grid__description"><dt>Deskripsi</dt><dd data-event-detail-field="description"></dd></div>
                </dl>
                <a class="button button--primary reports-schedule-detail-join" data-event-detail-meeting href="#" target="_blank" rel="noopener noreferrer" hidden>
                    <span class="material-symbols-outlined" aria-hidden="true">videocam</span>Gabung Rapat
                </a>
            </div>
        </dialog>
        @endif
        @endif
    </div>
@endsection
