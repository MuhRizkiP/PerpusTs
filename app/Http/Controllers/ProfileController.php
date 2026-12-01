<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();

        $stats = [
            'bookmarks' => $user->bookmarks()->count(),
            'history' => $user->readingHistories()->count(),
            'collections' => $user->collections()->count(),
            'reviews' => $user->reviews()->count(),
        ];

        $reviews = $user->reviews()->latest()->get();

        return view('profile', [
            'user' => $user,
            'stats' => $stats,
            'reviews' => $reviews,
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $request->user()->update([
            'username' => strtolower($data['username']),
            'name' => $data['full_name'],
            'full_name' => $data['full_name'],
            'bio' => $data['bio'] ?? null,
        ]);

        return back()->with('success', 'Profil berhasil diperbarui.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $user->delete();

        return redirect()->route('home')->with('success', 'Akun Anda telah dihapus permanen.');
    }
}
