@if($canReview && in_array($conversation->status, ['pending', 'approved'], true))
    <form action="{{ route('messages.requests.update', $conversation) }}" method="POST" class="mt-4">
        @csrf @method('PUT')
        <input type="hidden" name="version" value="{{ $conversation->version }}">
        <x-form-field type="textarea" name="review_note" label="Note to resident (optional)" maxlength="1000" rows="3" />
        <div class="message-form-actions">
            @if($conversation->status === 'pending')
                <button class="dash-button dash-button-primary" name="decision" value="approved" type="submit">Approve request</button>
                <button class="dash-button dash-button-secondary" name="decision" value="declined" type="submit">Decline request</button>
            @else
                <button class="dash-button dash-button-secondary" name="decision" value="revoked" type="submit">Withdraw messaging permission</button>
            @endif
        </div>
    </form>
@endif
