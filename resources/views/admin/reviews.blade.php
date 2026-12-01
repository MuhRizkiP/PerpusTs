@extends('layouts.admin')

@section('title', 'Moderasi Ulasan - Admin MYPERPUS')
@section('header', 'Moderasi Ulasan Pembaca')

@section('content')
<div class="space-y-4">
    <div class="flex gap-2">
        @foreach (['' => 'Semua', 'visible' => 'Tampil', 'hidden' => 'Disembunyikan'] as $key => $label)
            <a href="{{ route('admin.reviews.index', array_filter(['status' => $key])) }}"
               class="rounded-lg px-4 py-2 text-xs font-semibold {{ $status === $key ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-200 text-slate-700' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    <div class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">Buku</th>
                    <th class="px-4 py-3">Pembaca</th>
                    <th class="px-4 py-3">Rating &amp; Ulasan</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($reviews as $rev)
                    <tr>
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $rev->book_title }}</td>
                        <td class="px-4 py-3 text-xs text-slate-600">{{ $rev->user?->username ?? 'Anonim' }}</td>
                        <td class="px-4 py-3">
                            <span class="text-amber-500 font-bold text-xs">&#9733; {{ $rev->rating }}/5</span>
                            <p class="text-xs text-slate-700 mt-0.5">{{ $rev->content }}</p>
                        </td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $rev->status === 'visible' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-700' }}">
                                {{ $rev->status }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ route('admin.reviews.toggle', $rev) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="rounded border border-slate-300 px-3 py-1 text-xs font-semibold hover:bg-slate-50">
                                    {{ $rev->status === 'visible' ? 'Sembunyikan' : 'Tampilkan' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Tidak ada ulasan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $reviews->links() }}
</div>
@endsection
