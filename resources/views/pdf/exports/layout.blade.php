<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            size: A4 landscape;
            margin: 18mm 12mm 17mm;
        }

        body {
            color: #17212b;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8pt;
            line-height: 1.4;
        }

        .report-header {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 4px solid #e85d04;
            margin-bottom: 8px;
            padding-bottom: 7px;
        }

        .report-header td {
            border: 0;
            padding: 0 6px 6px;
            vertical-align: middle;
        }

        .report-brand {
            width: 19%;
            text-align: left;
        }

        .report-brand img {
            display: block;
            width: 145px;
            max-width: 100%;
            height: auto;
        }

        .report-title {
            text-align: center;
        }

        .report-title h1 {
            margin: 0;
            color: #17212b;
            font-size: 16pt;
            font-weight: bold;
            line-height: 1.25;
        }

        .report-title p {
            margin: 3px 0 0;
            color: #465361;
            font-size: 9pt;
            font-weight: bold;
        }

        .report-generated {
            width: 18%;
            color: #465361;
            font-size: 7pt;
            text-align: right;
            vertical-align: top !important;
        }

        .report-generated strong {
            display: block;
            margin-top: 3px;
            color: #17212b;
            font-size: 8pt;
        }

        .report-filters {
            width: 100%;
            border-collapse: collapse;
            margin: 8px 0 12px;
        }

        .report-filters th,
        .report-filters td {
            border: 1px solid #cbd5df;
            padding: 4px 6px;
            text-align: left;
            vertical-align: top;
        }

        .report-filters th {
            width: 14%;
            color: #1d3448;
            background: #e9f4fa;
            font-weight: bold;
        }

        .report-filters td {
            width: 36%;
            overflow-wrap: break-word;
        }

        .table-section-title {
            border: 1px solid #157eae;
            padding: 5px 7px;
            color: #fff;
            background: #168fc4;
            font-size: 9pt;
            font-weight: bold;
            text-align: center;
        }

        .report-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .report-table thead {
            display: table-header-group;
        }

        .report-table th,
        .report-table td {
            border: 1px solid #57616a;
            padding: 5px;
            overflow-wrap: break-word;
            text-align: left;
            vertical-align: top;
        }

        .report-table th {
            color: #17212b;
            background: #f5a623;
            font-size: 7pt;
            font-weight: bold;
            text-align: center;
        }

        .report-table tbody tr {
            page-break-inside: avoid;
        }

        .audit-trail-table tbody tr {
            page-break-inside: auto;
        }

        .report-table tbody tr:nth-child(even) {
            background: #f4f8fa;
        }

        .primary-text {
            display: block;
            color: #17212b;
            font-weight: bold;
        }

        .secondary-text {
            display: block;
            margin-top: 2px;
            color: #526170;
            font-size: 7pt;
        }

        .empty-row {
            padding: 14px !important;
            color: #64748b;
            text-align: center !important;
        }

        .analytics-report .report-cover-title {
            margin: 0 0 6px;
            color: #17212b;
            font-size: 15pt;
        }

        .analytics-report .report-cover-copy {
            margin: 0 0 12px;
            color: #526170;
        }

        .analytics-report .report-kpis {
            width: 100%;
            border-collapse: separate;
            border-spacing: 5px;
            margin: 4px -5px 12px;
        }

        .analytics-report .report-kpis td {
            width: 20%;
            border: 1px solid #d6e1e8;
            border-top: 3px solid #e85d04;
            padding: 8px;
            vertical-align: top;
        }

        .analytics-report .report-kpis strong,
        .analytics-report .report-kpis span {
            display: block;
        }

        .analytics-report .report-kpis strong {
            color: #17212b;
            font-size: 14pt;
        }

        .analytics-report .report-kpis span {
            margin-top: 3px;
            color: #526170;
            font-size: 7pt;
        }

        .analytics-report .report-trend {
            width: 100%;
            border-collapse: collapse;
            margin: 5px 0 12px;
        }

        .analytics-report .report-trend th,
        .analytics-report .report-trend td {
            border-bottom: 1px solid #e2e8ee;
            padding: 4px 6px;
            text-align: left;
        }

        .analytics-report .report-trend th {
            color: #465361;
            font-size: 7pt;
        }

        .analytics-report .report-breakdown {
            display: inline-block;
            width: 49%;
            margin: 0 0 8px;
            vertical-align: top;
        }

        .analytics-report .report-breakdown .report-table td,
        .analytics-report .report-breakdown .report-table th {
            padding: 3px 4px;
        }

        .analytics-report .report-page-break {
            page-break-after: always;
        }

        .report-footer {
            position: fixed;
            right: 0;
            bottom: -11mm;
            left: 0;
            border-top: 1px solid #cbd5df;
            padding-top: 4px;
            color: #64748b;
            font-size: 7pt;
        }

        .report-footer .page-number:after {
            content: counter(page);
        }
    </style>
</head>
<body>
    <table class="report-header">
        <tr>
            <td class="report-brand">
                <img src="{{ public_path('images/sukarobot-academy.jpg') }}" alt="Sukarobot Academy">
            </td>
            <td class="report-title">
                <h1>{{ $reportTitle }}</h1>
                <p>Sukarobot Task Management</p>
            </td>
            <td class="report-generated">
                Tanggal pembuatan
                <strong>{{ $generatedAt }}</strong>
            </td>
        </tr>
    </table>

    @if (count($filterSummary) > 0)
        <table class="report-filters">
            <tbody>
                @foreach (array_chunk($filterSummary, 2, true) as $filterRow)
                    <tr>
                        @foreach ($filterRow as $label => $value)
                            <th>{{ $label }}</th>
                            <td @if (count($filterRow) === 1) colspan="3" @endif>{{ $value }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <main>
        @yield('content')
    </main>

    <div class="report-footer">
        Sukarobot Academy <span style="float: right">Halaman <span class="page-number"></span></span>
    </div>
</body>
</html>
