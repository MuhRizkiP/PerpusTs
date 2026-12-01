@extends('layouts.app')

@section('title', 'MYPERPUS — Perpustakaan Digital')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-12">
    @if ($announcements->isNotEmpty())
        <div class="space-y-3">
            @foreach ($announcements as $ann)
                <div class="rounded-xl border border-indigo-200 bg-indigo-50 px-5 py-4 text-indigo-900 shadow-sm">
                    <div class="flex items-start gap-3">
                        <span class="text-lg">📢</span>
                        <div>
                            <h2 class="text-sm font-bold">{{ $ann->title }}</h2>
                            <p class="mt-0.5 text-sm text-indigo-800">{{ $ann->content }}</p>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <section class="rounded-2xl bg-gradient-to-br from-indigo-600 via-indigo-700 to-slate-900 px-6 py-12 text-white shadow-lg sm:px-12">
        <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight">Selamat Datang di MYPERPUS</h1>
        <p class="mt-3 max-w-2xl text-indigo-100 text-sm sm:text-base">
            Tempat membaca favoritmu. Jelajahi ribuan novel dan buku klasik gratis, atur rak koleksi pribadi, dan lanjutkan membaca kapan saja.
        </p>
        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('explore') }}" class="rounded-lg bg-white px-5 py-2.5 text-sm font-semibold text-indigo-700 shadow hover:bg-indigo-50">
                Jelajahi Katalog
            </a>
            @auth
                <a href="{{ route('library') }}" class="rounded-lg border border-indigo-300/50 bg-indigo-500/30 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-500/50">
                    Buka Library Saya
                </a>
            @endauth
        </div>
    </section>

    @if ($recentHistory->isNotEmpty())
        <section>
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-xl font-bold text-slate-900">📖 Lanjutkan Membaca</h2>
                <a href="{{ route('library', ['tab' => 'history']) }}" class="text-sm font-medium text-indigo-600 hover:underline">Lihat semua</a>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-4">
                @foreach ($recentHistory as $item)
                    <x-book-card
                        :book-id="$item->book_id"
                        :title="$item->title"
                        :authors="$item->authors ?? 'Penulis Klasik'"
                        :cover="$item->cover"
                    />
                @endforeach
            </div>
        </section>
    @endif

    @if ($featuredBooks->isNotEmpty())
        <section>
            <h2 class="text-xl font-bold text-slate-900 mb-4">⭐ Rekomendasi Pilihan Editor</h2>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-4">
                @foreach ($featuredBooks as $book)
                    <x-book-card
                        :book-id="$book->book_id"
                        :title="$book->title"
                        :authors="$book->authors ?? 'Penulis Klasik'"
                        :cover="$book->cover"
                        badge="Pilihan"
                    />
                @endforeach
            </div>
        </section>
    @endif

    @foreach ([
        'Novel Populer' => $popularBooks,
        'Novel Adventure' => $adventureBooks,
        'Novel Romance' => $romanceBooks,
    ] as $sectionTitle => $books)
        <section>
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-xl font-bold text-slate-900">{{ $sectionTitle }}</h2>
                <a href="{{ route('explore') }}" class="text-sm font-medium text-indigo-600 hover:underline">Eksplor lebih banyak &rarr;</a>
            </div>
            @if (count($books) > 0)
                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-5">
                    @foreach ($books as $book)
                        <x-book-card
                            :book-id="$book['id']"
                            :title="$book['title']"
                            :authors="$book['author_names']"
                            :cover="$book['cover_url']"
                        />
                    @endforeach
                </div>
            @else
                <p class="rounded-xl border border-dashed border-slate-300 bg-white p-6 text-center text-sm text-slate-500">
                    Katalog sedang dimuat atau belum tersedia saat ini.
                </p>
            @endif
        </section>
    @endforeach
</div>
@endsection
