<details class="dash-user-menu dash-notification-menu" data-notifications data-feed-url="{{ route('notifications.feed') }}" data-read-all-url="{{ route('notifications.read-all') }}">
    <summary class="dash-notification-trigger" aria-label="Notifications">
        <x-bibms-icon name="bell" />
        <span class="dash-notification-count" data-notification-count hidden></span>
    </summary>
    <section class="dash-notification-popover" aria-label="Recent notifications">
        <div class="dash-notification-heading"><h2>Notifications</h2><span class="small" data-notification-status role="status"></span></div>
        <form action="{{ route('notifications.read-all') }}" method="POST" data-notification-read-all>
            @csrf<button type="submit" class="dash-notification-mark">Mark all as read</button>
        </form>
        <div class="dash-notification-preview" data-notification-list><p class="dash-notification-empty">Open your notification history to see updates.</p></div>
        <a class="dash-notification-view-all" href="{{ route('notifications.index') }}">View all notifications <x-bibms-icon name="arrow-right" /></a>
    </section>
</details>
