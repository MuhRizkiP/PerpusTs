@extends('layouts.admin')

@section('title', 'Kelola Pengumuman - Admin MYPERPUS')
@section('header', 'Kelola Pengumuman')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm h-fit">
        <h2 class="text-base font-bold text-slate-900 mb-4">Buat Pengumuman Baru</h2>
        <form method="POST" action="{{ route('admin.announcements.store') }}" class="space-y-3">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-slate-600">Judul</label>
                <input type="text" name="title" required maxlength="150" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600">Isi Pengumuman</label>
                <textarea name="content" rows="4" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></textarea>
            </div>
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300">
                Aktifkan sekarang
            </label>
            <button type="submit" class="w-full rounded-lg bg-indigo-600 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Publikasikan</button>
        </form>
    </div>

    <div class="lg:col-span-2 space-y-3">
        @forelse ($announcements as $ann)
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="font-bold text-slate-900">{{ $ann->title }}</h3>
                            <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $ann->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">
                                {{ $ann->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>
                        <p class="mt-1 text-sm text-slate-600">{{ $ann->content }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.announcements.destroy', $ann) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded bg-rose-600 px-3 py-1 text-xs font-semibold text-white">Hapus</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-400">Belum ada pengumuman.</div>
        @endforelse
    </div>
</div>
@endsection
