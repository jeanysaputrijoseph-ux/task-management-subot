@props([
    'paginator',
    'filters',
    'pageSizeOptions',
    'pageKey',
    'perPageKey',
    'recordLabel',
])

<div class="reports-pagination">
    <form class="reports-pagination__settings" method="GET" action="{{ route('reports.index') }}">
        @foreach ($filters as $key => $value)
            @if (! in_array($key, [$pageKey, $perPageKey], true))
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endif
        @endforeach
        <label class="reports-pagination__rows" for="{{ $perPageKey }}">
            <span>Baris per halaman</span>
            <select class="field-control" id="{{ $perPageKey }}" name="{{ $perPageKey }}" onchange="this.form.requestSubmit()">
                @foreach ($pageSizeOptions as $pageSize)
                    <option value="{{ $pageSize }}" @selected((int) ($filters[$perPageKey] ?? 6) === $pageSize)>{{ $pageSize }}</option>
                @endforeach
            </select>
        </label>
        <span class="reports-pagination__range">
            {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} dari {{ number_format($paginator->total()) }} {{ $recordLabel }}
        </span>
    </form>

    <nav aria-label="Pagination {{ $recordLabel }}">
        @if ($paginator->previousPageUrl())
            <a class="reports-pagination__control" href="{{ $paginator->previousPageUrl() }}" aria-label="Halaman sebelumnya">
                <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
            </a>
        @else
            <span class="reports-pagination__control is-disabled" aria-disabled="true" aria-label="Halaman sebelumnya">
                <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
            </span>
        @endif

        <span class="reports-pagination__control reports-pagination__page" aria-current="page">{{ $paginator->currentPage() }}</span>

        @if ($paginator->nextPageUrl())
            <a class="reports-pagination__control" href="{{ $paginator->nextPageUrl() }}" aria-label="Halaman berikutnya">
                <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
            </a>
        @else
            <span class="reports-pagination__control is-disabled" aria-disabled="true" aria-label="Halaman berikutnya">
                <span class="material-symbols-outlined" aria-hidden="true">chevron_right</span>
            </span>
        @endif
    </nav>
</div>
