<div data-evacuation-map data-pins="{{ json_encode($markers, JSON_THROW_ON_ERROR) }}"
     data-map-tile-url="{{ config('services.evacuation_maps.tiles') }}"
     data-map-attribution="{{ config('services.evacuation_maps.attribution') }}"
     @if ($picker ?? false) data-map-picker @endif class="evacuation-map" aria-label="Evacuation center map">
    <noscript><p class="text-muted p-3">Enable JavaScript for the interactive map. Coordinates and map links are available on this page.</p></noscript>
</div>
<p class="small text-muted mt-2"><a class="dash-record-link" href="https://www.openstreetmap.org/fixthemap" target="_blank" rel="noopener">Report a map issue</a></p>
