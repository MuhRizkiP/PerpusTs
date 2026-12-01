<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BookCollection;
use App\Models\Bookmark;
use App\Models\CollectionItem;
use App\Models\ReadingHistory;
use App\Models\ReadingStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LibraryService
{
    public function addBookmark(User $user, int $bookId, string $title, ?string $cover, ?string $authors): Bookmark
    {
        return Bookmark::query()->updateOrCreate(
            ['user_id' => $user->id, 'book_id' => $bookId],
            [
                'title' => $title,
                'cover' => $cover,
                'authors' => $authors,
                'created_at' => now(),
            ]
        );
    }

    public function removeBookmark(User $user, int $bookId): bool
    {
        return Bookmark::query()
            ->where('user_id', $user->id)
            ->where('book_id', $bookId)
            ->delete() > 0;
    }

    public function recordReadingHistory(User $user, int $bookId, string $title, ?string $cover, ?string $authors): ReadingHistory
    {
        return DB::transaction(function () use ($user, $bookId, $title, $cover, $authors): ReadingHistory {
            $existing = ReadingHistory::query()
                ->where('user_id', $user->id)
                ->where('book_id', $bookId)
                ->first();

            if ($existing !== null) {
                $existing->update([
                    'title' => $title,
                    'cover' => $cover,
                    'authors' => $authors,
                    'last_read_at' => now(),
                    'read_count' => $existing->read_count + 1,
                ]);

                return $existing->refresh();
            }

            return ReadingHistory::query()->create([
                'user_id' => $user->id,
                'book_id' => $bookId,
                'title' => $title,
                'cover' => $cover,
                'authors' => $authors,
                'last_read_at' => now(),
                'read_count' => 1,
            ]);
        });
    }

    public function setReadingStatus(User $user, int $bookId, string $status, string $title, ?string $cover): ?ReadingStatus
    {
        if ($status === 'none') {
            ReadingStatus::query()
                ->where('user_id', $user->id)
                ->where('book_id', $bookId)
                ->delete();

            return null;
        }

        return ReadingStatus::query()->updateOrCreate(
            ['user_id' => $user->id, 'book_id' => $bookId],
            [
                'title' => $title,
                'cover' => $cover,
                'status' => $status,
                'updated_at' => now(),
            ]
        );
    }

    public function addBookToCollection(BookCollection $collection, int $bookId, string $title, ?string $cover): CollectionItem
    {
        return CollectionItem::query()->updateOrCreate(
            ['collection_id' => $collection->id, 'book_id' => $bookId],
            [
                'title' => $title,
                'cover' => $cover,
                'added_at' => now(),
            ]
        );
    }

    public function removeBookFromCollection(BookCollection $collection, int $bookId): bool
    {
        return CollectionItem::query()
            ->where('collection_id', $collection->id)
            ->where('book_id', $bookId)
            ->delete() > 0;
    }
}
