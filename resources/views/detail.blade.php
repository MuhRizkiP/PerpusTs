@extends('layouts.app')

@section('title', $book['title'] . ' - MYPERPUS')

@section('content')
<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-10" x-data="{ collectionModal: false }">
    <div class="grid grid-cols-1 md:grid-cols-12 gap-8">
        <!-- Cover & Rating -->
        <div class="md:col-span-4 lg:col-span-3 flex flex-col items-center text-center md:items-start md:text-left">
            <img src="{{ $book['cover_url'] }}" alt="{{ $book['title'] }}"
                 class="w-56 md:w-full rounded-2xl border border-slate-200 shadow-md object-cover aspect-[2/3]">
            <div class="mt-4 flex items-center gap-2 text-amber-500 font-semibold text-sm">
                <span>&#9733; {{ $avgRating > 0 ? number_format($avgRating, 1) : 'Belum ada rating' }}</span>
                <span class="text-slate-400 font-normal">({{ $reviewCount }} ulasan)</span>
            </div>
        </div>

        <!-- Book Details & Actions -->
        <div class="md:col-span-8 lg:col-span-9 space-y-6">
            <div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">{{ $book['title'] }}</h1>
                <p class="mt-1 text-base text-slate-600">Oleh {{ $book['author_names'] }}</p>
            </div>

            <div class="flex flex-wrap gap-3">
                <a href="{{ route('books.read', ['id' => $book['id']]) }}"
                   class="rounded-xl bg-indigo-600 px-6 py-2.5 text-sm font-semibold text-white shadow hover:bg-indigo-700">
                    📖 Baca Sekarang
                </a>

                @auth
                    @if ($isBookmarked)
                        <form method="POST" action="{{ route('bookmarks.destroy', ['bookId' => $book['id']]) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-xl border border-amber-300 bg-amber-50 px-5 py-2.5 text-sm font-semibold text-amber-800 hover:bg-amber-100">
                                ★ Tersimpan di Bookmark
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('bookmarks.store') }}">
                            @csrf
                            <input type="hidden" name="book_id" value="{{ $book['id'] }}">
                            <input type="hidden" name="title" value="{{ $book['title'] }}">
                            <input type="hidden" name="cover" value="{{ $book['cover_url'] }}">
                            <input type="hidden" name="authors" value="{{ $book['author_names'] }}">
                            <button type="submit" class="rounded-xl border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                ☆ Tambah ke Bookmark
                            </button>
                        </form>
                    @endif

                    <button type="button" @click="collectionModal = true"
                            class="rounded-xl border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        📁 Masukkan ke Rak ({{ count($inCollectionIds) }})
                    </button>
                @else
                    <a href="{{ route('login') }}" class="rounded-xl border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Masuk untuk Simpan &amp; Ulas
                    </a>
                @endauth
            </div>

            @auth
                <div class="rounded-xl border border-slate-200 bg-white p-4 max-w-sm">
                    <form method="POST" action="{{ route('reading-status.update', ['bookId' => $book['id']]) }}" class="flex items-center gap-3">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="title" value="{{ $book['title'] }}">
                        <input type="hidden" name="cover" value="{{ $book['cover_url'] }}">
                        <label for="reading-status" class="text-xs font-semibold text-slate-600 whitespace-nowrap">Status Baca:</label>
                        <select id="reading-status" name="status" onchange="this.form.submit()"
                                class="flex-1 rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-indigo-500 focus:outline-none">
                            <option value="none" @selected($readingStatus === 'none')>-- Belum diatur --</option>
                            <option value="want" @selected($readingStatus === 'want')>Ingin Dibaca</option>
                            <option value="reading" @selected($readingStatus === 'reading')>Sedang Dibaca</option>
                            <option value="finished" @selected($readingStatus === 'finished')>Selesai Dibaca</option>
                        </select>
                    </form>
                </div>
            @endauth

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 rounded-2xl border border-slate-200 bg-white p-6">
                <div class="lg:col-span-2 space-y-4">
                    <h2 class="text-lg font-bold text-slate-900">Sinopsis</h2>
                    <p class="text-sm leading-relaxed text-slate-700">
                        {{ $book['summaries'][0] ?? 'Sinopsis untuk buku klasik ini belum tersedia.' }}
                    </p>

                    @if (! empty($book['subjects']))
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 mb-2">Subjek</h3>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($book['subjects'] as $subject)
                                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs text-slate-700">{{ $subject }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                <div class="space-y-3 border-t lg:border-t-0 lg:border-l border-slate-100 pt-4 lg:pt-0 lg:pl-6 text-sm">
                    <h2 class="text-base font-bold text-slate-900">Informasi Buku</h2>
                    <div>
                        <span class="text-xs text-slate-500">Kategori</span>
                        <p class="font-medium text-slate-800">{{ implode(', ', $book['bookshelves']) }}</p>
                    </div>
                    <div>
                        <span class="text-xs text-slate-500">Bahasa</span>
                        <p class="font-medium uppercase text-slate-800">{{ implode(', ', $book['languages']) }}</p>
                    </div>
                    <div>
                        <span class="text-xs text-slate-500">Unduhan</span>
                        <p class="font-medium text-slate-800">{{ number_format($book['download_count']) }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Reviews Section -->
    <section class="rounded-2xl border border-slate-200 bg-white p-6 space-y-6">
        <h2 class="text-xl font-bold text-slate-900">Ulasan Pembaca ({{ $reviewCount }})</h2>

        @auth
            <form method="POST" action="{{ route('reviews.store', ['bookId' => $book['id']]) }}" class="rounded-xl bg-slate-50 p-4 space-y-3 border border-slate-200">
                @csrf
                <input type="hidden" name="book_title" value="{{ $book['title'] }}">
                <div class="flex flex-wrap items-center gap-4">
                    <label for="rating" class="text-sm font-semibold text-slate-700">Rating Anda:</label>
                    <select id="rating" name="rating" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm">
                        @foreach ([5, 4, 3, 2, 1] as $star)
                            <option value="{{ $star }}" @selected(($userReview?->rating ?? 5) === $star)>{{ $star }} Bintang</option>
                        @endforeach
                    </select>
                </div>
                <textarea name="content" rows="3" placeholder="Tulis ulasan Anda tentang buku ini..."
                          class="w-full rounded-lg border border-slate-300 bg-white p-3 text-sm focus:border-indigo-500 focus:outline-none">{{ old('content', $userReview?->content) }}</textarea>
                <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
                    {{ $userReview ? 'Perbarui Ulasan' : 'Kirim Ulasan' }}
                </button>
            </form>
        @endauth

        <div class="space-y-4">
            @forelse ($reviews as $rev)
                <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-4 flex items-start justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="font-semibold text-sm text-slate-900">{{ $rev->user?->name ?? $rev->user?->username }}</span>
                            <span class="text-amber-500 text-xs font-bold">&#9733; {{ $rev->rating }}/5</span>
                            <span class="text-xs text-slate-400">{{ $rev->created_at->diffForHumans() }}</span>
                        </div>
                        @if ($rev->content)
                            <p class="mt-1.5 text-sm text-slate-700">{{ $rev->content }}</p>
                        @endif
                    </div>

                    @can('delete', $rev)
                        <form method="POST" action="{{ route('reviews.destroy', $rev) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Hapus</button>
                        </form>
                    @endcan
                </div>
            @empty
                <p class="text-sm text-slate-500">Belum ada ulasan untuk buku ini.</p>
            @endforelse
        </div>
    </section>

    <!-- Collection Modal -->
    @auth
        <div x-show="collectionModal" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4" style="display: none;">
            <div @click.outside="collectionModal = false" class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-lg font-bold text-slate-900">Masukkan ke Rak Koleksi</h3>
                    <button type="button" @click="collectionModal = false" class="text-slate-400 hover:text-slate-700 text-xl">&times;</button>
                </div>

                @if ($userCollections->isEmpty())
                    <p class="text-sm text-slate-500">Anda belum memiliki rak. Buat rak baru di halaman <a href="{{ route('library', ['tab' => 'koleksi']) }}" class="text-indigo-600 font-semibold underline">Library</a>.</p>
                @else
                    <div class="space-y-2 max-h-72 overflow-y-auto">
                        @foreach ($userCollections as $col)
                            @php $isInside = in_array($col->id, $inCollectionIds, true); @endphp
                            <div class="flex items-center justify-between rounded-xl border border-slate-200 px-4 py-2.5">
                                <span class="text-sm font-medium text-slate-800">{{ $col->name }}</span>
                                @if ($isInside)
                                    <form method="POST" action="{{ route('collections.items.destroy', ['collection' => $col->id, 'bookId' => $book['id']]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-lg bg-rose-50 px-3 py-1 text-xs font-semibold text-rose-600 hover:bg-rose-100">Keluarkan</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('collections.items.store', ['collection' => $col->id]) }}">
                                        @csrf
                                        <input type="hidden" name="book_id" value="{{ $book['id'] }}">
                                        <input type="hidden" name="title" value="{{ $book['title'] }}">
                                        <input type="hidden" name="cover" value="{{ $book['cover_url'] }}">
                                        <button type="submit" class="rounded-lg bg-indigo-600 px-3 py-1 text-xs font-semibold text-white hover:bg-indigo-700">+ Tambah</button>
                                    </form>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endauth
</div>
@endsection
