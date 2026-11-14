<?php

namespace App\Policies;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AnnouncementPolicy
{
    public function create(User $user): bool
    {
        return in_array($user->role, ['admin', 'emergency', 'health', 'finance'], true);
    }

    public function view(User $user, Announcement $announcement): Response
    {
        return Announcement::query()->visibleTo($user)->whereKey($announcement->id)->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Announcement $announcement): bool
    {
        return $announcement->manageableBy($user);
    }

    public function delete(User $user, Announcement $announcement): bool
    {
        return $announcement->manageableBy($user);
    }
}
