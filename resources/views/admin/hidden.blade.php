@extends('layouts.admin')

@section('title', 'Sembunyikan Buku - Admin MYPERPUS')
@section('header', 'Daftar Buku Disembunyikan')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm h-fit">
        <h2 class="text-base font-bold text-slate-900 mb-4">Sembunyikan Buku</h2>
        <form method="POST" action="{{ route('admin.hidden.store') }}" class="space-y-3">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-slate-600">ID Buku</label>
                <input type="number" name="book_id" required min="1" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600">Judul (Opsional)</label>
                <input type="text" name="title" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600">Alasan</label>
                <input type="text" name="reason" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <button type="submit" class="w-full rounded-lg bg-slate-900 py-2 text-sm font-semibold text-white hover:bg-slate-800">Sembunyikan</button>
        </form>
    </div>

    <div class="lg:col-span-2 rounded-xl border border-slate-200 bg-white shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">ID</th>
                    <th class="px-4 py-3">Judul</th>
                    <th class="px-4 py-3">Alasan</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($hiddenBooks as $book)
                    <tr>
                        <td class="px-4 py-3 font-mono text-xs">#{{ $book->book_id }}</td>
                        <td class="px-4 py-3 font-medium">{{ $book->title }}</td>
                        <td class="px-4 py-3 text-xs text-slate-600">{{ $book->reason }}</td>
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ route('admin.hidden.destroy', ['bookId' => $book->book_id]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded border border-slate-300 px-3 py-1 text-xs font-semibold hover:bg-slate-50">Tampilkan Kembali</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">Tidak ada buku yang disembunyikan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
