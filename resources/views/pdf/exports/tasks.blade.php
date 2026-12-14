@extends('pdf.exports.layout')

@section('content')
    <div class="table-section-title">DATA TUGAS</div>
    <table class="report-table">
        <thead>
            <tr>
                <th style="width: 12%">Kode / Judul</th>
                <th style="width: 23%">Deskripsi</th>
                <th style="width: 9%">Status</th>
                <th style="width: 8%">Prioritas</th>
                <th style="width: 11%">Tenggat</th>
                <th style="width: 13%">Penanggung jawab</th>
                <th style="width: 14%">Cabang / Divisi</th>
                <th style="width: 10%">Dibuat oleh</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tasks as $task)
                <tr>
                    <td><span class="primary-text">{{ $task['reference'] }}</span>{{ $task['title'] }}</td>
                    <td>{{ $task['description'] ?: 'Tidak ada deskripsi' }}</td>
                    <td>{{ $task['status'] }}</td>
                    <td>{{ $task['priority'] }}</td>
                    <td>{{ $task['deadline'] }}</td>
                    <td>{{ $task['assignees'] }}</td>
                    <td>
                        {{ $task['branch'] }}
                        @if ($task['division'] !== '')
                            <span class="secondary-text">{{ $task['division'] }}</span>
                        @endif
                    </td>
                    <td>{{ $task['creator'] }}</td>
                </tr>
            @empty
                <tr>
                    <td class="empty-row" colspan="8">Tidak ada data tugas untuk filter yang dipilih.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
