@extends('layouts.app')

@section('title', 'Explore Katalog - MYPERPUS')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Jelajahi Katalog Buku</h1>
            <p class="text-sm text-slate-500">Temukan buku klasik berdasarkan judul, penulis, atau topik.</p>
        </div>

        <form action="{{ route('explore') }}" method="GET" class="flex gap-2">
            @if ($topic)
                <input type="hidden" name="topic" value="{{ $topic }}">
            @endif
            <input
                type="text"
                name="search"
                value="{{ $search }}"
                placeholder="Cari judul atau penulis..."
                class="w-full sm:w-72 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200"
            >
            <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
                Cari
            </button>
        </form>
    </div>

    <div class="flex flex-wrap gap-2">
        @php
            $topics = [
                '' => 'Semua',
                'adventure' => 'Adventure',
                'romance' => 'Romance',
                'science fiction' => 'Sci-Fi',
                'mystery' => 'Mystery',
                'fantasy' => 'Fantasy',
                'horror' => 'Horror',
            ];
        @endphp
        @foreach ($topics as $key => $label)
            <a href="{{ route('explore', array_filter(['topic' => $key, 'search' => $search])) }}"
               class="rounded-full px-4 py-1.5 text-xs font-semibold transition {{ $topic === $key ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-100' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    @if (count($books) > 0)
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-5">
            @foreach ($books as $book)
                <x-book-card
                    :book-id="$book['id']"
                    :title="$book['title']"
                    :authors="$book['author_names']"
                    :cover="$book['cover_url']"
                />
            @endforeach
        </div>

        <div class="flex items-center justify-between pt-4 border-t border-slate-200">
            <span class="text-xs text-slate-500">Halaman {{ $page }} (Total {{ number_format($totalCount) }} hasil)</span>
            <div class="flex gap-2">
                @if ($hasPrev)
                    <a href="{{ route('explore', array_filter(['search' => $search, 'topic' => $topic, 'page' => $page - 1])) }}"
                       class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                        &larr; Sebelumnya
                    </a>
                @endif
                @if ($hasNext)
                    <a href="{{ route('explore', array_filter(['search' => $search, 'topic' => $topic, 'page' => $page + 1])) }}"
                       class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">
                        Berikutnya &rarr;
                    </a>
                @endif
            </div>
        </div>
    @else
        <div class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
            <p class="text-slate-600 font-medium">Tidak ada buku ditemukan.</p>
            <a href="{{ route('explore') }}" class="mt-3 inline-block text-sm font-semibold text-indigo-600 hover:underline">Reset filter</a>
        </div>
    @endif
</div>
@endsection
