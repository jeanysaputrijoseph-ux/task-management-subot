@extends('pdf.exports.layout')

@section('content')
    <div class="table-section-title">RINCIAN PENILAIAN PENUGASAN</div>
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
                <tr>
                    <td class="empty-row" colspan="6">Tidak ada data penugasan untuk periode dan filter yang dipilih.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
