<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\BookCollection;
use App\Models\User;

class BookCollectionPolicy
{
    public function view(User $user, BookCollection $collection): bool
    {
        return $user->id === $collection->user_id;
    }

    public function update(User $user, BookCollection $collection): bool
    {
        return $user->id === $collection->user_id;
    }

    public function delete(User $user, BookCollection $collection): bool
    {
        return $user->id === $collection->user_id;
    }
}
