<?php

namespace App\Http\Controllers;

use App\Messaging;
use App\Models\Conversation;
use App\Models\MessageBroadcast;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ConversationController extends Controller
{
    public function index(Request $request, Messaging $messaging): View
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'tab' => ['nullable', 'in:conversations,broadcasts']]);
        $actor = $request->user();
        $search = trim($data['q'] ?? '');
        $tab = $data['tab'] ?? 'conversations';
        $threads = Conversation::query()->forUser($actor)->with(['userOne', 'userTwo'])
            ->when($search !== '', function (Builder $query) use ($actor, $search): void {
                $query->where(function (Builder $query) use ($actor, $search): void {
                    $query->whereHas('userOne', fn (Builder $query): Builder => $query->whereKeyNot($actor->id)->where('name', 'like', '%'.$search.'%'))
                        ->orWhereHas('userTwo', fn (Builder $query): Builder => $query->whereKeyNot($actor->id)->where('name', 'like', '%'.$search.'%'));
                });
            })->orderByDesc('updated_at')->orderByDesc('id')->paginate(20)->withQueryString();
        $broadcasts = $tab === 'broadcasts' ? MessageBroadcast::query()->with('sender')
            ->where(fn (Builder $query): Builder => $query->where('sender_id', $actor->id)
                ->orWhereHas('recipients', fn (Builder $query): Builder => $query->where('user_id', $actor->id)))
            ->withExists(['recipients as is_unread' => fn (Builder $query): Builder => $query->where('user_id', $actor->id)->whereNull('read_at')])
            ->latest()->orderByDesc('id')->paginate(20)->withQueryString() : null;

        return view('messages.index', compact('threads', 'broadcasts', 'tab', 'search') + ['counts' => $messaging->unread($actor)]);
    }

    public function create(Request $request, Messaging $messaging): View
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'recipient' => ['nullable', 'integer', 'min:1'],
            'subject' => ['nullable', 'string', 'max:120'],
        ]);
        $actor = $request->user();
        $search = trim($data['q'] ?? '');
        $contacts = $messaging->contacts($actor)->when($search !== '', fn (Builder $query): Builder => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();
        $recipient = isset($data['recipient']) ? $messaging->contacts($actor)->findOrFail($data['recipient']) : null;
        $existing = $recipient ? Conversation::query()->forUser($actor)->forUser($recipient)->first() : null;

        return view('messages.create', compact('contacts', 'recipient', 'search', 'existing') + [
            'subject' => $data['subject'] ?? '', 'clientToken' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, Messaging $messaging): RedirectResponse
    {
        $resident = $request->user()->role === 'resident';
        $data = $request->validate([
            'recipient_id' => ['required', 'integer', 'min:1'], 'subject' => ['required', 'string', 'max:120'],
            'request_reason' => [$resident ? 'required' : 'exclude', 'string', 'min:5', 'max:1000'],
            'body' => [$resident ? 'exclude' : 'required', 'string', 'max:5000'],
            'client_token' => [$resident ? 'exclude' : 'required', 'uuid'],
        ]);
        $recipient = User::query()->findOrFail($data['recipient_id']);
        $conversation = $messaging->start($request->user(), $recipient, trim($data['subject']),
            trim($data[$resident ? 'request_reason' : 'body']), $data['client_token'] ?? null);

        return redirect()->route('messages.show', $conversation)->with('success', $conversation->status === 'pending' ? 'Request sent. You can send messages after approval.' : 'Conversation opened.');
    }

    public function show(Request $request, Conversation $conversation, Messaging $messaging): View
    {
        $actor = $request->user();
        abort_unless(in_array($actor->id, [$conversation->user_one_id, $conversation->user_two_id], true), 404);
        $conversation->load(['userOne', 'userTwo']);
        $messages = $conversation->messages()->with('sender')->orderByDesc('id')->paginate(30);
        $latestPage = $messages->currentPage() === 1;
        $lastId = (int) ($messages->first()?->id ?? 0);
        if ($latestPage) {
            $messaging->markRead($actor, $conversation, $lastId);
        }

        return view('messages.show', compact('conversation', 'messages', 'latestPage', 'lastId') + [
            'contact' => $conversation->other($actor), 'canSend' => $messaging->canSend($actor, $conversation),
            'canReview' => $messaging->mayReview($actor, $conversation), 'clientToken' => (string) Str::uuid(),
        ]);
    }
}
