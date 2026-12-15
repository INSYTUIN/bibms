<section class="dash-panel portal-geohazards mt-4" aria-labelledby="geohazard-maps-title">
    <div class="dash-panel-heading">
        <div>
            <p class="dash-eyebrow">Know your surroundings</p>
            <h2 id="geohazard-maps-title">Geohazard maps</h2>
            <p>Flood and landslide susceptibility maps for Digos City and Hagonoy, Davao del Sur.</p>
        </div>
    </div>
    <p class="portal-geohazard-source">Source: DENR–Mines and Geosciences Bureau XI · Scale 1:10,000 · Printed <time datetime="2024-03">March 2024</time></p>

    <div class="portal-geohazard-grid">
        @foreach ([
            ['digos', 'Digos City', 'City of Digos', 'RXI_Digos_Geohazard.jpg', '12.5 MB'],
            ['hagonoy', 'Hagonoy', 'Municipality of Hagonoy', 'RXI_Hagonoy_Geohazard.jpg', '11.7 MB'],
        ] as [$slug, $title, $area, $filename, $size])
            <article class="portal-geohazard-card" aria-labelledby="geohazard-{{ $slug }}-title">
                <div class="portal-geohazard-heading">
                    <span class="portal-service-icon"><x-bibms-icon name="shield" /></span>
                    <div>
                        <h3 id="geohazard-{{ $slug }}-title">{{ $title }}</h3>
                        <p>{{ $area }} · {{ $size }} JPG</p>
                    </div>
                </div>
                <p>View the complete map with its original colour legend, place names, and source credits.</p>
                <details class="portal-geohazard-preview" data-geohazard-preview hidden>
                    <summary>Preview {{ $title }} map</summary>
                    <div data-geohazard-preview-content></div>
                    <template>
                        <a href="{{ asset('geohazards/'.$filename) }}" target="_blank" rel="noopener noreferrer" aria-label="Open the full-resolution {{ $title }} geohazard map in a new tab">
                            <img src="{{ asset('geohazards/'.$filename) }}" width="10000" height="14000" decoding="async"
                                 alt="MGB XI flood and landslide susceptibility map of {{ $area }}, Davao del Sur, with the original legend and source credits. Printed March 2024.">
                        </a>
                    </template>
                </details>
                <div class="portal-geohazard-actions">
                    <a class="dash-button dash-button-secondary" href="{{ asset('geohazards/'.$filename) }}" target="_blank" rel="noopener noreferrer">
                        Open full map <x-bibms-icon name="arrow-up-right" />
                        <span class="visually-hidden">for {{ $title }} in a new tab</span>
                    </a>
                    <a class="dash-record-link" href="{{ asset('geohazards/'.$filename) }}" download="{{ $filename }}">Download JPG<span class="visually-hidden"> for {{ $title }}</span></a>
                </div>
            </article>
        @endforeach
    </div>

    <p class="portal-geohazard-note">Open the full map to zoom in and read its legend. You can save a copy for offline reference. These March 2024 maps show susceptibility, not current flooding or road conditions. Follow current barangay and local disaster-office advisories during emergencies.</p>
</section>
@pushOnce('scripts', 'portal-geohazards')
    <script src="{{ asset('js/bibms-geohazards.js') }}" defer></script>
@endPushOnce
