@props(['status'])

@php
    $badgeClass = match ($status) {
        'completed' => 'status-badge--completed',
        'in_progress' => 'status-badge--in-progress',
        'overdue' => 'status-badge--overdue',
        default => 'status-badge--queued',
    };

    $label = match ($status) {
        'completed' => 'Selesai',
        'in_progress' => 'Dalam Pengerjaan',
        'overdue' => 'Terlambat',
        default => 'Menunggu',
    };
@endphp

<span {{ $attributes->class(['status-badge', $badgeClass]) }}>{{ $label }}</span>
