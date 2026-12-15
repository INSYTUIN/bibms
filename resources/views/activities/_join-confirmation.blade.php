@if (session()->has('joined_activity'))
    <div class="alert alert-success" role="status" data-activity-join-fallback>
        Thanks for joining {{ session('joined_activity') }}!
    </div>
    <dialog class="dash-guide-dialog activity-join-dialog" data-activity-join-dialog aria-labelledby="activity-join-title" aria-describedby="activity-join-message">
        <div class="activity-join-celebration" aria-hidden="true">
            @foreach (range(1, 6) as $particle)
                <span class="activity-join-particle"></span>
            @endforeach
            <span class="dash-guide-mark"><x-bibms-icon name="sparkles" /></span>
        </div>
        <h2 id="activity-join-title">Thanks for joining!</h2>
        <p id="activity-join-message">You’re signed up for <strong>{{ session('joined_activity') }}</strong>. See you there!</p>
        <form method="dialog">
            <button class="dash-button dash-button-primary" autofocus>Done</button>
        </form>
    </dialog>
    @pushOnce('scripts', 'activity-join')
        <script src="{{ asset('js/bibms-activity-join.js').'?v='.filemtime(public_path('js/bibms-activity-join.js')) }}" defer></script>
    @endPushOnce
@endif
