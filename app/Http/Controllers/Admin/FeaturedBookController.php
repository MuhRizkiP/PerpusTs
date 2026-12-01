<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FeaturedBookStoreRequest;
use App\Models\FeaturedBook;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FeaturedBookController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    public function index(): View
    {
        $featuredBooks = FeaturedBook::query()
            ->orderBy('sort_order')
            ->orderByDesc('created_at')
            ->get();

        return view('admin.featured', [
            'featuredBooks' => $featuredBooks,
        ]);
    }

    public function store(FeaturedBookStoreRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $book = FeaturedBook::query()->updateOrCreate(
            ['book_id' => (int) $data['book_id']],
            [
                'title' => $data['title'],
                'cover' => $data['cover'] ?? route('books.cover', ['id' => (int) $data['book_id'], 'title' => $data['title']]),
                'authors' => $data['authors'] ?? 'Penulis Klasik',
                'note' => $data['note'] ?? null,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]
        );

        $this->auditLogService->record($request->user(), 'ADD_FEATURED_BOOK', 'book', $book->book_id, ['title' => $book->title]);

        return back()->with('success', "Buku \"{$book->title}\" ditambahkan ke Pilihan Editor.");
    }

    public function update(Request $request, int $bookId): RedirectResponse
    {
        $book = FeaturedBook::query()->findOrFail($bookId);
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $book->update([
            'note' => $validated['note'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? $book->sort_order),
        ]);

        $this->auditLogService->record($request->user(), 'UPDATE_FEATURED_BOOK', 'book', $bookId, $validated);

        return back()->with('success', 'Buku pilihan berhasil diperbarui.');
    }

    public function destroy(Request $request, int $bookId): RedirectResponse
    {
        $book = FeaturedBook::query()->findOrFail($bookId);
        $title = $book->title;
        $book->delete();

        $this->auditLogService->record($request->user(), 'REMOVE_FEATURED_BOOK', 'book', $bookId, ['title' => $title]);

        return back()->with('success', "Buku \"{$title}\" dihapus dari Pilihan Editor.");
    }
}
