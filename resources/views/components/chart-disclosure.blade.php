@props(['title'])
<details {{ $attributes->class(['portal-disclosure']) }} open>
    <summary class="dash-panel portal-disclosure-toggle py-2 px-3">
        <strong>{{ $title }}</strong>
        <span class="portal-disclosure-toggle-label" aria-hidden="true">
            <span class="portal-disclosure-show">Show</span>
            <span class="portal-disclosure-hide">Hide</span>
            <x-bibms-icon name="chevron-down" />
        </span>
    </summary>
    <div class="mt-3">
        {{ $slot }}
    </div>
</details>
