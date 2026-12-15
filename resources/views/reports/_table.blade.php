<div class="report-table-wrap" role="region" tabindex="0" aria-label="{{ $definition['title'] }} records">
    <table class="report-table">
        <thead>
            <tr>
                @foreach ($report->headings() as $heading)<th scope="col">{{ $heading }}</th>@endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($records as $record)
                <tr>
                    @foreach ($report->row($record) as $cell)<td>{{ $cell === '' ? '—' : $cell }}</td>@endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($report->headings()) }}" class="report-empty">{{ $report->includesAllGroups() ? 'No records registered yet.' : 'No records in this date range. Try another period.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>