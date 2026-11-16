@if($messageRecipient)
    <div class="mb-4"><a class="dash-button dash-button-secondary" href="{{ route('messages.create', ['recipient' => $messageRecipient->id, 'subject' => $messageSubject]) }}"><x-bibms-icon name="mail" /> Message {{ $messageRecipient->name }}</a></div>
@endif
