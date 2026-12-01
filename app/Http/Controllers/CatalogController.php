<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Bookmark;
use App\Models\HiddenBook;
use App\Models\ReadingStatus;
use App\Models\Review;
use App\Services\CatalogService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function __construct(private readonly CatalogService $catalogService) {}

    public function explore(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $topic = strtolower(trim((string) $request->query('topic', '')));
        $page = max(1, (int) $request->query('page', 1));

        $hiddenIds = HiddenBook::query()->pluck('book_id')->all();
        $catalog = $this->catalogService->fetchBooksList($search, $topic, $page);

        $books = array_values(array_filter(
            $catalog['results'],
            static fn (array $b): bool => ! in_array($b['id'], $hiddenIds, true)
        ));

        return view('explore', [
            'books' => $books,
            'search' => $search,
            'topic' => $topic,
            'page' => $catalog['page'],
            'totalCount' => $catalog['count'],
            'hasNext' => $catalog['has_next'],
            'hasPrev' => $catalog['has_prev'],
        ]);
    }

    public function show(Request $request, int $id): View
    {
        if (HiddenBook::query()->where('book_id', $id)->exists()) {
            abort(404, 'Buku ini tidak tersedia di katalog.');
        }

        $book = $this->catalogService->fetchBookDetail($id);
        if ($book === null) {
            abort(404, 'Buku tidak ditemukan.');
        }

        $reviews = Review::query()
            ->with('user:id,username,name')
            ->where('book_id', $id)
            ->where('status', 'visible')
            ->latest('created_at')
            ->get();

        $avgRating = $reviews->count() > 0 ? round((float) $reviews->avg('rating'), 1) : 0.0;

        $user = $request->user();
        $isBookmarked = false;
        $readingStatus = 'none';
        $userCollections = collect();
        $inCollectionIds = [];
        $userReview = null;

        if ($user !== null) {
            $isBookmarked = Bookmark::query()
                ->where('user_id', $user->id)
                ->where('book_id', $id)
                ->exists();

            $readingStatus = ReadingStatus::query()
                ->where('user_id', $user->id)
                ->where('book_id', $id)
                ->value('status') ?? 'none';

            $userCollections = $user->collections()
                ->with(['items' => static fn ($q) => $q->where('book_id', $id)])
                ->orderBy('name')
                ->get();

            $inCollectionIds = $userCollections
                ->filter(static fn ($c): bool => $c->items->isNotEmpty())
                ->pluck('id')
                ->all();

            $userReview = Review::query()
                ->where('user_id', $user->id)
                ->where('book_id', $id)
                ->first();
        }

        return view('detail', [
            'book' => $book,
            'reviews' => $reviews,
            'avgRating' => $avgRating,
            'reviewCount' => $reviews->count(),
            'isBookmarked' => $isBookmarked,
            'readingStatus' => $readingStatus,
            'userCollections' => $userCollections,
            'inCollectionIds' => $inCollectionIds,
            'userReview' => $userReview,
        ]);
    }

    public function cover(Request $request, int $id): Response
    {
        $title = is_string($request->query('title')) ? $request->query('title') : null;
        $author = is_string($request->query('author')) ? $request->query('author') : null;
        $cover = $this->catalogService->fetchBookCover($id, $title, $author);
        $body = $cover['body'];

        if (! str_starts_with($cover['content_type'], 'image/svg') && base64_decode($body, true) !== false) {
            $decoded = base64_decode($body, true);
            if ($decoded !== false && strlen($decoded) > 0) {
                $body = $decoded;
            }
        }

        return response($body, 200, [
            'Content-Type' => $cover['content_type'],
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
