<?php

namespace App\Http\Controllers;

use App\Messaging;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    public function store(Request $request, Conversation $conversation, Messaging $messaging): RedirectResponse
    {
        $this->participant($request, $conversation);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'client_token' => ['required', 'uuid']]);
        $messaging->send($request->user(), $conversation, trim($data['body']), $data['client_token']);

        return redirect()->route('messages.show', $conversation)->with('success', 'Message sent.');
    }

    public function index(Request $request, Conversation $conversation, Messaging $messaging): JsonResponse
    {
        $this->participant($request, $conversation);
        $data = $request->validate(['after' => ['required', 'integer', 'min:0']]);
        $conversation->load(['userOne', 'userTwo']);
        $messages = $conversation->messages()->with('sender')->where('id', '>', $data['after'])->orderBy('id')->limit(51)->get();
        $hasMore = $messages->count() > 50;
        $messages = $messages->take(50);

        return response()->json([
            'messages' => $messages->map(fn (Message $message): array => [
                'id' => $message->id, 'body' => $message->body, 'kind' => $message->kind,
                'mine' => $message->sender_id === $request->user()->id,
                'sender' => $message->sender?->name ?? 'System',
                'time' => $message->created_at->timezone('Asia/Manila')->format('M j, Y g:i A'),
            ])->values(),
            'cursor' => $messages->last()?->id ?? (int) $data['after'], 'has_more' => $hasMore,
            'status' => Conversation::STATUSES[$conversation->status], 'can_send' => $messaging->canSend($request->user(), $conversation),
        ]);
    }

    public function update(Request $request, Conversation $conversation, Messaging $messaging): JsonResponse
    {
        $this->participant($request, $conversation);
        $data = $request->validate(['message_id' => ['required', 'integer', 'min:0']]);
        $messaging->markRead($request->user(), $conversation, (int) $data['message_id']);

        return response()->json(['ok' => true]);
    }

    public function unread(Request $request, Messaging $messaging): JsonResponse
    {
        return response()->json($messaging->unread($request->user()));
    }

    private function participant(Request $request, Conversation $conversation): void
    {
        abort_unless(in_array($request->user()->id, [$conversation->user_one_id, $conversation->user_two_id], true), 404);
    }
}
