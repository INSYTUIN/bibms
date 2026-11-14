@extends('layouts.dashboard')
@section('title', $announcement->exists ? 'Edit announcement' : 'Post announcement')
@section('breadcrumb', 'Announcements')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Barangay communications</p><h1>{{ $announcement->exists ? 'Edit announcement' : 'Post announcement' }}<span>.</span></h1><p class="dash-page-description">Share a notice with staff, residents, or both.</p></div><a class="dash-button dash-button-secondary" href="{{ route('announcements.index') }}">All announcements</a></header>
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }} Please select any new images again.</div>@endif
    <section class="dash-panel"><form action="{{ $announcement->exists ? route('announcements.update', $announcement) : route('announcements.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @if($announcement->exists) @method('PUT') <input type="hidden" name="version" value="{{ $announcement->version }}"> @endif
        <x-form-field name="title" label="Announcement title" :value="$announcement->title" required maxlength="150" />
        <div class="dash-field-grid">
            @if(auth()->user()->role === 'admin')
                <x-form-field name="department" label="Posting department" type="select" required>
                    @foreach($announcement::DEPARTMENTS as $value => $label)<option value="{{ $value }}" @selected(old('department', $announcement->department ?? 'general') === $value)>{{ $label }}</option>@endforeach
                </x-form-field>
            @else
                <div><label class="form-label">Posting department</label><p>{{ $announcement::DEPARTMENTS[auth()->user()->role] }}</p></div>
            @endif
            <x-form-field name="audience" label="Who can read this?" type="select" required>
                @foreach($announcement::AUDIENCES as $value => $label)<option value="{{ $value }}" @selected(old('audience', $announcement->audience) === $value)>{{ $label }}</option>@endforeach
            </x-form-field>
        </div>
        <x-form-field name="body" label="Announcement message" type="textarea" :value="$announcement->body" required rows="7" maxlength="10000" />
        @if($announcement->exists && $announcement->images->isNotEmpty())
            <fieldset class="mb-4"><legend class="fs-6">Current images</legend><div class="announcement-gallery">
                @foreach($announcement->images as $image)
                    <label class="announcement-image-option"><img src="{{ route('announcements.images.show', [$announcement, $image]) }}" alt="Announcement attachment {{ $loop->iteration }}" loading="lazy"><span><input type="checkbox" name="remove_images[]" value="{{ $image->id }}" @checked(in_array((string)$image->id, array_map('strval', old('remove_images', [])), true))> Remove this image</span></label>
                @endforeach
            </div></fieldset>
        @endif
        <div class="mb-3"><label class="form-label" for="images">Upload images (optional)</label><input class="form-control @error('images') is-invalid @enderror" type="file" id="images" name="images[]" accept="image/jpeg,image/png,image/webp" multiple aria-describedby="images-help"><p class="form-text" id="images-help">Up to 3 images per announcement, 2 MB each. JPEG, PNG, or WebP; maximum dimensions 6000 × 6000 pixels. Images follow the selected audience.</p>@error('images')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <x-form-field name="publish" label="Publication" type="select" required><option value="1" @selected((string)old('publish', $announcement->exists && !$announcement->published_at ? '0' : '1') === '1')>Publish now</option><option value="0" @selected((string)old('publish', $announcement->exists && !$announcement->published_at ? '0' : '1') === '0')>Save as draft</option></x-form-field>
        <div class="dash-form-actions"><button class="dash-button dash-button-primary" type="submit">Save announcement</button><a class="dash-button dash-button-secondary" href="{{ route('announcements.index') }}">Cancel</a></div>
    </form></section>
@endsection