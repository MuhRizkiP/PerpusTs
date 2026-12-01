<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AnnouncementStoreRequest;
use App\Models\Announcement;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    public function index(): View
    {
        $announcements = Announcement::query()->latest()->get();

        return view('admin.announcements', [
            'announcements' => $announcements,
        ]);
    }

    public function store(AnnouncementStoreRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $announcement = Announcement::query()->create([
            'title' => $data['title'],
            'content' => $data['content'],
            'is_active' => $request->boolean('is_active', true),
            'created_by' => $request->user()->id,
        ]);

        $this->auditLogService->record($request->user(), 'CREATE_ANNOUNCEMENT', 'announcement', $announcement->id, ['title' => $announcement->title]);

        return back()->with('success', 'Pengumuman baru berhasil dipublikasikan.');
    }

    public function update(AnnouncementStoreRequest $request, Announcement $announcement): RedirectResponse
    {
        $data = $request->validated();
        $announcement->update([
            'title' => $data['title'],
            'content' => $data['content'],
            'is_active' => $request->boolean('is_active'),
        ]);

        $this->auditLogService->record($request->user(), 'UPDATE_ANNOUNCEMENT', 'announcement', $announcement->id, ['is_active' => $announcement->is_active]);

        return back()->with('success', 'Pengumuman berhasil diperbarui.');
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        $id = $announcement->id;
        $announcement->delete();

        $this->auditLogService->record($request->user(), 'DELETE_ANNOUNCEMENT', 'announcement', $id);

        return back()->with('success', 'Pengumuman berhasil dihapus.');
    }
}
