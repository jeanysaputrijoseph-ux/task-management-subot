@extends('pdf.exports.layout')

@section('content')
    <div class="table-section-title">RIWAYAT AKTIVITAS</div>
    <table class="report-table audit-trail-table">
        <thead>
            <tr>
                <th style="width: 11%">Waktu</th>
                <th style="width: 17%">Pengguna / Peran / Cabang</th>
                <th style="width: 17%">Aktivitas / Objek</th>
                <th style="width: 23%">Deskripsi</th>
                <th style="width: 8%">Hasil</th>
                <th style="width: 14%">Perubahan</th>
                <th style="width: 10%">Metadata</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td>{{ $log['created_at'] }}</td>
                    <td>
                        <span class="primary-text">{{ $log['user'] }}</span>
                        <span class="secondary-text">{{ $log['role'] }}</span>
                        <span class="secondary-text">{{ $log['branch'] }}</span>
                    </td>
                    <td>
                        <span class="primary-text">{{ $log['action'] }}</span>
                        <span class="secondary-text">{{ $log['object'] }}</span>
                    </td>
                    <td>{{ $log['description'] }}</td>
                    <td>{{ $log['result'] }}</td>
                    <td>
                        @if ($log['old_values'] !== '')
                            <span class="secondary-text">Sebelum: {{ $log['old_values'] }}</span>
                        @endif
                        @if ($log['new_values'] !== '')
                            <span class="secondary-text">Sesudah: {{ $log['new_values'] }}</span>
                        @endif
                        @if ($log['old_values'] === '' && $log['new_values'] === '')
                            —
                        @endif
                    </td>
                    <td>{{ $log['metadata'] ?: '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td class="empty-row" colspan="7">Tidak ada aktivitas untuk filter yang dipilih.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
