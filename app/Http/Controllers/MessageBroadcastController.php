<?php

namespace App\Http\Controllers;

use App\Messaging;
use App\Models\MessageBroadcast;
use App\UserNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MessageBroadcastController extends Controller
{
    public function create(): View
    {
        return view('messages.broadcast-create', ['clientToken' => (string) Str::uuid()]);
    }

    public function store(Request $request, Messaging $messaging): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'max:5000'],
            'audience' => ['required', 'in:everyone,staff,residents'], 'client_token' => ['required', 'uuid'],
        ]);
        $broadcast = $messaging->broadcast($request->user(), trim($data['subject']), trim($data['body']), $data['audience'], $data['client_token']);

        return redirect()->route('messages.broadcasts.show', $broadcast)->with('success', 'Broadcast delivered to '.$broadcast->recipient_count.' accounts.');
    }

    public function show(Request $request, MessageBroadcast $broadcast, Messaging $messaging, UserNotifications $notifications): View
    {
        $actor = $request->user();
        $sent = $broadcast->sender_id === $actor->id;
        $receipt = $broadcast->recipients()->where('user_id', $actor->id)->first();
        abort_unless($sent || $receipt, 404);
        if ($receipt && $receipt->read_at === null) {
            $receipt->forceFill(['read_at' => now()])->save();
        }
        $broadcast->load('sender');
        $notifications->readSource($actor, 'broadcast', $broadcast->id);

        return view('messages.broadcast', compact('broadcast', 'sent') + [
            'canReply' => ! $sent && $messaging->active($broadcast->sender) && in_array($broadcast->sender->role, Messaging::STAFF_ROLES, true),
            'clientToken' => (string) Str::uuid(),
        ]);
    }

    public function reply(Request $request, MessageBroadcast $broadcast, Messaging $messaging): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'client_token' => ['required', 'uuid']]);
        $conversation = $messaging->replyToBroadcast($request->user(), $broadcast, trim($data['body']), $data['client_token']);

        return redirect()->route('messages.show', $conversation)->with('success', 'Private reply sent.');
    }
}
