<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\FeaturedBook;
use App\Models\HiddenBook;
use App\Services\CatalogService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __construct(private readonly CatalogService $catalogService) {}

    public function __invoke(Request $request): View
    {
        $announcements = Announcement::query()
            ->where('is_active', true)
            ->latest('created_at')
            ->get();

        $hiddenIds = HiddenBook::query()->pluck('book_id')->all();

        $featuredBooks = FeaturedBook::query()
            ->whereNotIn('book_id', $hiddenIds)
            ->orderBy('sort_order')
            ->orderByDesc('created_at')
            ->get();

        $recentHistory = $request->user()
            ? $request->user()->readingHistories()->latest('last_read_at')->limit(6)->get()
            : collect();

        $filterHidden = static fn (array $books): array => array_values(array_filter(
            $books,
            static fn (array $b): bool => ! in_array($b['id'], $hiddenIds, true)
        ));

        $popularBooks = array_slice($filterHidden($this->catalogService->fetchBooksList('', '', 1)['results']), 0, 8);
        $adventureBooks = array_slice($filterHidden($this->catalogService->fetchBooksList('', 'adventure', 1)['results']), 0, 8);
        $romanceBooks = array_slice($filterHidden($this->catalogService->fetchBooksList('', 'romance', 1)['results']), 0, 8);

        return view('home', [
            'announcements' => $announcements,
            'featuredBooks' => $featuredBooks,
            'recentHistory' => $recentHistory,
            'popularBooks' => $popularBooks,
            'adventureBooks' => $adventureBooks,
            'romanceBooks' => $romanceBooks,
        ]);
    }
}
