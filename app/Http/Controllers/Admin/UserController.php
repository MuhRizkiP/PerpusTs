<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserUpdateRequest;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $role = (string) $request->query('role', '');

        $users = User::query()
            ->when($search !== '', static function ($q) use ($search): void {
                $q->where(static function ($sub) use ($search): void {
                    $sub->where('username', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when(in_array($role, ['user', 'admin'], true), static fn ($q) => $q->where('role', $role))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.users', [
            'users' => $users,
            'search' => $search,
            'role' => $role,
        ]);
    }

    public function update(UserUpdateRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $admin = $request->user();

        if ($user->id === $admin->id && isset($data['is_active']) && ! $data['is_active']) {
            return back()->withErrors(['user' => 'Anda tidak dapat menonaktifkan akun sendiri.']);
        }

        if ($user->id === $admin->id && isset($data['role']) && $data['role'] !== 'admin') {
            return back()->withErrors(['user' => 'Anda tidak dapat menurunkan role akun sendiri.']);
        }

        $user->update($data);
        $this->auditLogService->record($admin, 'UPDATE_USER', 'user', $user->id, $data);

        return back()->with('success', "Data pengguna {$user->username} berhasil diperbarui.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $admin = $request->user();
        if ($user->id === $admin->id) {
            return back()->withErrors(['user' => 'Anda tidak dapat menghapus akun sendiri.']);
        }

        $username = $user->username;
        $userId = $user->id;
        $user->delete();

        $this->auditLogService->record($admin, 'DELETE_USER', 'user', $userId, ['username' => $username]);

        return back()->with('success', "Pengguna {$username} berhasil dihapus.");
    }
}
