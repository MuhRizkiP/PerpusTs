<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Bookmark;
use App\Models\FeaturedBook;
use App\Models\HiddenBook;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $stats = [
            'total_users' => User::query()->count(),
            'new_users' => User::query()->where('created_at', '>=', now()->subDays(7))->count(),
            'total_bookmarks' => Bookmark::query()->count(),
            'total_reviews' => Review::query()->count(),
            'total_featured' => FeaturedBook::query()->count(),
            'total_hidden' => HiddenBook::query()->count(),
        ];

        $topBookmarked = Bookmark::query()
            ->select('book_id', 'title', DB::raw('COUNT(*) as total'))
            ->groupBy('book_id', 'title')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $topReviewed = Review::query()
            ->select('book_id', 'book_title', DB::raw('COUNT(*) as total'), DB::raw('AVG(rating) as avg_rating'))
            ->groupBy('book_id', 'book_title')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $recentLogs = AuditLog::query()
            ->with('admin:id,username')
            ->latest('created_at')
            ->limit(8)
            ->get();

        return view('admin.dashboard', [
            'stats' => $stats,
            'topBookmarked' => $topBookmarked,
            'topReviewed' => $topReviewed,
            'recentLogs' => $recentLogs,
        ]);
    }
}
