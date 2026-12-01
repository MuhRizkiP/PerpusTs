@extends('layouts.app')

@section('title', 'Profil & Pengaturan - MYPERPUS')

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8" x-data="{ confirmDelete: false }">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Akun &amp; Profil Pengguna</h1>
        <p class="text-sm text-slate-500">Kelola informasi pribadi dan pantau aktivitas membacamu.</p>
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        @foreach ([
            'Bookmark' => $stats['bookmarks'],
            'Riwayat Baca' => $stats['history'],
            'Rak Koleksi' => $stats['collections'],
            'Ulasan Ditulis' => $stats['reviews'],
        ] as $label => $value)
            <div class="rounded-xl border border-slate-200 bg-white p-5 text-center shadow-sm">
                <div class="text-2xl font-extrabold text-slate-900">{{ $value }}</div>
                <div class="mt-1 text-xs text-slate-500">{{ $label }}</div>
            </div>
        @endforeach
    </div>

    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-bold text-slate-900 border-b border-slate-100 pb-3 mb-4">Edit Informasi Profil</h2>
        <form method="POST" action="{{ route('profile.update') }}" class="space-y-4">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Username</label>
                    <input type="text" name="username" value="{{ old('username', $user->username) }}" required
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Nama Lengkap</label>
                    <input type="text" name="full_name" value="{{ old('full_name', $user->full_name ?: $user->name) }}" required
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700">Bio</label>
                <textarea name="bio" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm">{{ old('bio', $user->bio) }}</textarea>
            </div>

            <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
                Simpan Perubahan
            </button>
        </form>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
        <h2 class="text-lg font-bold text-slate-900 border-b border-slate-100 pb-3">Riwayat Ulasan Saya</h2>
        @forelse ($reviews as $rev)
            <div class="flex items-start justify-between gap-4 border-b border-slate-100 pb-3 last:border-0 last:pb-0">
                <div>
                    <a href="{{ route('books.show', ['id' => $rev->book_id]) }}" class="font-semibold text-sm text-indigo-600 hover:underline">{{ $rev->book_title }}</a>
                    <span class="ml-2 text-xs text-amber-500 font-bold">&#9733; {{ $rev->rating }}/5</span>
                    @if ($rev->content)
                        <p class="mt-1 text-sm text-slate-700">{{ $rev->content }}</p>
                    @endif
                </div>
                <form method="POST" action="{{ route('reviews.destroy', $rev) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Hapus</button>
                </form>
            </div>
        @empty
            <p class="text-sm text-slate-500">Anda belum menulis ulasan buku.</p>
        @endforelse
    </section>

    <section class="rounded-2xl border border-rose-200 bg-rose-50/70 p-6">
        <h2 class="text-lg font-bold text-rose-700">Zona Berbahaya</h2>
        <p class="mt-1 text-sm text-rose-600">Menghapus akun akan menghapus seluruh bookmark, riwayat, koleksi, dan ulasan Anda secara permanen.</p>
        <button type="button" @click="confirmDelete = true"
                class="mt-4 rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700">
            Hapus Akun Permanen
        </button>
    </section>

    <div x-show="confirmDelete" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4" style="display: none;">
        <div @click.outside="confirmDelete = false" class="w-full max-w-sm rounded-2xl bg-white p-6 shadow-xl space-y-4">
            <h3 class="text-lg font-bold text-slate-900">Konfirmasi Hapus Akun</h3>
            <p class="text-sm text-slate-600">Apakah Anda yakin ingin menghapus akun secara permanen? Tindakan ini tidak dapat dibatalkan.</p>
            <div class="flex justify-end gap-2">
                <button type="button" @click="confirmDelete = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm">Batal</button>
                <form method="POST" action="{{ route('profile.destroy') }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white">Ya, Hapus Akun</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
