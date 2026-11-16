@extends('layouts.dashboard')
@section('title', 'Review import')
@section('breadcrumb', 'Quick data import / Review')
@section('content')
    <header class="dash-page-heading">
        <div><p class="dash-eyebrow">{{ $definition['label'] }}</p><h1>Review import<span>.</span></h1><p class="dash-page-description text-break">{{ $import->filename }} · {{ $import->row_count }} rows · {{ ucfirst($import->status) }}</p></div>
        <a class="dash-button dash-button-secondary" href="{{ route('imports.index', ['type' => $import->type]) }}">Upload another file</a>
    </header>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if (session('notice'))<div class="alert alert-warning" role="status">{{ session('notice') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    @if ($import->status === 'completed')
        <section class="dash-panel p-4"><h2 class="h5">All {{ $import->row_count }} rows were registered</h2><p>Completed {{ $import->completed_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}. The temporary preview has been cleared.</p><a class="dash-button dash-button-primary" href="{{ route($definition['route']) }}">View {{ strtolower($definition['label']) }}</a></section>
    @elseif (in_array($import->status, ['expired', 'cancelled'], true))
        <section class="dash-panel p-4"><h2 class="h5">This import is {{ $import->status }}</h2><p>No rows from this import were registered. Upload a new file to start again.</p></section>
    @else
        @if ($import->status === 'invalid')
            <section class="alert alert-danger" aria-labelledby="import-errors-title">
                <h2 class="h5" id="import-errors-title">Fix these issues and upload the corrected file</h2>
                <p>No records have been registered. Row numbers include the heading row.</p>
                <ul class="mb-0">@foreach ($import->errors as $error)<li><strong>Row {{ $error['line'] }}:</strong> {{ $error['message'] }}</li>@endforeach</ul>
            </section>
        @else
            <div class="alert alert-success" role="status">All {{ $import->row_count }} rows passed validation. Review the preview before confirming.</div>
        @endif
        <section class="dash-panel dash-register-panel" aria-labelledby="import-preview-title">
            <div class="dash-register-summary"><strong id="import-preview-title">Preview of the first {{ count($preview) }} rows</strong></div>
            <div class="table-responsive" role="region" aria-label="Spreadsheet preview" tabindex="0">
                <table class="table dash-register-table">
                    <thead><tr><th scope="col">Row</th>@foreach ($definition['columns'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
                    <tbody>@foreach ($preview as $row)<tr><th scope="row">{{ $row['line'] }}</th>@foreach ($definition['columns'] as $column)<td>{{ \Illuminate\Support\Str::limit($row['values'][$column] ?? '', 160) }}</td>@endforeach</tr>@endforeach</tbody>
                </table>
            </div>
        </section>
        <section class="dash-panel p-4 mt-4">
            <p>Preview expires {{ $import->expires_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}. All rows are checked again at confirmation. If any row fails, nothing is imported.</p>
            <div class="d-flex flex-wrap gap-2">
                @if ($import->status === 'ready')
                    <form method="POST" action="{{ route('imports.confirm', $import) }}">@csrf<button class="dash-button dash-button-primary" type="submit">Confirm and register {{ $import->row_count }} rows</button></form>
                @endif
                <form method="POST" action="{{ route('imports.destroy', $import) }}">@csrf @method('DELETE')<button class="dash-button dash-button-secondary" type="submit">Cancel and discard preview</button></form>
            </div>
        </section>
    @endif
@endsection