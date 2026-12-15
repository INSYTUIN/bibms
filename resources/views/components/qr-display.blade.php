@props(['image', 'title', 'filename', 'alt' => null, 'size' => 235])

<div data-qr-display data-qr-title="{{ $title }}" data-qr-stylesheet="{{ asset('css/bibms-qr-display.css').'?v='.filemtime(public_path('css/bibms-qr-display.css')) }}">
    <img class="img-fluid rounded border d-block" data-qr-image src="{{ $image }}" width="{{ $size }}" height="{{ $size }}" alt="{{ $alt ?? $title }}">
    <div class="d-flex flex-wrap gap-2 align-items-center mt-2">
        <button class="dash-button dash-button-secondary" type="button" data-qr-open hidden aria-label="Open QR display for {{ $title }}">
            <x-bibms-icon name="arrow-up-right" /> Open QR display
        </button>
        <a class="dash-record-link" href="{{ $image }}" download="{{ $filename }}">Download QR code</a>
    </div>
    <p class="small text-muted mb-0" data-qr-status role="status"></p>
</div>

@pushOnce('scripts', 'qr-display')
    <script src="{{ asset('js/bibms-qr-display.js').'?v='.filemtime(public_path('js/bibms-qr-display.js')) }}" defer></script>
@endPushOnce
