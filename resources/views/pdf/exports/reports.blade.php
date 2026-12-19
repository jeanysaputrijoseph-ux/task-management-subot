@extends('pdf.exports.layout')

@section('content')
    @php
        $scheduleReport = $reportTab === 'schedule';
        $metricItems = $scheduleReport
            ? [
                ['Total jadwal', $summary['total']],
                ['Terjadwal', $summary['scheduled']],
                ['Selesai', $summary['completed']],
                ['Dibatalkan', $summary['cancelled']],
                ['Jumlah peserta', $summary['participants']],
            ]
            : [
                ['Total penugasan', $summary['total_assignments']],
                ['Selesai akhir periode', $summary['completed_assignments']],
                ['Sedang dikerjakan', $summary['in_progress_assignments']],
                ['Belum dimulai', $summary['not_started_assignments']],
                ['Terlambat akhir periode', $summary['overdue_at_period_end']],
                ['Dibatalkan', $summary['cancelled_assignments']],
                ['Penyelesaian', $summary['completion_rate'] === null ? null : $summary['completion_rate'].'%'],
                ['Selesai tepat waktu', $summary['on_time_completion_rate'] === null ? null : $summary['on_time_completion_rate'].'%'],
            ];
        $reportBranches = $branchPerformance instanceof \Illuminate\Pagination\LengthAwarePaginator
            ? $branchPerformance->getCollection()
            : collect($branchPerformance);
        $reportEmployees = $employeePerformance instanceof \Illuminate\Pagination\LengthAwarePaginator
            ? $employeePerformance->getCollection()
            : collect($employeePerformance);
        $trendPoints = $trend['points'] ?? [];
        $trendMax = max(1, ...array_map(
            fn (array $point): int => max(array_map(
                fn (string $key): int => (int) ($point[$key] ?? 0),
                $scheduleReport ? ['total'] : ['created', 'completed', 'became_overdue'],
            )),
            $trendPoints,
        ));
    @endphp

    <div class="analytics-report">
        <h2 class="report-cover-title">{{ $scheduleReport ? 'Ikhtisar Jadwal' : 'Ikhtisar Penugasan' }}</h2>
        <p class="report-cover-copy">
            {{ $scheduleReport
                ? 'Ringkasan kegiatan yang terlihat sesuai periode, filter, dan kewenangan pengguna.'
                : 'Ringkasan dihitung per penugasan dalam cohort laporan; nilai historis yang tidak tersedia tidak diperkirakan.' }}
        </p>

        <table class="report-kpis">
            <tbody>
                @foreach (array_chunk($metricItems, 5) as $metricRow)
                    <tr>
                        @foreach ($metricRow as [$label, $value])
                            <td>
                                <strong>{{ $value === null ? 'Belum tersedia' : (is_numeric($value) ? number_format($value, is_float($value) ? 1 : 0, ',', '.') : $value) }}</strong>
                                <span>{{ $label }}</span>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="table-section-title">TREN {{ $scheduleReport ? 'JADWAL' : 'PENUGASAN' }}</div>
        <table class="report-trend">
            <thead>
                <tr>
                    <th>Periode</th>
                    @if ($scheduleReport)
                        <th>Jumlah jadwal</th>
                    @else
                        <th>Dibuat</th>
                        <th>Selesai</th>
                        <th>Menjadi terlambat</th>
                    @endif
                    <th>Visual</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($trendPoints as $point)
                    @php
                        $trendTotal = $scheduleReport
                            ? (int) $point['total']
                            : (int) ($point['created'] ?? 0) + (int) ($point['completed'] ?? 0) + (int) ($point['became_overdue'] ?? 0);
                    @endphp
                    <tr>
                        <td>{{ $point['label'] }}</td>
                        @if ($scheduleReport)
                            <td>{{ number_format($point['total']) }}</td>
                        @else
                            <td>{{ $point['created'] === null ? 'Belum tersedia' : number_format($point['created']) }}</td>
                            <td>{{ $point['completed'] === null ? 'Belum tersedia' : number_format($point['completed']) }}</td>
                            <td>{{ $point['became_overdue'] === null ? 'Belum tersedia' : number_format($point['became_overdue']) }}</td>
                        @endif
                        <td>
                            <div style="width: {{ $trendTotal > 0 ? max(3, (int) round($trendTotal / $trendMax * 100)) : 0 }}%; height: 7px; background: {{ $scheduleReport ? '#168f84' : '#e85d04' }};"></div>
                        </td>
                    </tr>
                @empty
                    <tr><td class="empty-row" colspan="{{ $scheduleReport ? 3 : 5 }}">Belum ada data tren untuk periode ini.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if ($scheduleReport)
            <div class="report-breakdown">
                <div class="table-section-title">JENIS JADWAL</div>
                <table class="report-table">
                    <thead><tr><th>Jenis</th><th>Jumlah</th></tr></thead>
                    <tbody>
                        @forelse ($typeBreakdown as $type)
                            <tr><td>{{ $type['label'] }}</td><td>{{ number_format($type['count']) }}</td></tr>
                        @empty
                            <tr><td colspan="2">Belum ada data jenis jadwal.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="report-breakdown">
                <div class="table-section-title">SUMBER JADWAL</div>
                <table class="report-table">
                    <tbody>
                        <tr><td>Manual</td><td>{{ number_format($summary['manual']) }}</td></tr>
                        <tr><td>Google Calendar</td><td>{{ number_format($summary['google']) }}</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="report-breakdown">
                <div class="table-section-title">JADWAL PER CABANG</div>
                <table class="report-table">
                    <thead><tr><th>Cabang</th><th>Jumlah</th></tr></thead>
                    <tbody>
                        @forelse ($reportBranches as $branch)
                            <tr><td>{{ $branch['name'] }}</td><td>{{ number_format($branch['total']) }}</td></tr>
                        @empty
                            <tr><td colspan="2">Belum ada data cabang.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="report-breakdown">
                <div class="table-section-title">JADWAL PER DIVISI</div>
                <table class="report-table">
                    <thead><tr><th>Divisi</th><th>Jumlah</th></tr></thead>
                    <tbody>
                        @forelse ($divisionPerformance as $division)
                            <tr><td>{{ $division['name'] }}</td><td>{{ number_format($division['total']) }}</td></tr>
                        @empty
                            <tr><td colspan="2">Belum ada data divisi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @else
            <div class="report-breakdown">
                <div class="table-section-title">DISTRIBUSI STATUS</div>
                <table class="report-table">
                    <thead><tr><th>Status</th><th>Jumlah</th><th>Persentase</th></tr></thead>
                    <tbody>
                        @forelse ($distribution as $category)
                            <tr><td>{{ $category['label'] }}</td><td>{{ number_format($category['count']) }}</td><td>{{ number_format($category['percentage'], 1) }}%</td></tr>
                        @empty
                            <tr><td colspan="3">Distribusi belum tersedia untuk periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="report-breakdown">
                <div class="table-section-title">PERFORMA CABANG</div>
                <table class="report-table">
                    <thead><tr><th>Cabang</th><th>Total</th><th>Selesai</th><th>Penyelesaian</th></tr></thead>
                    <tbody>
                        @forelse ($reportBranches as $branch)
                            <tr>
                                <td>{{ $branch['name'] }}</td>
                                <td>{{ $branch['total'] === null ? 'Belum tersedia' : number_format($branch['total']) }}</td>
                                <td>{{ $branch['completed'] === null ? 'Belum tersedia' : number_format($branch['completed']) }}</td>
                                <td>{{ $branch['completion_rate'] === null ? 'Belum tersedia' : number_format($branch['completion_rate'], 1).'%' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4">Belum ada data cabang.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="report-breakdown">
                <div class="table-section-title">KINERJA KARYAWAN</div>
                <table class="report-table">
                    <thead><tr><th>Karyawan</th><th>Total</th><th>Selesai</th><th>Penyelesaian</th></tr></thead>
                    <tbody>
                        @forelse ($reportEmployees as $employee)
                            <tr>
                                <td>{{ $employee['name'] }}</td>
                                <td>{{ $employee['total'] === null ? 'Belum tersedia' : number_format($employee['total']) }}</td>
                                <td>{{ $employee['completed'] === null ? 'Belum tersedia' : number_format($employee['completed']) }}</td>
                                <td>{{ $employee['completion_rate'] === null ? 'Belum tersedia' : number_format($employee['completion_rate'], 1).'%' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4">Belum ada data karyawan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        <div class="report-page-break"></div>
        <div class="table-section-title">RINCIAN {{ $scheduleReport ? 'JADWAL' : 'PENUGASAN' }}</div>
        @if ($scheduleReport)
            <table class="report-table">
                <thead>
                    <tr>
                        <th style="width: 15%">Tanggal / Waktu</th>
                        <th style="width: 23%">Judul / Jenis</th>
                        <th style="width: 11%">Status</th>
                        <th style="width: 15%">Cabang</th>
                        <th style="width: 16%">Peserta</th>
                        <th style="width: 10%">Sumber</th>
                        <th style="width: 10%">Pembuat</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($scheduleEvents as $event)
                        <tr>
                            <td><span class="primary-text">{{ $event['date_label'] }}</span>{{ $event['time_label'] }}</td>
                            <td><span class="primary-text">{{ $event['title'] }}</span><span class="secondary-text">{{ $event['type_label'] }}</span></td>
                            <td>{{ $event['status_label'] }}</td>
                            <td>{{ $event['branch_label'] ?: 'Tidak ditentukan' }}</td>
                            <td>
                                <span class="primary-text">{{ $event['participants_count'] }} peserta</span>
                                <span class="secondary-text">{{ implode(', ', $event['participant_names']) }}</span>
                            </td>
                            <td>{{ $event['source_label'] }}</td>
                            <td>{{ $event['creator'] }}</td>
                        </tr>
                    @empty
                        <tr><td class="empty-row" colspan="7">Tidak ada jadwal untuk periode dan filter yang dipilih.</td></tr>
                    @endforelse
                </tbody>
            </table>
        @else
            <table class="report-table">
                <thead>
                    <tr>
                        <th style="width: 22%">Tugas</th>
                        <th style="width: 19%">Karyawan / Cabang / Divisi</th>
                        <th style="width: 12%">Status Penugasan</th>
                        <th style="width: 16%">Tenggat / Selesai</th>
                        <th style="width: 12%">Ketepatan Waktu</th>
                        <th style="width: 19%">Siklus / Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($assignments as $assignment)
                        <tr>
                            <td>
                                <span class="primary-text">{{ $assignment['task'] }}</span>
                                <span class="secondary-text">Dibuat oleh: {{ $assignment['creator'] }}</span>
                                <span class="secondary-text">Dibuat: {{ $assignment['created_at'] }}</span>
                                <span class="secondary-text">Prioritas: {{ $assignment['priority'] }}</span>
                            </td>
                            <td>
                                <span class="primary-text">{{ $assignment['employee'] }}</span>
                                <span class="secondary-text">{{ $assignment['branch'] }}</span>
                                <span class="secondary-text">{{ $assignment['division'] }}</span>
                            </td>
                            <td>{{ $assignment['status'] }}</td>
                            <td>
                                <span class="primary-text">Tenggat waktu: {{ $assignment['deadline'] }}</span>
                                <span class="secondary-text">Selesai: {{ $assignment['completed_at'] }}</span>
                            </td>
                            <td>{{ $assignment['on_time'] }}</td>
                            <td>
                                <span class="primary-text">{{ $assignment['lifecycle'] }}</span>
                                @if ($assignment['cancellation_reason'] !== '')
                                    <span class="secondary-text">Alasan pembatalan: {{ $assignment['cancellation_reason'] }}</span>
                                @endif
                                @if ($assignment['reassigned_to'] !== '')
                                    <span class="secondary-text">Dialihkan kepada: {{ $assignment['reassigned_to'] }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="empty-row" colspan="6">Tidak ada penugasan untuk periode dan filter yang dipilih.</td></tr>
                    @endforelse
                </tbody>
            </table>
        @endif
    </div>
@endsection
