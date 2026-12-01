@extends('layouts.admin')

@section('title', 'Buku Pilihan Editor - Admin MYPERPUS')
@section('header', 'Kelola Buku Pilihan Editor')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm h-fit">
        <h2 class="text-base font-bold text-slate-900 mb-4">Tambah Buku Pilihan</h2>
        <form method="POST" action="{{ route('admin.featured.store') }}" class="space-y-3">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-slate-600">ID Buku</label>
                <input type="number" name="book_id" required min="1" placeholder="Contoh: 1342" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600">Judul Buku</label>
                <input type="text" name="title" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600">Penulis</label>
                <input type="text" name="authors" placeholder="Opsional" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600">Catatan Editor</label>
                <input type="text" name="note" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600">Urutan</label>
                <input type="number" name="sort_order" value="0" min="0" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <button type="submit" class="w-full rounded-lg bg-indigo-600 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Simpan</button>
        </form>
    </div>

    <div class="lg:col-span-2 rounded-xl border border-slate-200 bg-white shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3">ID</th>
                    <th class="px-4 py-3">Judul &amp; Penulis</th>
                    <th class="px-4 py-3">Catatan</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($featuredBooks as $book)
                    <tr>
                        <td class="px-4 py-3 font-mono text-xs">#{{ $book->book_id }}</td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-900">{{ $book->title }}</div>
                            <div class="text-xs text-slate-500">{{ $book->authors }}</div>
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600">{{ $book->note }}</td>
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ route('admin.featured.destroy', ['bookId' => $book->book_id]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded bg-rose-600 px-3 py-1 text-xs font-semibold text-white">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">Belum ada buku pilihan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
