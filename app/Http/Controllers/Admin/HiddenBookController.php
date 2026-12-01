<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HiddenBookStoreRequest;
use App\Models\HiddenBook;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HiddenBookController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    public function index(): View
    {
        $hiddenBooks = HiddenBook::query()->latest('created_at')->get();

        return view('admin.hidden', [
            'hiddenBooks' => $hiddenBooks,
        ]);
    }

    public function store(HiddenBookStoreRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $book = HiddenBook::query()->updateOrCreate(
            ['book_id' => (int) $data['book_id']],
            [
                'title' => $data['title'] ?? "Buku #{$data['book_id']}",
                'reason' => $data['reason'] ?? null,
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]
        );

        $this->auditLogService->record($request->user(), 'HIDE_BOOK', 'book', $book->book_id, ['reason' => $book->reason]);

        return back()->with('success', "Buku #{$book->book_id} disembunyikan dari katalog.");
    }

    public function destroy(Request $request, int $bookId): RedirectResponse
    {
        $book = HiddenBook::query()->findOrFail($bookId);
        $book->delete();

        $this->auditLogService->record($request->user(), 'UNHIDE_BOOK', 'book', $bookId);

        return back()->with('success', "Buku #{$bookId} ditampilkan kembali di katalog.");
    }
}
