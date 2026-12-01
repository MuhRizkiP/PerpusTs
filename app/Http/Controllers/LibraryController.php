<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BookmarkStoreRequest;
use App\Http\Requests\CollectionItemStoreRequest;
use App\Http\Requests\CollectionStoreRequest;
use App\Http\Requests\ReadingStatusUpdateRequest;
use App\Models\BookCollection;
use App\Models\ReadingHistory;
use App\Services\LibraryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class LibraryController extends Controller
{
    public function __construct(private readonly LibraryService $libraryService) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $tab = (string) $request->query('tab', 'bookmark');
        $statusFilter = (string) $request->query('status', 'all');

        $bookmarks = $user->bookmarks()->latest('created_at')->get();
        $histories = $user->readingHistories()->latest('last_read_at')->get();

        $statusesQuery = $user->readingStatuses()->latest('updated_at');
        if (in_array($statusFilter, ['want', 'reading', 'finished'], true)) {
            $statusesQuery->where('status', $statusFilter);
        }
        $readingStatuses = $statusesQuery->get();

        $collections = $user->collections()
            ->with(['items' => static fn ($q) => $q->latest('added_at')])
            ->latest()
            ->get();

        return view('library', [
            'activeTab' => $tab,
            'statusFilter' => $statusFilter,
            'bookmarks' => $bookmarks,
            'histories' => $histories,
            'readingStatuses' => $readingStatuses,
            'collections' => $collections,
        ]);
    }

    public function storeBookmark(BookmarkStoreRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $this->libraryService->addBookmark(
            $request->user(),
            (int) $data['book_id'],
            $data['title'],
            $data['cover'] ?? null,
            $data['authors'] ?? null
        );

        return back()->with('success', 'Buku berhasil ditambahkan ke bookmark.');
    }

    public function destroyBookmark(Request $request, int $bookId): RedirectResponse
    {
        $this->libraryService->removeBookmark($request->user(), $bookId);

        return back()->with('success', 'Buku dihapus dari bookmark.');
    }

    public function destroyHistory(Request $request, int $bookId): RedirectResponse
    {
        ReadingHistory::query()
            ->where('user_id', $request->user()->id)
            ->where('book_id', $bookId)
            ->delete();

        return back()->with('success', 'Riwayat buku dihapus.');
    }

    public function clearHistory(Request $request): RedirectResponse
    {
        ReadingHistory::query()
            ->where('user_id', $request->user()->id)
            ->delete();

        return back()->with('success', 'Semua riwayat bacaan telah dihapus.');
    }

    public function updateReadingStatus(ReadingStatusUpdateRequest $request, int $bookId): RedirectResponse
    {
        $data = $request->validated();
        $this->libraryService->setReadingStatus(
            $request->user(),
            $bookId,
            $data['status'],
            (string) ($data['title'] ?? "Buku #{$bookId}"),
            $data['cover'] ?? null
        );

        return back()->with('success', 'Status membaca berhasil diperbarui.');
    }

    public function storeCollection(CollectionStoreRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $request->user()->collections()->create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ]);

        return back()->with('success', 'Rak koleksi baru berhasil dibuat.');
    }

    public function updateCollection(CollectionStoreRequest $request, BookCollection $collection): RedirectResponse
    {
        Gate::authorize('update', $collection);
        $collection->update($request->validated());

        return back()->with('success', 'Rak koleksi berhasil diperbarui.');
    }

    public function destroyCollection(BookCollection $collection): RedirectResponse
    {
        Gate::authorize('delete', $collection);
        $collection->delete();

        return back()->with('success', 'Rak koleksi berhasil dihapus.');
    }

    public function addCollectionItem(CollectionItemStoreRequest $request, BookCollection $collection): RedirectResponse
    {
        Gate::authorize('update', $collection);
        $data = $request->validated();
        $this->libraryService->addBookToCollection(
            $collection,
            (int) $data['book_id'],
            $data['title'],
            $data['cover'] ?? null
        );

        return back()->with('success', "Buku dimasukkan ke rak \"{$collection->name}\".");
    }

    public function removeCollectionItem(BookCollection $collection, int $bookId): RedirectResponse
    {
        Gate::authorize('update', $collection);
        $this->libraryService->removeBookFromCollection($collection, $bookId);

        return back()->with('success', 'Buku dihapus dari rak koleksi.');
    }
}
