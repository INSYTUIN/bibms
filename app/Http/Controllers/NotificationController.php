<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\UserNotifications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request, UserNotifications $notifications): View
    {
        $user = $this->actor($request);
        $data = $request->validate(['filter' => ['nullable', 'in:all,unread']]);
        $filter = $data['filter'] ?? 'all';
        $notifications->syncPublicFor($user);
        $items = $notifications->visible($user)->when($filter === 'unread', fn (Builder $query): Builder => $query->whereNull('read_at'))
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(20)->withQueryString();
        $unread = $notifications->visible($user)->whereNull('read_at')->count();

        $displayMessages = $items->getCollection()->mapWithKeys(fn (DatabaseNotification $notification): array => [
            $notification->id => $notifications->displayMessage($notification),
        ]);

        return view('notifications.index', compact('items', 'unread', 'filter', 'displayMessages'));
    }

    public function feed(Request $request, UserNotifications $notifications): JsonResponse
    {
        $user = $this->actor($request);
        $notifications->syncPublicFor($user);

        return response()->json([
            'unread' => $notifications->visible($user)->whereNull('read_at')->count(),
            'items' => $notifications->visible($user)->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')
                ->orderByDesc('created_at')->orderByDesc('id')->limit(8)->get()->map(fn (DatabaseNotification $notification): array => [
                    'id' => $notification->id, 'title' => $notification->data['title'], 'message' => $notifications->displayMessage($notification),
                    'time' => $notification->created_at->timezone('Asia/Manila')->format('M j, g:i A'),
                    'unread' => $notification->read_at === null, 'open_url' => route('notifications.open', $notification->id),
                ]),
        ]);
    }

    public function open(Request $request, string $notification, UserNotifications $notifications): RedirectResponse
    {
        $user = $this->actor($request);
        $record = $user->notifications()->findOrFail($notification);
        $record->markAsRead();
        if (! $notifications->visible($user)->whereKey($record->id)->exists()) {
            return redirect()->route('notifications.index')->with('status', 'This item is no longer available.');
        }

        return redirect()->to($notifications->destination($record));
    }

    public function update(Request $request, string $notification, UserNotifications $notifications): RedirectResponse|JsonResponse
    {
        $user = $this->actor($request);
        $notifications->visible($user)->findOrFail($notification)->markAsRead();

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('status', 'Notification marked as read.');
    }

    public function readAll(Request $request, UserNotifications $notifications): RedirectResponse|JsonResponse
    {
        $user = $this->actor($request);
        $notifications->visible($user)->whereNull('read_at')->toBase()->update(['read_at' => now()]);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('status', 'Notifications marked as read.');
    }

    private function actor(Request $request): User
    {
        $user = $request->user()->fresh();
        abort_unless($user, 403);
        Gate::forUser($user)->authorize('access-notifications');

        return $user;
    }
}
