@extends('layouts.app')

@section('title', 'Library Saya - MYPERPUS')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6"
     x-data="{ tab: @js($activeTab), newCollectionModal: false }">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Library &amp; Aktivitas Membaca</h1>
        <p class="text-sm text-slate-500">Kelola bookmark, riwayat bacaan, status membaca, dan rak koleksi Anda.</p>
    </div>

    <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
        @foreach ([
            'bookmark' => 'Bookmark (' . $bookmarks->count() . ')',
            'history' => 'Riwayat Bacaan (' . $histories->count() . ')',
            'status' => 'Status Baca (' . $readingStatuses->count() . ')',
            'koleksi' => 'Rak / Koleksi (' . $collections->count() . ')',
        ] as $key => $label)
            <button type="button" @click="tab = '{{ $key }}'"
                    :class="tab === '{{ $key }}' ? 'bg-indigo-600 text-white' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100'"
                    class="rounded-lg px-4 py-2 text-sm font-semibold transition">
                {{ $label }}
            </button>
        @endforeach
    </div>

    <!-- 1. Bookmark -->
    <section x-show="tab === 'bookmark'" class="space-y-4">
        @if ($bookmarks->isEmpty())
            <p class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">Belum ada buku di bookmark Anda.</p>
        @else
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-5">
                @foreach ($bookmarks as $bm)
                    <div class="flex flex-col gap-2">
                        <x-book-card :book-id="$bm->book_id" :title="$bm->title" :authors="$bm->authors ?? 'Penulis Klasik'" :cover="$bm->cover" />
                        <form method="POST" action="{{ route('bookmarks.destroy', ['bookId' => $bm->book_id]) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="w-full rounded-lg border border-rose-200 bg-rose-50 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-100">Hapus</button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <!-- 2. History -->
    <section x-show="tab === 'history'" class="space-y-4" style="display: none;">
        <div class="flex items-center justify-between">
            <p class="text-sm text-slate-600">Daftar buku yang terakhir Anda baca.</p>
            @if ($histories->isNotEmpty())
                <form method="POST" action="{{ route('history.clear') }}" onsubmit="return confirm('Hapus semua riwayat bacaan?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rounded-lg bg-rose-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-rose-700">Hapus Semua Riwayat</button>
                </form>
            @endif
        </div>

        @if ($histories->isEmpty())
            <p class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">Belum ada riwayat bacaan.</p>
        @else
            <div class="space-y-3">
                @foreach ($histories as $item)
                    <div class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-4">
                        <div class="flex items-center gap-4 min-w-0">
                            <img src="{{ $item->cover ?: route('books.cover', ['id' => $item->book_id, 'title' => $item->title]) }}"
                                 alt="{{ $item->title }}" class="h-16 w-12 rounded-lg object-cover bg-slate-100 shrink-0">
                            <div class="min-w-0">
                                <a href="{{ route('books.show', ['id' => $item->book_id]) }}" class="font-semibold text-sm text-slate-900 hover:text-indigo-600 truncate block">{{ $item->title }}</a>
                                <p class="text-xs text-slate-500">{{ $item->authors ?? 'Penulis Klasik' }} &middot; Dibaca {{ $item->read_count }}x &middot; {{ $item->last_read_at->diffForHumans() }}</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <a href="{{ route('books.read', ['id' => $item->book_id]) }}" class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700">Baca</a>
                            <form method="POST" action="{{ route('history.destroy', ['bookId' => $item->book_id]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50">Hapus</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <!-- 3. Status Baca -->
    <section x-show="tab === 'status'" class="space-y-4" style="display: none;">
        <div class="flex flex-wrap gap-2">
            @foreach (['all' => 'Semua', 'want' => 'Ingin Dibaca', 'reading' => 'Sedang Dibaca', 'finished' => 'Selesai Dibaca'] as $key => $label)
                <a href="{{ route('library', ['tab' => 'status', 'status' => $key]) }}"
                   class="rounded-full px-4 py-1.5 text-xs font-semibold {{ $statusFilter === $key ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-700' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>

        @if ($readingStatuses->isEmpty())
            <p class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">Belum ada buku dengan status ini.</p>
        @else
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-5">
                @foreach ($readingStatuses as $st)
                    <x-book-card :book-id="$st->book_id" :title="$st->title" :cover="$st->cover" :badge="strtoupper($st->status)" />
                @endforeach
            </div>
        @endif
    </section>

    <!-- 4. Rak / Koleksi -->
    <section x-show="tab === 'koleksi'" class="space-y-5" style="display: none;">
        <div class="flex items-center justify-between">
            <p class="text-sm text-slate-600">Kelompokkan buku favoritmu ke dalam rak pribadi.</p>
            <button type="button" @click="newCollectionModal = true"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">
                + Buat Rak Baru
            </button>
        </div>

        @if ($collections->isEmpty())
            <p class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">Anda belum membuat rak koleksi.</p>
        @else
            <div class="space-y-4">
                @foreach ($collections as $col)
                    <div class="rounded-2xl border border-slate-200 bg-white p-5 space-y-4">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <h3 class="text-base font-bold text-slate-900">{{ $col->name }}</h3>
                                @if ($col->description)
                                    <p class="text-xs text-slate-500">{{ $col->description }}</p>
                                @endif
                            </div>
                            <form method="POST" action="{{ route('collections.destroy', $col) }}" onsubmit="return confirm('Hapus rak ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Hapus Rak</button>
                            </form>
                        </div>

                        @if ($col->items->isEmpty())
                            <p class="text-xs text-slate-400">Rak ini masih kosong.</p>
                        @else
                            <div class="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-6 gap-4">
                                @foreach ($col->items as $item)
                                    <div class="space-y-1.5">
                                        <x-book-card :book-id="$item->book_id" :title="$item->title" :cover="$item->cover" />
                                        <form method="POST" action="{{ route('collections.items.destroy', ['collection' => $col->id, 'bookId' => $item->book_id]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="w-full text-[11px] font-semibold text-rose-600 hover:underline">Keluarkan</button>
                                        </form>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <!-- Create Collection Modal -->
    <div x-show="newCollectionModal" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4" style="display: none;">
        <div @click.outside="newCollectionModal = false" class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
            <h3 class="text-lg font-bold text-slate-900 mb-4">Buat Rak Koleksi Baru</h3>
            <form method="POST" action="{{ route('collections.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-sm font-medium text-slate-700">Nama Rak</label>
                    <input type="text" name="name" required maxlength="60" placeholder="Misal: Favorit 2026"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Deskripsi (Opsional)</label>
                    <textarea name="description" rows="2" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="newCollectionModal = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm">Batal</button>
                    <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
