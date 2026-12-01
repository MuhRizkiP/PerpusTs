<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');

        $reviews = Review::query()
            ->with('user:id,username,email')
            ->when(in_array($status, ['visible', 'hidden'], true), static fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.reviews', [
            'reviews' => $reviews,
            'status' => $status,
        ]);
    }

    public function toggleVisibility(Request $request, Review $review): RedirectResponse
    {
        $newStatus = $review->status === 'visible' ? 'hidden' : 'visible';
        $review->update(['status' => $newStatus]);

        $this->auditLogService->record(
            $request->user(),
            $newStatus === 'hidden' ? 'HIDE_REVIEW' : 'SHOW_REVIEW',
            'review',
            $review->id,
            ['book_id' => $review->book_id, 'status' => $newStatus]
        );

        return back()->with('success', "Status ulasan diubah menjadi {$newStatus}.");
    }
}
