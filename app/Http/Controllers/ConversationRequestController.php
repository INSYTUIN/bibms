<?php

namespace App\Http\Controllers;

use App\Messaging;
use App\Models\Conversation;
use App\UserNotifications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ConversationRequestController extends Controller
{
    public function index(Request $request, Messaging $messaging): View
    {
        $data = $request->validate(['status' => ['nullable', 'in:pending,approved,declined,revoked,all']]);
        $status = $data['status'] ?? 'pending';
        $requests = $messaging->requests($request->user())->with(['userOne', 'userTwo'])
            ->when($status !== 'all', fn (Builder $query): Builder => $query->where('status', $status))
            ->orderByDesc('requested_at')->orderByDesc('id')->paginate(20)->withQueryString();

        return view('messages.requests', compact('requests', 'status'));
    }

    public function show(Request $request, Conversation $conversation, Messaging $messaging, UserNotifications $notifications): View
    {
        abort_unless($messaging->requests($request->user())->whereKey($conversation->id)->exists(), 404);
        $conversation->load(['userOne', 'userTwo']);
        $notifications->readSource($request->user(), 'message_request', $conversation->id);

        return view('messages.request', compact('conversation') + ['canReview' => $messaging->mayReview($request->user(), $conversation)]);
    }

    public function update(Request $request, Conversation $conversation, Messaging $messaging): RedirectResponse
    {
        abort_unless($messaging->mayReview($request->user(), $conversation), 404);
        $data = $request->validate([
            'decision' => ['required', 'in:approved,declined,revoked'],
            'version' => ['required', 'integer', 'min:1'], 'review_note' => ['nullable', 'string', 'max:1000'],
        ]);
        $messaging->review($request->user(), $conversation, $data['decision'], (int) $data['version'], $data['review_note'] ?? null);

        return back()->with('success', 'Message request updated.');
    }
}
