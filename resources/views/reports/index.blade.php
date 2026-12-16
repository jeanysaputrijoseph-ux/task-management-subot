@extends('layouts.dashboard')

@section('title', 'Laporan & Analitik')

@section('content')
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
                <div class="welcome-card__title-row">
                    <h1 id="reports-title"><span class="material-symbols-outlined" aria-hidden="true">monitoring</span>Laporan &amp; Analitik</h1>
                    <span class="welcome-card__divider" aria-hidden="true"></span>
                    <p class="welcome-card__meta">
                        <span class="material-symbols-outlined" aria-hidden="true">calendar_today</span>
                        {{ $period['start']->locale('id')->translatedFormat('d M Y') }} – {{ $period['end']->locale('id')->translatedFormat('d M Y') }}
                    </p>
                </div>
                <p class="reports-header__description">Analisis dihitung per penugasan, bukan hanya per tugas.</p>
            </div>
            <a class="button button--orange reports-export" href="{{ route('reports.export', $filters) }}">
                <span class="material-symbols-outlined" aria-hidden="true">download</span>
                Ekspor PDF
            </a>
        </section>

        @if ($historyAvailable && ! $stateAtPeriodEndAvailable)
            <div class="reports-notice" role="status">
                <span class="material-symbols-outlined" aria-hidden="true">info</span>
                <p>Status pada akhir periode belum dapat dipastikan dari histori yang tersedia.</p>
            </div>
        @endif

        <form class="filter-panel card reports-filters" method="GET" action="{{ route('reports.index') }}" aria-label="Filter laporan">
            <div class="filter-panel__period">
                <label class="field-label" for="reports-period">Periode</label>
                <select class="field-control" id="reports-period" name="period">
                    @foreach ([
                        'today' => 'Hari Ini',
                        'this_week' => 'Minggu Ini',
                        'this_month' => 'Bulan Ini',
                        'last_month' => 'Bulan Lalu',
                        'this_quarter' => 'Kuartal Ini',
                        'last_quarter' => 'Kuartal Lalu',
                        'this_year' => 'Tahun Ini',
                        'last_year' => 'Tahun Lalu',
                        'custom' => 'Rentang Khusus',
                    ] as $periodKey => $periodLabel)
                        <option value="{{ $periodKey }}" @selected(($filters['period'] ?? 'this_month') === $periodKey)>{{ $periodLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="custom-range reports-date-range" @if (($filters['period'] ?? '') !== 'custom') hidden @endif>
                <label class="sr-only" for="reports-start">Tanggal mulai</label>
                <input id="reports-start" name="start" type="date" value="{{ $filters['start'] ?? '' }}" @required(($filters['period'] ?? '') === 'custom')>
                <label class="sr-only" for="reports-end">Tanggal akhir</label>
                <input id="reports-end" name="end" type="date" value="{{ $filters['end'] ?? '' }}" @required(($filters['period'] ?? '') === 'custom')>
            </div>
            @if (auth()->user()->isSuperAdmin())
                <div class="filter-panel__select">
                    <label class="field-label" for="reports-branch">Cabang</label>
                    <select class="field-control" id="reports-branch" name="branch">
                        <option value="">Semua Cabang</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((string) ($filters['branch'] ?? '') === (string) $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="filter-panel__select">
                <label class="field-label" for="reports-division">Divisi</label>
                <select class="field-control" id="reports-division" name="division">
                    <option value="">Semua Divisi</option>
                    @foreach ($divisions as $division)
                        <option value="{{ $division->id }}" @selected((string) ($filters['division'] ?? '') === (string) $division->id)>{{ $division->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-panel__select">
                <label class="field-label" for="reports-trend">Tren</label>
                <select class="field-control" id="reports-trend" name="trend">
                    <option value="daily" @selected(($filters['trend'] ?? 'weekly') === 'daily')>Harian</option>
                    <option value="weekly" @selected(($filters['trend'] ?? 'weekly') === 'weekly')>Mingguan</option>
                    <option value="monthly" @selected(($filters['trend'] ?? 'weekly') === 'monthly')>Bulanan</option>
                </select>
            </div>
            @foreach ($filters as $key => $value)
                @if (! in_array($key, ['period', 'start', 'end', 'branch', 'division', 'trend', 'branch_page', 'employee_page', 'assignment_page'], true))
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach
            <div class="reports-filter-actions">
                <a class="reset-button" href="{{ route('reports.index') }}"><span class="material-symbols-outlined" aria-hidden="true">restart_alt</span>Atur Ulang Filter</a>
                <button class="button button--orange" type="submit" data-loading-text="Memuat laporan…">Terapkan</button>
            </div>
        </form>

        <section class="reports-section" aria-labelledby="reports-overview-title">
            <div class="reports-section__heading">
                <div>
                    <h2 id="reports-overview-title">Ringkasan</h2>
                    <p>Ringkasan aktivitas penugasan dan penyelesaian.</p>
                </div>
            </div>
            <div class="reports-kpi-grid">
                @foreach ([
                    ['Total Penugasan', $summary['total_assignments'], 'assignment', 'Jumlah penugasan yang dibuat pada periode terpilih.', ''],
                    ['Penugasan Selesai', $summary['completed_assignments'], 'task_alt', 'Penugasan yang benar-benar selesai dalam periode berdasarkan tanggal penyelesaian.', ''],
                    ['Sedang Dikerjakan', $summary['in_progress_assignments'], 'autorenew', 'Status kelompok penugasan aktif pada akhir periode.', 'reports-kpi-card--blue'],
                    ['Belum Dimulai', $summary['not_started_assignments'], 'pending_actions', 'Status kelompok penugasan aktif pada akhir periode.', ''],
                    ['Terlambat Saat Ini', $summary['current_overdue'], 'warning', 'Penugasan aktif yang saat ini melewati tenggat waktu dan belum selesai.', 'reports-kpi-card--orange'],
                    ['Dibatalkan', $summary['cancelled_assignments'], 'block', 'Penugasan yang dibatalkan pada periode terpilih.', ''],
                    ['Tingkat Penyelesaian', $summary['completion_rate'], 'donut_small', 'Penugasan selesai dari kelompok yang tidak dibatalkan atau dialihkan pada akhir periode.', ''],
                    ['Tingkat Penyelesaian Tepat Waktu', $summary['on_time_completion_rate'], 'schedule', 'Penugasan yang selesai tepat waktu dibandingkan seluruh penugasan yang selesai pada periode.', ''],
                ] as [$label, $value, $icon, $detail, $tone])
                    <article class="reports-kpi-card {{ $tone }}">
                        <div class="reports-kpi-card__top">
                            <span>{{ $label }}</span>
                            <span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span>
                        </div>
                        <strong class="reports-kpi-card__value">
                            @if ($value === null)
                                0
                            @elseif (in_array($label, ['Tingkat Penyelesaian', 'Tingkat Penyelesaian Tepat Waktu'], true))
                                {{ number_format((float) $value, 1) }}%
                            @else
                                {{ number_format((int) $value) }}
                            @endif
                        </strong>
                        <p>{{ $detail }}</p>
                    </article>
                @endforeach
            </div>
            <div class="reports-comparison-grid" aria-label="Perbandingan dengan periode sebelumnya">
                @foreach ([
                    ['Penugasan dibuat', $comparison['assignments_created'], false],
                    ['Penugasan selesai', $comparison['completed'], false],
                    ['Tingkat penyelesaian', $comparison['completion_rate'], true],
                ] as [$label, $metric, $isRate])
                    <article class="reports-comparison-card">
                        <span>{{ $label }}</span>
                        <strong>
                            @if ($metric['current'] === null)
                                Belum tersedia
                            @elseif ($isRate)
                                {{ number_format((float) $metric['current'], 1) }}%
                            @else
                                {{ number_format((int) $metric['current']) }}
                            @endif
                        </strong>
                        <small>
                            @if ($metric['previous'] === null)
                                Periode sebelumnya: belum tersedia
                            @else
                                Sebelumnya {{ $isRate ? number_format((float) $metric['previous'], 1).'%' : number_format((int) $metric['previous']) }}
                                @if ($isRate && $metric['percentage_points'] !== null)
                                    · {{ $metric['percentage_points'] > 0 ? '+' : '' }}{{ number_format((float) $metric['percentage_points'], 1) }} poin persentase
                                    @if ($metric['percentage_change'] !== null)
                                        ({{ $metric['percentage_change'] > 0 ? '+' : '' }}{{ number_format((float) $metric['percentage_change'], 1) }}% relatif)
                                    @endif
                                @elseif (! $isRate && $metric['absolute_change'] !== null)
                                    · {{ $metric['absolute_change'] > 0 ? '+' : '' }}{{ number_format((int) $metric['absolute_change']) }}
                                    @if ($metric['percentage_change'] !== null)
                                        ({{ $metric['percentage_change'] > 0 ? '+' : '' }}{{ number_format((float) $metric['percentage_change'], 1) }}%)
                                    @endif
                                @endif
                            @endif
                        </small>
                    </article>
                @endforeach
            </div>
        </section>

        <section class="card reports-panel" aria-labelledby="reports-trend-title">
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
                    fn (array $point): int => max($point['created'], $point['completed'] ?? 0, $point['became_overdue'] ?? 0),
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
            @if ($trend['points'] === [])
                <p class="reports-empty-state">Belum ada data penugasan pada periode ini.</p>
            @else
                <div class="reports-trend">
                    <svg class="reports-trend__chart" style="min-width: {{ $trendChart['width'] }}px" viewBox="0 0 {{ $trendChart['width'] }} 270" role="img" aria-label="Grafik penugasan dibuat, selesai, dan mulai terlambat">
                        <defs>
                            <linearGradient id="reports-trend-created-fill" x1="0" x2="0" y1="0" y2="1">
                                <stop offset="0%" stop-color="#e5952a" stop-opacity=".28" />
                                <stop offset="100%" stop-color="#e5952a" stop-opacity=".02" />
                            </linearGradient>
                            <linearGradient id="reports-trend-completed-fill" x1="0" x2="0" y1="0" y2="1">
                                <stop offset="0%" stop-color="#138575" stop-opacity=".2" />
                                <stop offset="100%" stop-color="#138575" stop-opacity=".02" />
                            </linearGradient>
                            <linearGradient id="reports-trend-overdue-fill" x1="0" x2="0" y1="0" y2="1">
                                <stop offset="0%" stop-color="#d65b50" stop-opacity=".18" />
                                <stop offset="100%" stop-color="#d65b50" stop-opacity=".02" />
                            </linearGradient>
                        </defs>
                        @foreach ($trendChart['ticks'] as $index => $tick)
                            @php
                                $y = $trendChart['top'] + $index * ($trendChart['height'] / 3);
                            @endphp
                            <line class="reports-trend__gridline" x1="{{ $trendChart['left'] }}" x2="{{ $trendChart['right'] }}" y1="{{ $y }}" y2="{{ $y }}" />
                            <text class="reports-trend__axis-label" x="{{ $trendChart['left'] - 10 }}" y="{{ $y + 4 }}" text-anchor="end">{{ $tick }}</text>
                        @endforeach
                        @foreach ($trendChart['series'] as $series)
                            @if ($series['area_path'] !== '')
                                <path class="reports-trend__area reports-trend__area--{{ $series['class'] }}" d="{{ $series['area_path'] }}" />
                                <path class="reports-trend__line reports-trend__line--{{ $series['class'] }}" d="{{ $series['line_path'] }}" />
                                @foreach ($series['points'] as $point)
                                    <circle class="reports-trend__point reports-trend__point--{{ $series['class'] }}" cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="3.5">
                                        <title>{{ $point['label'] }} · {{ $series['label'] }}: {{ $point['value'] }}</title>
                                    </circle>
                                @endforeach
                            @endif
                        @endforeach
                        @foreach ($trendChart['points'] as $point)
                            <text class="reports-trend__date-label" x="{{ $point['x'] }}" y="255" text-anchor="middle">{{ $point['label'] }}</text>
                        @endforeach
                    </svg>
                </div>
            @endif
            <div class="reports-overdue-summary">
                <div><span>Menjadi terlambat pada periode</span><strong>{{ $summary['became_overdue'] === null ? ($summary['total_assignments'] === 0 ? '0' : '-') : number_format($summary['became_overdue']) }}</strong></div>
                <div><span>Terlambat pada akhir periode</span><strong>{{ $summary['overdue_at_period_end'] === null ? ($summary['total_assignments'] === 0 ? '0' : '-') : number_format($summary['overdue_at_period_end']) }}</strong></div>
                <div><span>Terlambat saat ini</span><strong>{{ number_format($summary['current_overdue']) }}</strong></div>
            </div>
        </section>

        <section class="card reports-panel" aria-labelledby="reports-distribution-title">
            <div class="reports-panel__heading">
                <div>
                    <span class="material-symbols-outlined" aria-hidden="true">donut_small</span>
                    <div><h2 id="reports-distribution-title">Distribusi Status Tugas</h2><p>Kategori alur kerja penugasan aktif pada akhir periode.</p></div>
                </div>
                <span class="reports-panel__aside">{{ number_format($distributionTotal) }} Penugasan</span>
            </div>
            @if (! $distributionAvailable)
                <p class="reports-empty-state">Distribusi status belum tersedia untuk akhir periode yang dipilih.</p>
            @elseif ($distributionTotal === 0)
                <p class="reports-empty-state">Tidak ada penugasan aktif pada periode ini.</p>
            @else
                <div class="reports-distribution">
                    <div class="reports-donut" role="img" aria-label="Distribusi {{ number_format($distributionTotal) }} penugasan" style="background: {{ $distributionStyle }}">
                        <span><strong>{{ number_format($distributionTotal) }}</strong><small>PENUGASAN</small></span>
                    </div>
                    <div class="reports-distribution__legend">
                        @foreach ($distribution as $category)
                            <div class="reports-distribution__item">
                                <i style="--report-category-color: {{ $category['color'] }}"></i>
                                <span>{{ $category['label'] }}</span>
                                <strong>{{ number_format($category['count']) }}</strong>
                                <small>{{ number_format($category['percentage'], 1) }}%</small>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
            <p class="reports-panel__note">Penugasan yang dialihkan atau dibatalkan tidak ditampilkan sebagai kategori alur kerja.</p>
        </section>

        <section class="card reports-panel" aria-labelledby="reports-branch-title">
            <div class="reports-panel__heading">
                <div>
                    <span class="material-symbols-outlined" aria-hidden="true">domain</span>
                    <div><h2 id="reports-branch-title">Performa Cabang</h2><p>Perbandingan berdasarkan setiap penugasan.</p></div>
                </div>
            </div>
            <div class="reports-table-wrap">
                <table class="reports-table">
                    <thead>
                        <tr>
                            <th scope="col">Cabang</th>
                            <th scope="col">Total</th>
                            <th scope="col">Selesai</th>
                            <th scope="col">Sedang dikerjakan</th>
                            <th scope="col">Belum dimulai</th>
                            <th scope="col">Terlambat saat ini</th>
                            <th scope="col">Tingkat penyelesaian</th>
                            <th scope="col">Tepat waktu</th>
                            <th scope="col">Dibatalkan</th>
                            @if (auth()->user()->isSuperAdmin())<th scope="col">Detail</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($branchPerformance as $branch)
                            <tr>
                                <th scope="row">{{ $branch['name'] }}</th>
                                <td>{{ number_format($branch['total']) }}</td>
                                <td>{{ $branch['completed'] === null ? 'Belum tersedia' : number_format($branch['completed']) }}</td>
                                <td>{{ $branch['in_progress'] === null ? 'Belum tersedia' : number_format($branch['in_progress']) }}</td>
                                <td>{{ $branch['not_started'] === null ? 'Belum tersedia' : number_format($branch['not_started']) }}</td>
                                <td>{{ number_format($branch['current_overdue']) }}</td>
                                <td>{{ $branch['completion_rate'] === null ? 'Belum tersedia' : number_format($branch['completion_rate'], 1).'%' }}</td>
                                <td>{{ $branch['on_time_rate'] === null ? 'Belum tersedia' : number_format($branch['on_time_rate'], 1).'%' }}</td>
                                <td>{{ $branch['cancelled'] === null ? 'Belum tersedia' : number_format($branch['cancelled']) }}</td>
                                @if (auth()->user()->isSuperAdmin())
                                    <td>
                                        <div class="task-row-actions">
                                            <a class="button button--slate" href="{{ route('reports.index', array_merge(request()->except(['branch_page', 'employee_page', 'assignment_page']), ['branch' => $branch['id']])) }}">
                                                {{ (string) ($filters['branch'] ?? '') === (string) $branch['id'] ? 'Dipilih' : 'Lihat detail' }}
                                            </a>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td class="reports-table__empty" colspan="{{ auth()->user()->isSuperAdmin() ? 10 : 9 }}">Belum ada data cabang untuk periode ini.</td></tr>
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
            @if (auth()->user()->isBranchAdmin())
                <p class="reports-panel__note">Data yang ditampilkan hanya mencakup cabang Anda.</p>
            @endif
        </section>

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
                        @foreach (['name' => 'Status', 'total' => 'Total penugasan', 'completed' => 'Selesai', 'in_progress' => 'Sedang dikerjakan', 'not_started' => 'Belum dimulai', 'overdue' => 'Terlambat pada akhir periode'] as $sortKey => $sortLabel)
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
                    <thead><tr><th>Nama karyawan</th><th>Cabang</th><th>Divisi</th><th>Total</th><th>Selesai</th><th>Sedang dikerjakan</th><th>Belum dimulai</th><th>Terlambat akhir periode</th><th>Tingkat penyelesaian</th><th>Tepat waktu</th><th>Dibatalkan</th></tr></thead>
                    <tbody>
                        @forelse ($employeePerformance as $employee)
                            <tr>
                                <th scope="row">{{ $employee['name'] }}</th><td>{{ $employee['branch'] }}</td><td>{{ $employee['division'] }}</td>
                                <td>{{ number_format($employee['total']) }}</td>
                                <td>{{ $employee['completed'] === null ? 'Belum tersedia' : number_format($employee['completed']) }}</td>
                                <td>{{ $employee['in_progress'] === null ? 'Belum tersedia' : number_format($employee['in_progress']) }}</td>
                                <td>{{ $employee['not_started'] === null ? 'Belum tersedia' : number_format($employee['not_started']) }}</td>
                                <td>{{ $employee['overdue'] === null ? 'Belum tersedia' : number_format($employee['overdue']) }}</td>
                                <td>{{ $employee['completion_rate'] === null ? 'Belum tersedia' : number_format($employee['completion_rate'], 1).'%' }}</td>
                                <td>{{ $employee['on_time_rate'] === null ? 'Belum tersedia' : number_format($employee['on_time_rate'], 1).'%' }}</td>
                                <td>{{ $employee['cancelled'] === null ? 'Belum tersedia' : number_format($employee['cancelled']) }}</td>
                            </tr>
                        @empty
                            <tr><td class="reports-table__empty" colspan="11">Tidak ada data karyawan yang cocok.</td></tr>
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
                        <tr><th>Tugas</th><th>Dibuat oleh / tanggal</th><th>Prioritas</th><th>Penanggung jawab</th><th>Cabang</th><th>Divisi</th><th>Status</th><th>Tenggat waktu</th><th>Tanggal selesai</th><th>Ketepatan</th><th>Siklus</th><th>Aksi</th></tr>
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
                            <tr>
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
                                <td>
                                    @if (auth()->user()->isSuperAdmin() && $assignment->task)
                                        <a class="button button--outline-neutral" href="{{ route('tasks.index', ['task' => $assignment->task_id]) }}">Kelola</a>
                                    @elseif ($assignment->lifecycle_status === 'active' && ! $isCompletedAssignment)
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
                            <tr><td class="reports-table__empty" colspan="12">Tidak ada penugasan yang cocok dengan filter.</td></tr>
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
    </div>
@endsection
