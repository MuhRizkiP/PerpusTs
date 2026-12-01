<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ReviewStoreRequest;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ReviewController extends Controller
{
    public function store(ReviewStoreRequest $request, int $bookId): RedirectResponse
    {
        $data = $request->validated();

        Review::query()->updateOrCreate(
            ['user_id' => $request->user()->id, 'book_id' => $bookId],
            [
                'book_title' => $data['book_title'],
                'rating' => (int) $data['rating'],
                'content' => $data['content'] ?? null,
                'status' => 'visible',
            ]
        );

        return back()->with('success', 'Ulasan Anda berhasil disimpan.');
    }

    public function destroy(Review $review): RedirectResponse
    {
        Gate::authorize('delete', $review);
        $review->delete();

        return back()->with('success', 'Ulasan berhasil dihapus.');
    }
}
