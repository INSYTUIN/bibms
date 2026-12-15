<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#173d35">
    <title>{{ $definition['title'] }} · BIBMS report</title>
    <link rel="stylesheet" href="{{ asset('css/bibms-reports.css') }}">
    <script src="{{ asset('js/bibms-reports.js') }}" defer></script>
</head>
<body class="report-print">
    <div class="report-print-tools">
        <a href="{{ route('reports.show', ['report' => $report->type, 'from' => $report->from->toDateString(), 'to' => $report->to->toDateString()]) }}">Back to report</a>
        <button type="button" data-print-report>Print / Save as PDF</button>
    </div>
    <main>
        <header class="report-print-heading">
            <p class="report-brand">BIBMS · Barangay Balutakay</p>
            <h1>{{ $definition['title'] }}</h1>
            <p>{{ $report->from->format('M j, Y') }} – {{ $report->to->format('M j, Y') }} · {{ ucfirst($definition['date_label']) }}</p>
            <p class="report-note">Generated {{ $generatedAt->format('M j, Y, g:i A') }} (Asia/Manila) by {{ auth()->user()->name }}.</p>
        </header>
        @include('reports._summary')
        <p class="report-note">{{ $definition['note'] }}</p>
        <p class="report-note"><strong>{{ number_format($total) }} {{ $total === 1 ? 'record' : 'records' }}</strong>{{ $report->includesAllGroups() ? '' : ' in this period' }}. Dates and times use Asia/Manila.</p>
        @if ($total > $records->count())
            <p class="report-limit">Showing the first {{ number_format($records->count()) }} records. Download the CSV from the report page for all {{ number_format($total) }} records.</p>
        @endif
        @include('reports._table')
        <footer class="report-print-footer">Prepared from current BIBMS records. Statuses may include changes made after the selected period.</footer>
    </main>
</body>
</html>