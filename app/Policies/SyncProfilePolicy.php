<?php

namespace App\Policies;

use App\Models\SyncProfile;
use App\Models\User;

class SyncProfilePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, SyncProfile $profile): bool
    {
        return $user->isAdmin() || $profile->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, SyncProfile $profile): bool
    {
        return $user->isAdmin() || $profile->user_id === $user->id;
    }

    public function delete(User $user, SyncProfile $profile): bool
    {
        return $user->isAdmin() || $profile->user_id === $user->id;
    }

    /** Run syncs, upload sheets, resolve conflicts. */
    public function operate(User $user, SyncProfile $profile): bool
    {
        return $this->update($user, $profile);
    }
}
