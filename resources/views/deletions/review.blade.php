@extends('layouts.dashboard')
@section('title', 'Confirm deletion')
@section('breadcrumb', 'Administration / Confirm deletion')
@section('content')
    <header class="dash-page-heading">
        <div><p class="dash-eyebrow">Administrator confirmation</p><h1>Delete {{ count($rows) }} {{ count($rows) === 1 ? 'record' : 'records' }}<span>?</span></h1><p class="dash-page-description">{{ $definition['label'] }}</p></div>
        <a class="dash-button dash-button-secondary" href="{{ route($definition['route']) }}">Cancel and return</a>
    </header>
    <section class="alert alert-danger" role="alert"><h2 class="h5">Warning: review this selection carefully</h2><p>{{ $definition['warning'] }}</p><p class="mb-0">Deleted records leave the register and cannot be restored from this screen. This action is recorded against your admin account. If any selected record cannot be deleted, the whole selection is kept.</p></section>
    @if ($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <section class="dash-panel mb-4" aria-label="Records selected for deletion">
        <ul class="mb-0">
            @foreach ($rows as $row)
                <li class="mb-2"><strong>{{ $row['label'] }}</strong> <span class="text-muted">#{{ $row['id'] }}</span>
                    @foreach ($row['problems'] as $problem)<p class="text-danger mb-0">{{ $problem }}</p>@endforeach
                </li>
            @endforeach
        </ul>
    </section>
    @if ($blocked)
        <div class="alert alert-warning" role="status">This selection contains linked or protected records. Resolve the issues above, then select the records again. Nothing has been deleted.</div>
    @else
        <form class="dash-panel dash-household-form" action="{{ route('deletions.destroy', $type) }}" method="POST">
            @csrf @method('DELETE')
            <input type="hidden" name="deletion_token" value="{{ $token }}">
            <label class="form-label" for="deletion-password">Your current admin password</label>
            <x-password-input name="password" id="deletion-password" label="admin password" autocomplete="current-password" required maxlength="255" />
            <label class="d-flex align-items-start gap-2 mt-3"><input class="form-check-input" type="checkbox" name="confirm_delete" value="1" required> I have reviewed the warning and want to delete these {{ count($rows) }} records.</label>
            <div class="dash-form-actions"><button class="dash-button dash-button-danger" type="submit">Confirm deletion</button><a class="dash-button dash-button-secondary" href="{{ route($definition['route']) }}">Cancel</a></div>
            <p class="small text-muted mt-3 mb-0">This confirmation expires after 10 minutes. Your password must be entered for each deletion.</p>
        </form>
    @endif
@endsection