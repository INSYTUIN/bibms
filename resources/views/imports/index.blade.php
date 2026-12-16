@extends('layouts.dashboard')
@section('title', 'Quick data import')
@section('breadcrumb', 'Quick data import')
@section('content')
    <header class="dash-page-heading">
        <div><p class="dash-eyebrow">Less typing, better records</p><h1>Quick data import<span>.</span></h1><p class="dash-page-description">Upload a spreadsheet, review every issue, then confirm registration.</p></div>
    </header>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <section class="dash-panel p-4 mb-4" aria-labelledby="import-section-title">
        <h2 class="h5" id="import-section-title">1. Choose a section</h2>
        <p>Select the records you want to import. The template, column guide, and upload form will update together.</p>
        <nav class="d-flex flex-wrap gap-2" aria-label="Import section">
            @foreach ($types as $key => $type)
                <a @class(['dash-button', 'dash-button-primary' => $selected === $key, 'dash-button-secondary' => $selected !== $key])
                   href="{{ route('imports.index', ['type' => $key]) }}"
                   @if ($selected === $key) aria-current="page" @endif>{{ $type['label'] }}</a>
            @endforeach
        </nav>
    </section>
    <section class="dash-panel p-4 mb-4" aria-labelledby="import-template-title">
        <h2 class="h5" id="import-template-title">2. Prepare your {{ strtolower($types[$selected]['label']) }} file</h2>
        <p>Download a template and fill in the rows below its headings. Keep every column, including optional ones. Column order can change.</p>
        <div class="d-flex flex-wrap gap-2 mb-3">
            <a class="dash-button dash-button-secondary" href="{{ route('imports.template', ['type' => $selected, 'format' => 'xlsx']) }}">Download Excel template</a>
            <a class="dash-button dash-button-secondary" href="{{ route('imports.template', ['type' => $selected, 'format' => 'csv']) }}">Download CSV template</a>
            <a class="dash-button dash-button-secondary" href="{{ route($types[$selected]['route']) }}">View existing records</a>
        </div>
        <p class="small text-muted">One visible worksheet, 1–200 data rows, maximum 2 MB. Use values only; remove formulas, images, merged cells, and hidden rows or columns. Older .xls files must be saved as .xlsx. CSV files must use UTF-8 and commas.</p>
        <p class="small">Use dates like <code>2026-01-31</code>. Keep phone numbers and identifiers as text to preserve leading zeros. Money must be a positive number such as <code>1250.50</code>, without commas, a currency symbol, or more than two decimal places.</p>
        <details open>
            <summary class="mb-2 fw-semibold">Column guide for {{ $types[$selected]['label'] }}</summary>
            <p class="small text-break">@foreach ($types[$selected]['columns'] as $column)<code>{{ $column }}</code>{{ $loop->last ? '' : ', ' }}@endforeach</p>
            @switch($selected)
                @case('households')
                    <p>Enter the survey number in <code>household_no</code> (1–9999 or HH-0001). Each number is unique across Barangay Balutakay. In <code>purok</code>, use the name or ID of a <a class="dash-record-link" href="{{ route('puroks.index') }}">registered purok</a>. Enter <code>survey_date</code> as YYYY-MM-DD, up to today. Household contact numbers from older templates are ignored.</p>
                    @break
                @case('residents')
                    <p>Required: household_no, first_name, last_name. All other values are optional. Use a registered household ID such as HH-0001. Each resident gets an ID after confirmation. Issue portal registration IDs from resident profiles.</p>
                    <p>sex: {{ implode(', ', \App\Models\Resident::SEX_OPTIONS) }}. civil_status: {{ implode(', ', \App\Models\Resident::CIVIL_STATUS_OPTIONS) }}.</p>
                    @break
                @case('emergency')
                    <p>Required: title, category, priority, location, description, reported_at. If linking a household, use its registered ID such as HH-0001. Other values are optional. Use a date and time for reported_at, for example <code>2026-01-31T14:30</code>. Imported incidents start as Open.</p>
                    <p>category: {{ implode(', ', array_keys(\App\Models\EmergencyIncident::CATEGORY_LABELS)) }}. priority: {{ implode(', ', array_keys(\App\Models\EmergencyIncident::PRIORITY_LABELS)) }}.</p>
                    @break
                @case('health')
                    <p>Required: resident_id, service_type, visited_on, visit_notes. provider_name and follow_up_on are optional. Use the resident ID shown in the register, for example RES-000012. A follow-up date must be on or after the visit date.</p>
                    <p>service_type: {{ implode(', ', array_keys(\App\Models\HealthRecord::SERVICE_LABELS)) }}. Health notes and the temporary preview are encrypted in storage.</p>
                    @break
                @case('budgets')
                    <p>Required: name, fiscal_year, allocated_amount. notes is optional. Use a four-digit year; the budget name must be unique within that year.</p>
                    @break
                @case('finance')
                    <p>Required: type (<code>income</code> or <code>expense</code>), transaction_date, amount, description. Expenses also require budget_name, matching an existing budget in the transaction's year. Leave budget_name blank for income. party_name, reference_no, notes are optional.</p>
                    <p>Import budgets first. All expenses in a file must fit within their remaining allocations. Ledger entries are posted with an audit trail.</p>
                    @break
            @endswitch
        </details>
    </section>
    <section class="dash-panel p-4 mb-4" aria-labelledby="import-upload-title">
        <h2 class="h5" id="import-upload-title">3. Upload {{ strtolower($types[$selected]['label']) }} and review</h2>
        <p>Every row must pass validation before you can confirm. Existing records are never overwritten. Duplicate records must be removed from your file.</p>
        <form method="POST" action="{{ route('imports.store') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="type" value="{{ $selected }}">
            <label class="form-label" for="import-file">{{ $types[$selected]['label'] }} spreadsheet</label>
            <input class="form-control mb-2" type="file" id="import-file" name="file" accept=".xlsx,.csv" required aria-describedby="import-file-help">
            <p class="small text-muted" id="import-file-help">The preview is private to your account and expires after 30 minutes. No records are registered until you confirm.</p>
            <button class="dash-button dash-button-primary" type="submit">Validate and preview</button>
        </form>
    </section>
    <section class="dash-panel dash-register-panel" aria-label="Your recent imports">
        <div class="dash-register-summary"><x-bibms-icon name="document" /><strong>Your recent imports</strong></div>
        <div class="table-responsive">
            <table class="table dash-register-table">
                <thead><tr><th scope="col">File</th><th scope="col">Section</th><th scope="col">Rows</th><th scope="col">Status</th><th scope="col">Uploaded</th></tr></thead>
                <tbody>
                    @forelse ($imports as $import)
                        <tr><th scope="row"><a class="dash-record-link" href="{{ route('imports.show', $import) }}">{{ $import->filename }}</a></th><td>{{ $types[$import->type]['label'] }}</td><td>{{ $import->row_count }}</td><td>{{ in_array($import->status, ['ready', 'invalid'], true) && $import->expires_at->isPast() ? 'Expired' : ucfirst($import->status) }}</td><td>{{ $import->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td></tr>
                    @empty
                        <tr><td colspan="5">You have no imports yet. Download a template to get started.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $imports->withQueryString()->links('pagination::bootstrap-5') }}
    </section>
@endsection