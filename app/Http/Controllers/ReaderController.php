<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\HiddenBook;
use App\Services\CatalogService;
use App\Services\LibraryService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReaderController extends Controller
{
    public function __construct(
        private readonly CatalogService $catalogService,
        private readonly LibraryService $libraryService
    ) {}

    public function __invoke(Request $request, int $id): View
    {
        if (HiddenBook::query()->where('book_id', $id)->exists()) {
            abort(404, 'Buku ini tidak tersedia.');
        }

        $page = max(1, (int) $request->query('page', 1));
        $readerData = $this->catalogService->fetchBookTextPage($id, $page);

        if ($readerData === null) {
            abort(404, 'Teks lengkap buku tidak tersedia.');
        }

        if ($request->user() !== null && $page === 1) {
            $this->libraryService->recordReadingHistory(
                $request->user(),
                $id,
                (string) $readerData['title'],
                route('books.cover', ['id' => $id, 'title' => $readerData['title'], 'author' => $readerData['authors']]),
                (string) $readerData['authors']
            );
        }

        return view('reader', [
            'reader' => $readerData,
        ]);
    }
}
