<?php

namespace App\Http\Controllers;

use App\DeleteRecords;
use App\Models\Announcement;
use App\Models\User;
use App\UserNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class AnnouncementController extends Controller
{
    public function index(Request $request): View
    {
        $announcements = Announcement::query()->visibleTo($request->user())->with(['author', 'images'])->latest('id')->paginate(12);

        return view('announcements.index', compact('announcements'));
    }

    public function create(): View
    {
        Gate::authorize('create', Announcement::class);

        return view('announcements.form', ['announcement' => new Announcement(['audience' => 'both'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Announcement::class);
        $data = $this->validatedData($request);
        $announcement = $this->save($request, $data);

        return redirect()->route('announcements.show', $announcement)->with('success', 'Announcement saved.');
    }

    public function show(Announcement $announcement, UserNotifications $notifications): View
    {
        Gate::authorize('view', $announcement);
        $announcement->load(['author', 'images']);
        $notifications->readSource(auth()->user(), 'announcement', (string) $announcement->id);

        return view('announcements.show', compact('announcement'));
    }

    public function edit(Announcement $announcement): View
    {
        Gate::authorize('update', $announcement);
        $announcement->load('images');

        return view('announcements.form', compact('announcement'));
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        Gate::authorize('update', $announcement);
        $data = $this->validatedData($request, true);
        $this->save($request, $data, $announcement);

        return redirect()->route('announcements.show', $announcement)->with('success', 'Announcement updated.');
    }

    public function destroy(Request $request, Announcement $announcement, DeleteRecords $deletion): RedirectResponse
    {
        Gate::authorize('delete', $announcement);
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'password' => ['required', 'string', 'max:255'],
            'confirm_delete' => ['accepted'],
        ]);
        $this->checkVersion($announcement, $data);
        $deletion->delete('announcements', [$announcement->id], $request->user(), $data['password'], [$announcement->id => $deletion->fingerprint($announcement)]);

        return redirect()->route('announcements.index')->with('success', 'Announcement removed.');
    }

    private function save(Request $request, array $data, ?Announcement $announcement = null): Announcement
    {
        $newPaths = [];
        try {
            return DB::transaction(function () use ($request, $data, $announcement, &$newPaths): Announcement {
                $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                if ($announcement) {
                    $record = Announcement::query()->lockForUpdate()->findOrFail($announcement->id);
                    Gate::forUser($actor)->authorize('update', $record);
                    $this->checkVersion($record, $data);
                } else {
                    Gate::forUser($actor)->authorize('create', Announcement::class);
                    $record = new Announcement;
                    $record->author_id = $actor->id;
                }
                $removeIds = $data['remove_images'] ?? [];
                if (count($removeIds) !== $record->images()->whereKey($removeIds)->count()) {
                    throw ValidationException::withMessages(['remove_images' => 'An image does not belong to this announcement.']);
                }
                $uploads = $request->file('images', []);
                if ($record->images()->count() - count($removeIds) + count($uploads) > 3) {
                    throw ValidationException::withMessages(['images' => 'An announcement can have up to 3 images. Remove an existing image before adding another.']);
                }
                $record->fill(Arr::only($data, ['title', 'body', 'audience']));
                $record->department = $actor->role === 'admin' ? ($data['department'] ?? $record->department ?? 'general') : $actor->role;
                $record->published_at = $data['publish'] ? ($record->published_at ?? now()) : null;
                if ($record->exists) {
                    $record->version++;
                }
                $record->save();
                $record->images()->whereKey($removeIds)->get()->each->delete();
                foreach ($uploads as $upload) {
                    $path = $upload->store('announcements', 'local');
                    if ($path === false) {
                        throw new RuntimeException('The announcement image could not be stored.');
                    }
                    $newPaths[] = $path;
                    $record->images()->create(['path' => $path, 'mime_type' => $upload->getMimeType()]);
                }

                return $record;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($newPaths);
            throw $exception;
        }
    }

    private function checkVersion(Announcement $announcement, array $data): void
    {
        if ($announcement->version !== (int) $data['version']) {
            throw ValidationException::withMessages(['version' => 'This announcement changed. Refresh and review the latest version.']);
        }
    }

    private function validatedData(Request $request, bool $updating = false): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'], 'body' => ['required', 'string', 'max:10000'],
            'audience' => ['required', Rule::in(array_keys(Announcement::AUDIENCES))],
            'department' => [$request->user()->role === 'admin' ? 'required' : 'exclude', Rule::in(array_keys(Announcement::DEPARTMENTS))],
            'publish' => ['required', 'boolean'],
            'version' => [$updating ? 'required' : 'exclude', 'integer', 'min:1'],
            'images' => ['nullable', 'array', 'max:3'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000'],
            'remove_images' => [$updating ? 'nullable' : 'exclude', 'array', 'max:3'],
            'remove_images.*' => ['required', 'integer', 'distinct'],
        ]);
    }
}
